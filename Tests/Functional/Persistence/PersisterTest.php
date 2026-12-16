<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Tests\Functional\Persistence;

use Flowd\Typo3Phixture\Factory\PageFactory;
use Flowd\Typo3Phixture\Persistence\Persister;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\ChildFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\ContentFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\ItemFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\TagFactory;
use Flowd\Typo3Phixture\Tests\Functional\FixtureTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * What DataHandler makes of the graphs: the relation types of TCA, each through a field of the fixture
 * table "item".
 */
final class PersisterTest extends FixtureTestCase
{
    #[Test]
    public function inlineChildrenGetTheirParentAndItsPage(): void
    {
        $first = ChildFactory::titled('First');
        $second = ChildFactory::titled('Second');
        $page = (new PageFactory())->in($this->site());

        $item = (new ItemFactory())->under($page)->children($first, $second)->create();

        self::assertSame(2, (int)$item->get('children'));
        self::assertSame($item->uid(), (int)$first->get('item'));
        self::assertSame($item->uid(), (int)$second->get('item'));
        self::assertSame($page->uid(), $first->pid());
        self::assertSame($page->uid(), $second->pid());
    }

    #[Test]
    public function selectWithMmTableWritesTheMmRows(): void
    {
        $item = (new ItemFactory())->under(1)->tags(2, 1)->create();

        self::assertSame(2, (int)$item->get('tags'));
        $relations = $this->rows('tx_phixturefixture_item_tag_mm', 'sorting');
        self::assertSame([$item->uid(), $item->uid()], array_map(intval(...), array_column($relations, 'uid_local')));
        self::assertSame([2, 1], array_map(intval(...), array_column($relations, 'uid_foreign')));
    }

    #[Test]
    public function groupOnOneTableStoresPlainUids(): void
    {
        $page = (new PageFactory())->in($this->site());

        $item = (new ItemFactory())->under(1)->page($page)->create();

        self::assertSame((string)$page->uid(), (string)$item->get('page'));
    }

    #[Test]
    public function groupOnSeveralTablesStoresUidsWithTheirTable(): void
    {
        $page = (new PageFactory())->in($this->site());
        $child = ChildFactory::titled('Related');

        $item = (new ItemFactory())->under(1)->related($page, $child)->create();

        self::assertSame(
            sprintf('pages_%d,tx_phixturefixture_child_%d', $page->uid(), $child->uid()),
            $item->get('related'),
        );
    }

    #[Test]
    public function recordReferencedFromTwoRecordsIsStoredOnce(): void
    {
        $shared = ChildFactory::titled('Shared');
        $first = (new ItemFactory())->under(1)->related($shared);
        $second = (new ItemFactory())->under(1)->related($shared);

        (new Persister())->persist($first, $second);

        self::assertCount(1, $this->rows('tx_phixturefixture_child'));
        self::assertSame('tx_phixturefixture_child_' . $shared->uid(), $first->get('related'));
        self::assertSame('tx_phixturefixture_child_' . $shared->uid(), $second->get('related'));
    }

    #[Test]
    public function severalGraphsAreWrittenWithOneRun(): void
    {
        $first = (new PageFactory())->in($this->site())->title('First')->with(new ContentFactory());
        $second = (new PageFactory())->in($this->site())->title('Second')->with(new ContentFactory());

        (new Persister())->persist($first, $second);

        self::assertTrue($first->isPersisted());
        self::assertTrue($second->isPersisted());
        self::assertCount(2, $this->rows('tt_content'));
        // the order of the roots is the order in the page tree
        self::assertLessThan((int)$second->get('sorting'), (int)$first->get('sorting'));
    }

    #[Test]
    public function requestedUidIsFreeWhereverItsPageStandsInTheTree(): void
    {
        // the uids the database assigns next: without a requested uid, "Last" and "First" would get them
        $nextUid = max(0, ...array_map(intval(...), array_column($this->rows('pages'), 'uid'))) + 1;
        $first = (new PageFactory())->in($this->site())->title('First');
        $folder = (new PageFactory())->in($this->site())->title('Folder')->withUid($nextUid);
        $sub = (new PageFactory())->under($folder)->title('Sub');
        $deep = (new PageFactory())->under($folder)->title('Deep')->withUid($nextUid + 1);
        $last = (new PageFactory())->in($this->site())->title('Last');

        (new Persister())->persist($first, $folder, $sub, $deep, $last);

        self::assertSame($nextUid, $folder->uid());
        self::assertSame($nextUid + 1, $deep->uid());
        // the order of the test, although the pages with a requested uid are written first
        self::assertLessThan((int)$folder->get('sorting'), (int)$first->get('sorting'));
        self::assertLessThan((int)$last->get('sorting'), (int)$folder->get('sorting'));
        self::assertLessThan((int)$deep->get('sorting'), (int)$sub->get('sorting'));
        self::assertSame($folder->uid(), $sub->pid());
        self::assertSame($folder->uid(), $deep->pid());
    }

    #[Test]
    public function recordWithRequestedUidKeepsItsPlaceAmongTheRecordsOfItsPage(): void
    {
        $first = (new ContentFactory())->header('First');
        $second = (new ContentFactory())->header('Second')->withUid(1);
        $third = (new ContentFactory())->header('Third');
        $fourth = (new ContentFactory())->header('Fourth')->withUid(2);
        $fifth = (new ContentFactory())->header('Fifth');

        (new PageFactory())->in($this->site())->with($first, $second, $third, $fourth, $fifth)->create();

        $rows = $this->rows('tt_content', 'sorting');
        self::assertSame(['First', 'Second', 'Third', 'Fourth', 'Fifth'], array_column($rows, 'header'));
        self::assertSame(1, $second->uid());
        self::assertSame(2, $fourth->uid());
    }

    #[Test]
    public function relationToAPersistedRecordUsesItsUid(): void
    {
        $child = ChildFactory::titled('Stored')->under(1)->create();

        $item = (new ItemFactory())->under(1)->related($child)->create();

        self::assertSame('tx_phixturefixture_child_' . $child->uid(), $item->get('related'));
        self::assertCount(1, $this->rows('tx_phixturefixture_child'));
    }

    #[Test]
    public function tableDataHandlerDoesNotWriteIsReported(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1763560101);

        TagFactory::titled('Third tag')->under(0)->create();
    }

    #[Test]
    public function errorOfDataHandlerIsReported(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1763560103);

        // content is not allowed at the top level of the page tree
        (new ContentFactory())->under(0)->create();
    }

    #[Test]
    public function writesNothingWithoutAnAdmin(): void
    {
        unset($GLOBALS['BE_USER']);

        try {
            (new ContentFactory())->under(1)->create();
            self::fail('Expected the persister to refuse.');
        } catch (\LogicException $exception) {
            self::assertSame(1763560106, $exception->getCode());
        }
        self::assertSame([], $this->rows('tt_content'));
    }
}
