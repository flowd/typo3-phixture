<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Tests\Fixtures\Factory;

use Flowd\Typo3Phixture\Factory\Field;
use Flowd\Typo3Phixture\Factory\RecordFactory;

final class ChildFactory extends RecordFactory
{
    protected const string TABLE = 'tx_phixturefixture_child';

    #[Field]
    protected string $title;

    public function title(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public static function titled(string $title): static
    {
        $factory = self::new();
        $factory->title = $title;

        return $factory;
    }
}
