<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

/**
 * What an administrator defines for a custom attribute. Immutable; scope and
 * access levels are added with their storage.
 */
final class AttributeDefinition
{
    /**
     * @param int|null $id null until the attribute is stored
     * @param string|null $regex the complete pattern, including its delimiters
     * @param list<string> $options the choices of a select list
     */
    public function __construct(
        public readonly ?int $id,
        public readonly string $label,
        public readonly AttributeType $type,
        public readonly AttributeCategory $category,
        public readonly bool $required = false,
        public readonly ?string $regex = null,
        public readonly array $options = [],
        public readonly int $sortOrder = 0,
        public readonly ?string $description = null,
    ) {
    }
}
