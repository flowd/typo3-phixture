<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Factory;

use Flowd\Typo3Phixture\Site\SiteContext;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class PageFactory extends RecordFactory
{
    protected const string TABLE = 'pages';

    #[Field]
    protected string $title = 'Page';

    #[Field]
    protected int $doktype = PageRepository::DOKTYPE_DEFAULT;

    // DataHandler creates pages hidden unless told otherwise
    #[Field]
    protected int $hidden = 0;

    /** Without a slug, DataHandler generates one from the title. */
    #[Field]
    protected string $slug;

    #[Field('is_siteroot')]
    protected int $siteRoot;

    #[Field('nav_hide')]
    protected int $navHide;

    #[Field]
    protected int $shortcut;

    #[Field]
    protected string $url;

    /** @var list<RecordFactory> */
    private array $content = [];

    public function hidden(bool $hidden = true): static
    {
        $this->assertNotPersisted();
        $this->hidden = (int)$hidden;

        return $this;
    }

    /**
     * Stores the page below the root page of the site.
     */
    public function in(SiteContext $context): static
    {
        if (!$context->isDefaultLanguage()) {
            throw new \LogicException('Translated pages are not implemented yet.', 1763560201);
        }

        return $this->under($context->rootPageId());
    }

    public function title(string $title): static
    {
        $this->assertNotPersisted();
        $this->title = $title;

        return $this;
    }

    public function slug(string $slug): static
    {
        $this->assertNotPersisted();
        $this->slug = $slug;

        return $this;
    }

    public function doktype(int $doktype): static
    {
        $this->assertNotPersisted();
        $this->doktype = $doktype;

        return $this;
    }

    public function siteRoot(): static
    {
        $this->assertNotPersisted();
        $this->siteRoot = 1;
        $this->slug = '/';

        return $this;
    }

    /**
     * Records stored on this page, in this order.
     */
    public function with(RecordFactory ...$records): static
    {
        if ($this->isPersisted()) {
            throw new \LogicException('The page is already persisted: create the record with under($page) instead.', 1763560202);
        }
        array_push($this->content, ...array_values($records));

        return $this;
    }

    /**
     * Absolute frontend URL of the page, also of one the frontend does not show (hidden, not yet published):
     * the router gets the stored row. From the uid alone it would not find such a page and return the URL
     * of the site root instead, which renders with status 200.
     */
    public function url(): string
    {
        $site = GeneralUtility::makeInstance(SiteFinder::class)->getSiteByPageId($this->uid());

        return (string)$site->getRouter()->generateUri($this->row());
    }

    #[\Override]
    public function attachedRecords(): array
    {
        return $this->content;
    }
}
