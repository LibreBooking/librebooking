<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

/**
 * What an administrator defines for a custom attribute. Immutable.
 */
final class AttributeDefinition
{
    /**
     * @param int|null $id null until the attribute is stored
     * @param string|null $regex the complete pattern, including its delimiters
     * @param list<string> $options the choices of a select list
     * scope and access: where it applies and who may see and change it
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
        public readonly AttributeScope $scope = new AttributeScope(),
        public readonly AttributeAccess $access = new AttributeAccess(),
    ) {
    }

    /**
     * A copy with the named fields changed, e.g. with(scope: $scope).
     */
    public function with(mixed ...$changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }
}
