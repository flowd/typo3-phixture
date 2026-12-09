<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Tests\Unit\Factory;

use Flowd\Typo3Phixture\Factory\Field;
use Flowd\Typo3Phixture\Factory\ImageFactory;
use Flowd\Typo3Phixture\Factory\PageFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\ChildFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\ContentFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\Invalid\DuplicateFieldFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\Invalid\ReadonlyFieldFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\Invalid\StaticFieldFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\Invalid\UntypedFieldFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\ItemFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\TagFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RecordFactoryTest extends TestCase
{
    #[Test]
    public function startsWithTheDefaultsOfItsProperties(): void
    {
        self::assertSame(['CType' => 'text', 'colPos' => 0, 'header' => 'Content'], ContentFactory::new()->values());
    }

    #[Test]
    public function propertyWithoutAValueIsNotAField(): void
    {
        self::assertSame([], ChildFactory::new()->values());
    }

    #[Test]
    public function propertyIsMappedToTheNameOfItsField(): void
    {
        $content = ContentFactory::new()->bodytext('Text');

        self::assertSame(
            ['CType' => 'text', 'colPos' => 0, 'header' => 'Content', 'bodytext' => 'Text'],
            $content->values(),
        );
    }

    #[Test]
    public function fieldsComeInTheOrderOfTheirDeclaration(): void
    {
        self::assertSame(
            ['title', 'doktype', 'hidden', 'slug', 'is_siteroot', 'nav_hide', 'shortcut', 'url'],
            array_keys(PageFactory::new()->slug('/')->siteRoot()->set('nav_hide', 1)->set('shortcut', 3)->set('url', 'x')->values()),
        );
    }

    #[Test]
    public function namesItsTable(): void
    {
        self::assertSame('tt_content', ContentFactory::new()->table());
    }

    #[Test]
    public function newCreatesANewInstanceWithEveryCall(): void
    {
        // that it is an instance of the called type is what the return type "static" says
        $first = ContentFactory::new();
        $second = ContentFactory::new();

        self::assertNotSame($first, $second);
    }

    #[Test]
    public function setAssignsTheFieldByItsNameInTheTable(): void
    {
        $content = ContentFactory::new()->set('header', 'Hello')->set('bodytext', 'World');

        self::assertSame(
            ['CType' => 'text', 'colPos' => 0, 'header' => 'Hello', 'bodytext' => 'World'],
            $content->values(),
        );
    }

    #[Test]
    public function setRejectsAFieldWithoutProperty(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(1795600010);

        ContentFactory::new()->set('subheader', 'World');
    }

    #[Test]
    public function setRejectsTheNameOfAPropertyThatIsMappedToAnotherField(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(1795600010);

        ContentFactory::new()->set('text', 'World');
    }

    #[Test]
    public function setRejectsAValueOfTheWrongType(): void
    {
        $this->expectException(\TypeError::class);

        ContentFactory::new()->set('colPos', 'left');
    }

    #[Test]
    public function fieldsKeepFactoriesAsValues(): void
    {
        $child = ChildFactory::titled('Child');
        $item = ItemFactory::new()->children($child);

        self::assertSame([$child], $item->values()['children']);
    }

    #[Test]
    public function fieldNameMustNotBeEmpty(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1795600011);

        new Field('');
    }

    /**
     * @return iterable<string, array{class-string<\Flowd\Typo3Phixture\Factory\RecordFactory>, int}>
     */
    public static function invalidFactories(): iterable
    {
        yield 'untyped property' => [UntypedFieldFactory::class, 1795600012];
        yield 'static property' => [StaticFieldFactory::class, 1795600012];
        yield 'readonly property' => [ReadonlyFieldFactory::class, 1795600012];
        yield 'two properties for one field' => [DuplicateFieldFactory::class, 1795600013];
    }

    /**
     * @param class-string<\Flowd\Typo3Phixture\Factory\RecordFactory> $factory
     */
    #[Test]
    #[DataProvider('invalidFactories')]
    public function invalidFieldDeclarationIsRejected(string $factory, int $code): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionCode($code);

        $factory::new()->values();
    }

    #[Test]
    public function hasNoPageUntilItIsGivenOne(): void
    {
        self::assertNull(ContentFactory::new()->storagePage());
    }

    #[Test]
    public function underTakesAPageUid(): void
    {
        self::assertSame(12, ContentFactory::new()->under(12)->storagePage());
    }

    #[Test]
    public function underTakesAPageFactory(): void
    {
        $page = PageFactory::new();

        self::assertSame($page, ContentFactory::new()->under($page)->storagePage());
    }

    #[Test]
    public function underRejectsARecordThatIsNoPage(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(1795600001);

        ContentFactory::new()->under(ChildFactory::titled('No page'));
    }

    #[Test]
    public function inheritsThePageOfTheReferencingRecord(): void
    {
        $content = ContentFactory::new();
        $content->inheritPage(12);

        self::assertSame(12, $content->storagePage());
    }

    #[Test]
    public function ownPageWinsOverAnInheritedOne(): void
    {
        $content = ContentFactory::new()->under(5);
        $content->inheritPage(12);

        self::assertSame(5, $content->storagePage());
    }

    #[Test]
    public function hasNoSuggestedUidByDefault(): void
    {
        self::assertNull(ContentFactory::new()->suggestedUid());
    }

    #[Test]
    public function withUidSuggestsTheUid(): void
    {
        self::assertSame(42, ContentFactory::new()->withUid(42)->suggestedUid());
    }

    #[Test]
    public function hasNoAttachedRecords(): void
    {
        self::assertSame([], ContentFactory::new()->attachedRecords());
    }

    #[Test]
    public function isNotPersistedAtFirst(): void
    {
        self::assertFalse(ContentFactory::new()->isPersisted());
    }

    #[Test]
    public function recordOfARecordThatIsNotPersistedIsRejected(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(1763560001);

        ContentFactory::new()->record();
    }

    #[Test]
    public function uidOfARecordThatIsNotPersistedIsRejected(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(1763560001);

        ContentFactory::new()->uid();
    }

    #[Test]
    public function markPersistedMakesItTheHandleOfTheRecord(): void
    {
        $content = ContentFactory::new();
        $content->markPersisted(7);

        self::assertTrue($content->isPersisted());
        self::assertSame(7, $content->uid());
    }

    #[Test]
    public function createDoesNothingForAPersistedRecord(): void
    {
        $content = ContentFactory::new();
        $content->markPersisted(7);

        self::assertSame($content, $content->create());
        self::assertSame(7, $content->uid());
    }

    #[Test]
    public function fieldsAreEmptiedOnceTheRecordIsPersisted(): void
    {
        $image = ImageFactory::new()->alternative('Stored');
        $content = ContentFactory::new()->header('Stored')->bodytext('Text');
        $image->markPersisted(3);
        $content->markPersisted(7);

        self::assertSame([], $image->values());
        self::assertSame([], $content->values());
    }

    #[Test]
    public function fieldSetOnAPersistedRecordIsAChange(): void
    {
        $content = ContentFactory::new()->header('Stored');
        $content->markPersisted(7);

        $content->bodytext('Changed')->set('colPos', 2);

        self::assertSame(['colPos' => 2, 'bodytext' => 'Changed'], $content->values());
    }

    #[Test]
    public function publicFieldPropertyIsSetWithoutASetter(): void
    {
        $tag = TagFactory::new();
        $tag->title = 'Tag';

        self::assertSame(['title' => 'Tag'], $tag->values());
    }

    #[Test]
    public function createOfAPersistedRecordWithChangesIsRejected(): void
    {
        $content = ContentFactory::new();
        $content->markPersisted(7);
        $content->header('Changed');

        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(1795600015);

        $content->create();
    }

    #[Test]
    public function persistedRecordWithChangesCannotBeRead(): void
    {
        $content = ContentFactory::new();
        $content->markPersisted(7);
        $content->header('Changed');

        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(1795600016);

        $content->get('header');
    }

    #[Test]
    public function updateOfARecordThatIsNotPersistedIsRejected(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(1763560001);

        ContentFactory::new()->header('Changed')->update();
    }

    #[Test]
    public function updateWithoutAChangeDoesNothing(): void
    {
        $content = ContentFactory::new();
        $content->markPersisted(7);

        self::assertSame($content, $content->update());
    }

    /**
     * @return iterable<string, array{\Closure(ContentFactory): mixed}>
     */
    public static function placementsOfAPersistedRecord(): iterable
    {
        yield 'under' => [static fn(ContentFactory $content): mixed => $content->under(3)];
        yield 'withUid' => [static fn(ContentFactory $content): mixed => $content->withUid(3)];
    }

    /**
     * @param \Closure(ContentFactory): mixed $change
     */
    #[Test]
    #[DataProvider('placementsOfAPersistedRecord')]
    public function pageAndUidOfAPersistedRecordCannotBeChanged(\Closure $change): void
    {
        $content = ContentFactory::new();
        $content->markPersisted(7);

        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(1763560003);

        $change($content);
    }
}
