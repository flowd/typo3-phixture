<?php

declare(strict_types=1);

namespace Flowd\Typo3Phixture\PHPStan;

use Flowd\Typo3Phixture\Factory\Field;
use PHPStan\Reflection\ExtendedPropertyReflection;
use PHPStan\Rules\Properties\ReadWritePropertiesExtension;

/**
 * Tells PHPStan how a property marked with #[Field] is used: RecordFactory reads it through reflection
 * when the record is written, and it has no value until a setter assigns one.
 *
 * Without it a private field is reported as "never read, only written".
 */
final class FieldPropertiesExtension implements ReadWritePropertiesExtension
{
    #[\Override]
    public function isAlwaysRead(ExtendedPropertyReflection $property, string $propertyName): bool
    {
        return $this->isField($property);
    }

    #[\Override]
    public function isAlwaysWritten(ExtendedPropertyReflection $property, string $propertyName): bool
    {
        return false;
    }

    #[\Override]
    public function isInitialized(ExtendedPropertyReflection $property, string $propertyName): bool
    {
        return $this->isField($property);
    }

    private function isField(ExtendedPropertyReflection $property): bool
    {
        foreach ($property->getAttributes() as $attribute) {
            if ($attribute->getName() === Field::class) {
                return true;
            }
        }

        return false;
    }
}
