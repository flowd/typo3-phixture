<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Tests\Fixtures\Factory;

use Flowd\Typo3Phixture\Factory\Field;
use Flowd\Typo3Phixture\Factory\FileReferenceFactory;
use Flowd\Typo3Phixture\Factory\PageFactory;
use Flowd\Typo3Phixture\Factory\RecordFactory;

final class ItemFactory extends RecordFactory
{
    protected const string TABLE = 'tx_phixturefixture_item';

    #[Field]
    protected string $title = 'Item';

    /** @var list<ChildFactory> */
    #[Field]
    protected array $children;

    #[Field]
    protected string $tags;

    #[Field('page')]
    protected PageFactory $linkedPage;

    /** @var list<RecordFactory> */
    #[Field]
    protected array $related;

    /** @var list<FileReferenceFactory> */
    #[Field]
    protected array $image;

    #[Field]
    protected FileReferenceFactory $document;

    public function title(string $title): static
    {
        $this->assertNotPersisted();
        $this->title = $title;

        return $this;
    }

    public function children(ChildFactory ...$children): static
    {
        $this->assertNotPersisted();
        $this->children = array_values($children);

        return $this;
    }

    /**
     * Tags are static data of the fixture extension: named by uid.
     */
    public function tags(int ...$tagUids): static
    {
        $this->assertNotPersisted();
        $this->tags = implode(',', $tagUids);

        return $this;
    }

    public function page(PageFactory $page): static
    {
        $this->assertNotPersisted();
        $this->linkedPage = $page;

        return $this;
    }

    public function related(RecordFactory ...$records): static
    {
        $this->assertNotPersisted();
        $this->related = array_values($records);

        return $this;
    }

    public function image(FileReferenceFactory ...$images): static
    {
        $this->assertNotPersisted();
        $this->image = array_values($images);

        return $this;
    }

    public function document(FileReferenceFactory $document): static
    {
        $this->assertNotPersisted();
        $this->document = $document;

        return $this;
    }
}
