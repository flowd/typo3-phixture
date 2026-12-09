<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Tests\Fixtures\Factory\Invalid;

use Flowd\Typo3Phixture\Factory\Field;
use Flowd\Typo3Phixture\Factory\RecordFactory;

/**
 * A field property typed with an enum that is not backed.
 */
final class UnitEnumFieldFactory extends RecordFactory
{
    protected const string TABLE = 'tt_content';

    #[Field]
    protected ?Size $size;
}
