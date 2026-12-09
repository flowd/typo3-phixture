<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Tests\Functional\Factory;

use Flowd\Typo3Phixture\Factory\FileFactory;
use Flowd\Typo3Phixture\Factory\PageFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\ChildFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\ContentFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\ItemFactory;
use Flowd\Typo3Phixture\Tests\Functional\FixtureTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Domain\RecordInterface;
use TYPO3\CMS\Core\Resource\FileReference;

final class RecordFactoryTest extends FixtureTestCase
{
    #[Test]
    public function createStoresTheRecordAndMakesTheFactoryItsHandle(): void
    {
        $content = (new ContentFactory())->under($this->pageTree()->rootPage())->header('Hello')->create();

        self::assertTrue($content->isPersisted());
        self::assertGreaterThan(0, $content->uid());
        self::assertSame(1, $content->pid());
        self::assertSame('Hello', $content->get('header'));
        self::assertSame('text', $content->row()['CType']);
        self::assertNull($content->get('no_field_of_the_table'));
    }

    #[Test]
    public function createTwiceStoresOneRecord(): void
    {
        $content = (new ContentFactory())->under(1)->create();
        $uid = $content->uid();

        $content->create();

        self::assertSame($uid, $content->uid());
        self::assertCount(1, $this->rows('tt_content'));
    }

    #[Test]
    public function withUidStoresTheRecordWithThatUid(): void
    {
        $page = (new PageFactory())->in($this->site())->withUid(4711)->create();

        self::assertSame(4711, $page->uid());
        self::assertSame(1, $page->pid());
    }

    #[Test]
    public function rowHasWhatDataHandlerGenerates(): void
    {
        $page = (new PageFactory())->in($this->site())->title('Our products')->create();

        self::assertSame('/our-products', $page->get('slug'));
    }

    #[Test]
    public function updateChangesTheStoredRecord(): void
    {
        $content = (new ContentFactory())->under(1)->header('Before')->create();
        self::assertSame('Before', $content->get('header'));

        $content->header('After')->update();

        self::assertSame('After', $content->get('header'));
        self::assertSame('After', $this->rows('tt_content')[0]['header']);
    }

    #[Test]
    public function updateWritesOnlyTheChanges(): void
    {
        $content = (new ContentFactory())->under(1)->header('Before')->bodytext('Text')->create();
        $this->getConnectionPool()->getConnectionForTable('tt_content')->update('tt_content', ['header' => 'Edited'], ['uid' => $content->uid()]);

        $content->bodytext('Changed')->update();

        self::assertSame('Edited', $content->get('header'));
        self::assertSame('Changed', $content->get('bodytext'));
        self::assertSame([], $content->values());
    }

    #[Test]
    public function updateStoresTheNewRecordsOfARelation(): void
    {
        $page = (new PageFactory())->in($this->site())->create();
        $item = (new ItemFactory())->under($page)->create();
        $child = ChildFactory::titled('Added later');

        $item->children($child)->update();

        self::assertSame(1, (int)$item->get('children'));
        self::assertSame($item->uid(), (int)$child->get('item'));
        self::assertSame($page->uid(), $child->pid());
    }

    #[Test]
    public function recordIsTheStoredRecordAsARecordObjectOfTypo3(): void
    {
        $content = (new ContentFactory())->under(1)->header('Hello')->create();

        $record = $content->record();

        self::assertSame($content->uid(), $record->getUid());
        self::assertSame(1, $record->getPid());
        self::assertSame('tt_content', $record->getMainType());
        self::assertSame('text', $record->getRecordType());
        self::assertSame('Hello', $record->get('header'));
    }

    #[Test]
    public function recordResolvesRelationsToTheRecordsOfTheLinkedFactories(): void
    {
        $first = ChildFactory::titled('First');
        $second = ChildFactory::titled('Second');
        $page = (new PageFactory())->in($this->site())->title('Linked');
        $item = (new ItemFactory())->under(1)->children($first, $second)->page($page)->create();

        $record = $item->record();

        $children = [];
        foreach ($record->get('children') as $child) {
            self::assertInstanceOf(RecordInterface::class, $child);
            $children[$child->getUid()] = $child->get('title');
        }
        // the child table has no sorting field, so the order is not the one of the test
        self::assertEquals([$first->uid() => 'First', $second->uid() => 'Second'], $children);
        $linkedPages = iterator_to_array($record->get('page'), false);
        self::assertCount(1, $linkedPages);
        $linkedPage = $linkedPages[0];
        self::assertInstanceOf(RecordInterface::class, $linkedPage);
        self::assertSame($page->uid(), $linkedPage->getUid());
        self::assertSame('Linked', $linkedPage->get('title'));
    }

    #[Test]
    public function recordResolvesAFileFieldToItsFileReferences(): void
    {
        $document = FileFactory::fromPath(__DIR__ . '/../../Fixtures/Files/document.txt')->title('Terms');
        $item = (new ItemFactory())->under(1)->document($document)->create();

        $references = iterator_to_array($item->record()->get('document'), false);

        self::assertCount(1, $references);
        $reference = $references[0];
        self::assertInstanceOf(FileReference::class, $reference);
        self::assertSame($document->uid(), $reference->getUid());
        self::assertSame('Terms', $reference->getTitle());
        self::assertSame('document.txt', $reference->getName());
    }

    #[Test]
    public function recordShowsTheUpdatesThatCameAfterItWasHandedOut(): void
    {
        $child = ChildFactory::titled('Before');
        $item = (new ItemFactory())->under(1)->title('Before')->children($child)->create();
        $record = $item->record();
        $snapshot = $record->snapshot();
        self::assertSame('Before', $record->get('title'));

        $item->title('After')->update();
        $child->title('After')->update();

        self::assertSame('After', $record->get('title'));
        self::assertSame(['After'], array_map(
            static fn(RecordInterface $child): mixed => $child->get('title'),
            iterator_to_array($record->get('children'), false),
        ));
        self::assertSame('Before', $snapshot->get('title'));
    }

    #[Test]
    public function recordCreatesARecordThatIsNotPersistedYet(): void
    {
        $content = (new ContentFactory())->under(1)->header('Hello');

        $record = $content->record();

        self::assertTrue($content->isPersisted());
        self::assertSame($content->uid(), $record->getUid());
        self::assertSame('Hello', $record->get('header'));
    }

    #[Test]
    public function recordStoresTheChangesOfTheFactory(): void
    {
        $content = (new ContentFactory())->under(1)->header('Before')->create();
        $content->header('After');

        self::assertSame('After', $content->record()->get('header'));
        self::assertSame([], $content->values());
        self::assertSame('After', $this->rows('tt_content')[0]['header']);
    }

    #[Test]
    public function recordThatWasHandedOutStoresTheChangesTheFactoryGotSince(): void
    {
        $content = (new ContentFactory())->under(1)->header('Before')->create();
        $record = $content->record();

        $content->header('After');

        self::assertSame('After', $record->get('header'));
        self::assertSame('After', $this->rows('tt_content')[0]['header']);
    }

    #[Test]
    public function recordOfARecordThatVanishedIsReported(): void
    {
        $content = (new ContentFactory())->under(1)->create();
        $this->getConnectionPool()->getConnectionForTable('tt_content')->delete('tt_content', ['uid' => $content->uid()]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1763560002);

        $content->record()->getUid();
    }

    #[Test]
    public function rowOfARecordThatVanishedIsReported(): void
    {
        $content = (new ContentFactory())->under(1)->create();
        $this->getConnectionPool()->getConnectionForTable('tt_content')->delete('tt_content', ['uid' => $content->uid()]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1763560002);

        $content->row();
    }
}
