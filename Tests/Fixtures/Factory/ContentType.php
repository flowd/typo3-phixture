<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Tests\Fixtures\Factory;

/**
 * The content types the tests use: a field with a fixed set of values is typed with a backed enum.
 */
enum ContentType: string
{
    case Text = 'text';
    case Header = 'header';
}
