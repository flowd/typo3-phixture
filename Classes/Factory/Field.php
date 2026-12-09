<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\Factory;

/**
 * Marks a property of a factory as a field of the record. Only marked properties are written.
 *
 * The property must be typed. A property without a value (no default, not assigned) is not written, so the
 * default of TCA or DataHandler applies; a property assigned null writes null.
 *
 * A field with a fixed set of values is typed with a backed enum: its value is written. An enum that is not
 * backed has no value to write and is no type for a field.
 *
 * The name is the column of the table. Give it only if it differs from the name of the property.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class Field
{
    public function __construct(public ?string $name = null)
    {
        if ($name === '') {
            throw new \InvalidArgumentException('The name of a field must not be empty: leave it out to use the name of the property.', 1795600011);
        }
    }
}
