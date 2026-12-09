<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Tests\Fixtures\Factory;

use Flowd\Typo3Phixture\Factory\PageFactory;

/**
 * A page that reads its stored row from the test instead of the database, for tests without one.
 */
final class StoredPageFactory extends PageFactory
{
    /** @var array<string, mixed> */
    private array $storedRow = [];

    /**
     * @param array<string, mixed> $row
     */
    public static function stored(int $uid, array $row = []): static
    {
        $page = self::new();
        $page->markPersisted($uid);
        $page->storedRow = ['uid' => $uid, ...$row];

        return $page;
    }

    #[\Override]
    public function row(): array
    {
        return $this->storedRow;
    }
}
