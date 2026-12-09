<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Tests\Unit\Factory;

use Flowd\Typo3Phixture\Factory\Field;
use Flowd\Typo3Phixture\Factory\ImageFactory;
use Flowd\Typo3Phixture\Factory\PageFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\ChildFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\ContentFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\ContentType;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\Invalid\DuplicateFieldFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\Invalid\ReadonlyFieldFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\Invalid\StaticFieldFactory;
use Flowd\Typo3Phixture\Tests\Fixtures\Factory\Invalid\UnitEnumFieldFactory;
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
        self::assertSame(['CType' => ContentType::Text, 'colPos' => 0, 'header' => 'Content'], (new ContentFactory())->values());
    }

    #[Test]
    public function propertyWithoutAValueIsNotAField(): void
    {
        self::assertSame([], (new ChildFactory())->values());
    }

    #[Test]
    public function propertyIsMappedToTheNameOfItsField(): void
    {
        $content = (new ContentFactory())->bodytext('Text');

        self::assertSame(
            ['CType' => ContentType::Text, 'colPos' => 0, 'header' => 'Content', 'bodytext' => 'Text'],
            $content->values(),
        );
    }

    #[Test]
    public function fieldsComeInTheOrderOfTheirDeclaration(): void
    {
        self::assertSame(
            ['title', 'doktype', 'hidden', 'slug', 'is_siteroot', 'nav_hide'],
            array_keys((new PageFactory())->navHide()->siteRoot()->slug('/')->values()),
        );
    }

    #[Test]
    public function namesItsTable(): void
    {
        self::assertSame('tt_content', (new ContentFactory())->table());
    }

    #[Test]
    public function fieldsKeepFactoriesAsValues(): void
    {
        $child = ChildFactory::titled('Child');
        $item = (new ItemFactory())->children($child);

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
        yield 'enum that is not backed' => [UnitEnumFieldFactory::class, 1795600017];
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

        (new $factory())->values();
    }

    #[Test]
    public function hasNoPageUntilItIsGivenOne(): void
    {
        self::assertNull((new ContentFactory())->storagePage());
    }

    #[Test]
    public function underTakesAPageUid(): void
    {
        self::assertSame(12, (new ContentFactory())->under(12)->storagePage());
    }

    #[Test]
    public function underTakesAPageFactory(): void
    {
        $page = new PageFactory();

        self::assertSame($page, (new ContentFactory())->under($page)->storagePage());
    }

    #[Test]
    public function underRejectsARecordThatIsNoPage(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(1795600001);

        (new ContentFactory())->under(ChildFactory::titled('No page'));
    }

    #[Test]
    public function inheritsThePageOfTheReferencingRecord(): void
    {
        $content = new ContentFactory();
        $content->inheritPage(12);

        self::assertSame(12, $content->storagePage());
    }

    #[Test]
    public function ownPageWinsOverAnInheritedOne(): void
    {
        $content = (new ContentFactory())->under(5);
        $content->inheritPage(12);

        self::assertSame(5, $content->storagePage());
    }

    #[Test]
    public function hasNoSuggestedUidByDefault(): void
    {
        self::assertNull((new ContentFactory())->suggestedUid());
    }

    #[Test]
    public function withUidSuggestsTheUid(): void
    {
        self::assertSame(42, (new ContentFactory())->withUid(42)->suggestedUid());
    }

    #[Test]
    public function hasNoAttachedRecords(): void
    {
        self::assertSame([], (new ContentFactory())->attachedRecords());
    }

    #[Test]
    public function isNotPersistedAtFirst(): void
    {
        self::assertFalse((new ContentFactory())->isPersisted());
    }

    #[Test]
    public function uidOfARecordThatIsNotPersistedIsRejected(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(1763560001);

        (new ContentFactory())->uid();
    }

    #[Test]
    public function markPersistedMakesItTheHandleOfTheRecord(): void
    {
        $content = new ContentFactory();
        $content->markPersisted(7);

        self::assertTrue($content->isPersisted());
        self::assertSame(7, $content->uid());
    }

    #[Test]
    public function createDoesNothingForAPersistedRecord(): void
    {
        $content = new ContentFactory();
        $content->markPersisted(7);

        self::assertSame($content, $content->create());
        self::assertSame(7, $content->uid());
    }

    #[Test]
    public function fieldsAreEmptiedOnceTheRecordIsPersisted(): void
    {
        $image = (new ImageFactory())->alternative('Stored');
        $content = (new ContentFactory())->header('Stored')->bodytext('Text');
        $image->markPersisted(3);
        $content->markPersisted(7);

        self::assertSame([], $image->values());
        self::assertSame([], $content->values());
    }

    #[Test]
    public function fieldSetOnAPersistedRecordIsAChange(): void
    {
        $content = (new ContentFactory())->header('Stored');
        $content->markPersisted(7);

        $content->bodytext('Changed');

        self::assertSame(['bodytext' => 'Changed'], $content->values());
    }

    #[Test]
    public function publicFieldPropertyIsSetWithoutASetter(): void
    {
        $tag = new TagFactory();
        $tag->title = 'Tag';

        self::assertSame(['title' => 'Tag'], $tag->values());
    }

    #[Test]
    public function createOfAPersistedRecordWithChangesIsRejected(): void
    {
        $content = new ContentFactory();
        $content->markPersisted(7);
        $content->header('Changed');

        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(1795600015);

        $content->create();
    }

    #[Test]
    public function persistedRecordWithChangesCannotBeRead(): void
    {
        $content = new ContentFactory();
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

        (new ContentFactory())->header('Changed')->update();
    }

    #[Test]
    public function updateWithoutAChangeDoesNothing(): void
    {
        $content = new ContentFactory();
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
        $content = new ContentFactory();
        $content->markPersisted(7);

        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(1763560003);

        $change($content);
    }
}
