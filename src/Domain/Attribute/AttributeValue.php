<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

/**
 * The value an entity has for one attribute. Blank means no value.
 */
final class AttributeValue
{
    public readonly string $value;

    public function __construct(public readonly int $attributeId, string $value)
    {
        $this->value = trim($value);
    }

    public function isEmpty(): bool
    {
        return $this->value === '';
    }
}
