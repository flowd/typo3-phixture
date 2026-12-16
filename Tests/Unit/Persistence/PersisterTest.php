<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Tests\Unit\Persistence;

use Flowd\Typo3Phixture\Factory\PageFactory;
use Flowd\Typo3Phixture\Persistence\Persister;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\ChildFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\ContentFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\ContentType;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\Invalid\Size;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\ItemFactory;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * The data map the persister hands to DataHandler, with DataHandler replaced by a double. What DataHandler
 * makes of it is covered by the functional tests.
 */
final class PersisterTest extends UnitTestCase
{
    /** @var list<array<string, array<int|string, array<string, mixed>>>> the data maps of all DataHandler runs */
    private array $dataMaps = [];

    /** @var list<array<string, true>> */
    private array $suggestedUids = [];

    #[\Override]
    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    #[Test]
    public function needsABackendUser(): void
    {
        unset($GLOBALS['BE_USER']);

        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(1763560106);

        (new Persister())->persist((new PageFactory())->under(0));
    }

    #[Test]
    public function needsAnAdmin(): void
    {
        $this->logInBackendUser(false);

        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(1763560106);

        (new Persister())->updateRecord('pages', 1, ['title' => 'Changed']);
    }

    #[Test]
    public function recordWithoutPageIsRejected(): void
    {
        $this->logInBackendUser();

        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(1763560104);

        (new Persister())->persist(new ContentFactory());
    }

    #[Test]
    public function backedEnumIsWrittenAsItsValue(): void
    {
        $this->logInBackendUser();
        $this->expectDataHandlerRun();

        (new Persister())->persist((new ContentFactory())->under(5)->type(ContentType::Header));

        self::assertSame('header', array_values($this->dataMaps[0]['tt_content'])[0]['CType']);
    }

    #[Test]
    public function backedEnumsInAListAreWrittenAsTheirValues(): void
    {
        $this->logInBackendUser();
        $this->expectDataHandlerRun();

        (new Persister())->persist((new ItemFactory())->under(5)->relatedOfAnyKind([ContentType::Text, ContentType::Header]));

        self::assertSame(['text', 'header'], array_values($this->dataMaps[0]['tx_phixturefixture_item'])[0]['related']);
    }

    #[Test]
    public function enumThatIsNotBackedIsRejected(): void
    {
        $this->logInBackendUser();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1795600018);

