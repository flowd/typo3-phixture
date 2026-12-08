<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Tests\Fixtures\Factory\Invalid;

use Flowd\Typo3Phixture\Factory\Field;
use Flowd\Typo3Phixture\Factory\RecordFactory;

/**
 * A field property without a type.
 */
final class UntypedFieldFactory extends RecordFactory
{
    protected const string TABLE = 'tt_content';

    /** @var string the type is only documented: that is what the factory rejects */
    #[Field]
    protected $header;
}
