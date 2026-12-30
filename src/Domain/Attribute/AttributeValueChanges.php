<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

/**
 * What a save changes: values to set (replacing a stored one) and attributes whose value is removed.
 */
final class AttributeValueChanges
{
    /**
     * @param list<AttributeValue> $set
     * @param list<int> $removed
     */
    public function __construct(
        public readonly array $set = [],
        public readonly array $removed = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->set === [] && $this->removed === [];
    }
}