        (new Persister())->persist((new ItemFactory())->under(5)->relatedOfAnyKind([Size::Small]));
    }

    #[Test]
    public function persistedRootsNeedNoDataHandlerRun(): void
    {
        $this->logInBackendUser();
        $page = new PageFactory();
        $page->markPersisted(4);

        (new Persister())->persist($page);

        self::assertSame([], $this->dataMaps);
    }

    #[Test]
    public function writesARecordWithItsValuesAndPage(): void
    {
        $this->logInBackendUser();
        $this->expectDataHandlerRun();
        $page = (new PageFactory())->under(3)->title('Products');

        (new Persister())->persist($page);

        self::assertCount(1, $this->dataMaps);
        self::assertSame(['pages'], array_keys($this->dataMaps[0]));
        self::assertSame(
            [['pid' => 3, 'title' => 'Products', 'doktype' => PageRepository::DOKTYPE_DEFAULT, 'hidden' => 0]],
            array_values($this->dataMaps[0]['pages']),
        );
        self::assertSame([[]], $this->suggestedUids);
        self::assertTrue($page->isPersisted());
        self::assertSame(1001, $page->uid());
    }

    #[Test]
    public function suggestsTheRequestedUid(): void
    {
        $this->logInBackendUser();
        $this->expectDataHandlerRun(static fn(array $row): int => (int)($row['uid'] ?? 0));
        $page = (new PageFactory())->under(0)->withUid(42);

        (new Persister())->persist($page);

        self::assertSame(42, array_values($this->dataMaps[0]['pages'])[0]['uid']);
        self::assertSame([['pages:42' => true]], $this->suggestedUids);
        self::assertSame(42, $page->uid());
    }

    #[Test]
    public function otherUidThanTheRequestedOneIsAnError(): void
    {
        $this->logInBackendUser();
        $this->expectDataHandlerRun();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1763560102);

        (new Persister())->persist((new PageFactory())->under(0)->withUid(42));
    }

    #[Test]
    public function recordsOfAPageAreStoredOnItInTheOrderOfTheTest(): void
    {
        $this->logInBackendUser();
        $this->expectDataHandlerRun();
        $first = (new ContentFactory())->header('First');
        $second = (new ContentFactory())->header('Second');
        $page = (new PageFactory())->under(1)->with($first, $second);

        (new Persister())->persist($page);

        $pagePlaceholder = array_key_first($this->dataMaps[0]['pages']);
        self::assertIsString($pagePlaceholder);
        self::assertStringStartsWith('NEW', $pagePlaceholder);
        $contentPlaceholders = array_keys($this->dataMaps[0]['tt_content']);
        // the first record at the top of the page, every other one after the record before it
        self::assertSame(
            [
                ['pid' => $pagePlaceholder, 'header' => 'First'],
                ['pid' => '-' . $contentPlaceholders[0], 'header' => 'Second'],
            ],
            array_map(
                static fn(array $row): array => ['pid' => $row['pid'], 'header' => $row['header']],
                array_values($this->dataMaps[0]['tt_content']),
            ),
        );
        self::assertTrue($first->isPersisted());
        self::assertTrue($second->isPersisted());
    }

    #[Test]
    public function pagesAreWrittenParentFirst(): void
    {
        $this->logInBackendUser();
        $this->expectDataHandlerRun();
        $parent = (new PageFactory())->under(1)->title('Parent');
        $child = (new PageFactory())->under($parent)->title('Child');
        $grandchild = (new PageFactory())->under($child)->title('Grandchild');

        // the deepest page first: the order of the roots must not matter
        (new Persister())->persist($grandchild, $child, $parent);

        $rows = $this->dataMaps[0]['pages'];
        self::assertSame(['Parent', 'Child', 'Grandchild'], array_column($rows, 'title'));
        $placeholders = array_keys($rows);
        self::assertSame(1, $rows[$placeholders[0]]['pid']);
        self::assertSame($placeholders[0], $rows[$placeholders[1]]['pid']);
        self::assertSame($placeholders[1], $rows[$placeholders[2]]['pid']);
    }

    #[Test]
    public function pageWithRequestedUidIsWrittenBeforeThePagesWithout(): void
    {
        $this->logInBackendUser();
        $this->expectDataHandlerRun(static fn(array $row): ?int => $row['uid'] ?? null);
        $first = (new PageFactory())->under(1)->title('First');
        $folder = (new PageFactory())->under(1)->title('Folder')->withUid(41);
        $sub = (new PageFactory())->under($folder)->title('Sub');
        $deep = (new PageFactory())->under($folder)->title('Deep')->withUid(42);
        $last = (new PageFactory())->under(1)->title('Last');

        try {
            (new Persister())->persist($first, $folder, $sub, $deep, $last);
        } catch (\RuntimeException) {
            // the double creates only the pages with a requested uid: the data map is what is asserted
        }

        $rows = $this->dataMaps[0]['pages'];
        self::assertSame(['Folder', 'Deep', 'First', 'Sub', 'Last'], array_column($rows, 'title'));
        $placeholders = array_combine(array_column($rows, 'title'), array_keys($rows));
        self::assertSame(
            [
                'Folder' => 1,
                'Deep' => $placeholders['Folder'],
                // no page before them is written yet: the top of the page
                'First' => 1,
                'Sub' => $placeholders['Folder'],
                // after "Folder", the page before it that was written last
                'Last' => '-' . $placeholders['Folder'],
            ],
            array_combine(array_column($rows, 'title'), array_column($rows, 'pid')),
        );
    }

    #[Test]
    public function recordUnderAPersistedPageGetsItsUid(): void
    {
        $this->logInBackendUser();
        $this->expectDataHandlerRun();
        $page = new PageFactory();
        $page->markPersisted(8);

        (new Persister())->persist((new ContentFactory())->under($page));

        self::assertSame(['tt_content'], array_keys($this->dataMaps[0]));
        self::assertSame(8, array_values($this->dataMaps[0]['tt_content'])[0]['pid']);
    }

    #[Test]
    public function relationIsWrittenAsListOfPlaceholdersAndTheRelatedRecordInheritsThePage(): void
    {
        $this->logInBackendUser();
        $this->expectDataHandlerRun();
        $this->expectSchemaLookups(1);
        $first = ChildFactory::titled('First');
        $second = ChildFactory::titled('Second');
        $item = (new ItemFactory())->under(5)->children($first, $second);

        (new Persister())->persist($item);

        $children = $this->dataMaps[0]['tx_phixturefixture_child'];
        $placeholders = array_keys($children);
        self::assertSame([5, '-' . $placeholders[0]], array_column($children, 'pid'));
        self::assertSame(['First', 'Second'], array_column($children, 'title'));
        self::assertSame(
            $placeholders[0] . ',' . $placeholders[1],
            array_values($this->dataMaps[0]['tx_phixturefixture_item'])[0]['children'],
        );
    }

    #[Test]
    public function pageIsInheritedWhateverTheOrderOfTheRoots(): void
    {
        $this->logInBackendUser();
        $this->expectDataHandlerRun();
        $this->expectSchemaLookups(2);
        $child = ChildFactory::titled('Child');
        $item = (new ItemFactory())->children($child);
        $owner = (new ItemFactory())->under(5)->related($item);

        // the item is collected before the record it gets its page from
        (new Persister())->persist($item, $owner);

        $items = $this->dataMaps[0]['tx_phixturefixture_item'];
        self::assertSame([5, '-' . array_key_first($items)], array_column($items, 'pid'));
        self::assertSame([5], array_column($this->dataMaps[0]['tx_phixturefixture_child'], 'pid'));
    }

    #[Test]
    public function recordReferencedTwiceIsWrittenOnce(): void
    {
        $this->logInBackendUser();
        $this->expectDataHandlerRun();
        $this->expectSchemaLookups(2);
        $shared = ChildFactory::titled('Shared');
        $first = (new ItemFactory())->under(5)->children($shared);
        $second = (new ItemFactory())->under(5)->related($shared);

        (new Persister())->persist($first, $second);

        self::assertCount(1, $this->dataMaps[0]['tx_phixturefixture_child']);
        self::assertCount(2, $this->dataMaps[0]['tx_phixturefixture_item']);
    }

    #[Test]
    public function persistedRecordIsReferencedByItsUid(): void
    {
        $this->logInBackendUser();
        $this->expectDataHandlerRun();
        $this->expectSchemaLookups(1);
        $child = ChildFactory::titled('Stored');
        $child->markPersisted(77);

        (new Persister())->persist((new ItemFactory())->under(5)->children($child));

        self::assertSame(['tx_phixturefixture_item'], array_keys($this->dataMaps[0]));
        self::assertSame('77', array_values($this->dataMaps[0]['tx_phixturefixture_item'])[0]['children']);
    }

    #[Test]
    public function relationMixingFactoriesWithOtherValuesThanUidsIsRejected(): void
    {
        $this->logInBackendUser();
        $this->expectSchemaLookups(1);
        $item = (new ItemFactory())->under(5)->relatedOfAnyKind([ChildFactory::titled('Child'), ['no' => 'uid']]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1763560105);

        (new Persister())->persist($item);
    }

    #[Test]
    public function errorsOfDataHandlerAreReported(): void
    {
        $this->logInBackendUser();
        $this->expectDataHandlerRun(errors: ['Attempt to insert record on page 3 denied']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1763560103);
        $this->expectExceptionMessageMatches('/Attempt to insert record on page 3 denied/');

        (new Persister())->persist((new PageFactory())->under(3));
    }

    #[Test]
    public function recordDataHandlerDidNotCreateIsReported(): void
    {
        $this->logInBackendUser();
        // a table DataHandler skips without an error, such as a read-only one
        $this->expectDataHandlerRun(static fn(): ?int => null);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1763560101);

        (new Persister())->persist((new PageFactory())->under(3));
    }

    #[Test]
    public function updateWritesTheValuesOfThePersistedRecord(): void
    {
        $this->logInBackendUser();
        $this->expectDataHandlerRun();
        $page = new PageFactory();
        $page->markPersisted(9);

        (new Persister())->update($page, ['title' => 'Changed']);

        self::assertSame([['pages' => [9 => ['title' => 'Changed']]]], $this->dataMaps);
    }

    #[Test]
    public function updateStoresNewRecordsOfTheValuesFirstOnThePageOfTheRecord(): void
    {
        $this->logInBackendUser();
        $this->expectDataHandlerRun();
        $this->expectDataHandlerRun();
        $this->expectSchemaLookups(1);
        $item = (new ItemFactory())->under(5);
        $item->markPersisted(9);
        $child = ChildFactory::titled('New');

        (new Persister())->update($item, ['children' => [$child]]);

        self::assertCount(2, $this->dataMaps);
        self::assertSame(
            [['pid' => 5, 'title' => 'New']],
            array_values($this->dataMaps[0]['tx_phixturefixture_child']),
        );
        self::assertSame(1001, $child->uid());
        self::assertSame(['tx_phixturefixture_item' => [9 => ['children' => '1001']]], $this->dataMaps[1]);
    }

    #[Test]
    public function updateRecordWritesARecordWithoutFactory(): void
    {
        $this->logInBackendUser();
        $this->expectDataHandlerRun();

        (new Persister())->updateRecord('sys_file_metadata', 4, ['title' => 'Title']);

        self::assertSame([['sys_file_metadata' => [4 => ['title' => 'Title']]]], $this->dataMaps);
    }

    private function logInBackendUser(bool $admin = true): void
    {
        $backendUser = self::createStub(BackendUserAuthentication::class);
        $backendUser->method('isAdmin')->willReturn($admin);
        $GLOBALS['BE_USER'] = $backendUser;
    }

    /**
     * Queues a DataHandler double for one run. It records the data map and answers every new record with
     * a uid: 1001, 1002, ... in the order of the data map, or what $uidOf returns for the row.
     *
     * @param (\Closure(array<string, mixed>): ?int)|null $uidOf
     * @param list<non-empty-string> $errors
     */
    private function expectDataHandlerRun(?\Closure $uidOf = null, array $errors = []): void
    {
        $dataHandler = self::createStub(DataHandler::class);
        $dataHandler->errorLog = [];
        $dataHandler->substNEWwithIDs = [];
        /** @var array<string, array<int|string, array<string, mixed>>> $started the data map of this run */
        $started = [];
        $dataHandler->method('start')->willReturnCallback(function (array $dataMap) use ($dataHandler, &$started): void {
            $started = $dataMap;
            $this->dataMaps[] = $dataMap;
            $this->suggestedUids[] = $dataHandler->suggestedInsertUids;
        });
        $dataHandler->method('process_datamap')->willReturnCallback(static function () use ($dataHandler, $uidOf, $errors, &$started): void {
            $nextUid = 1001;
            foreach ($started as $rows) {
                foreach ($rows as $id => $row) {
                    if (!is_string($id)) {
                        continue;
                    }
                    $uid = $uidOf === null ? $nextUid++ : $uidOf($row);
                    if ($uid !== null) {
                        $dataHandler->substNEWwithIDs[$id] = $uid;
                    }
                }
            }
            $dataHandler->errorLog = $errors;
        });
        GeneralUtility::addInstance(DataHandler::class, $dataHandler);
    }

    /**
     * The persister asks TCA once per relation field whether references need a table prefix. Here no
     * table has a schema: plain references.
     */
    private function expectSchemaLookups(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $schemaFactory = self::createStub(TcaSchemaFactory::class);
            $schemaFactory->method('has')->willReturn(false);
            GeneralUtility::addInstance(TcaSchemaFactory::class, $schemaFactory);
        }
    }
}
