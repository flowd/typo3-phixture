<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Tests\Fixtures\Factory\Invalid;

/**
 * An enum without values: nothing that could be written to a field.
 */
enum Size
{
    case Small;
    case Large;
}
