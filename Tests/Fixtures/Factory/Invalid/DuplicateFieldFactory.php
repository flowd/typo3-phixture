<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Tests\Fixtures\Factory\Invalid;

use Flowd\Typo3Phixture\Factory\Field;
use Flowd\Typo3Phixture\Factory\RecordFactory;

/**
 * Two properties for one field.
 */
final class DuplicateFieldFactory extends RecordFactory
{
    protected const string TABLE = 'tt_content';

    #[Field('header')]
    protected string $title;

    #[Field]
    protected string $header;
}
