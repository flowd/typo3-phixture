<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Tests\Fixtures\Factory\Invalid;

use Flowd\Typo3Phixture\Factory\Field;
use Flowd\Typo3Phixture\Factory\RecordFactory;

/**
 * A field property that belongs to the class.
 */
final class StaticFieldFactory extends RecordFactory
{
    protected const string TABLE = 'tt_content';

    #[Field]
    protected static string $header;
}
