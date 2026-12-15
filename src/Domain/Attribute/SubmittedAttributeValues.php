<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

use ArrayIterator;
use IteratorAggregate;
use Traversable;

/**
 * The attribute values of one submission, by attribute id, as they were
 * sent: a blank clears a value, and an attribute that was not sent keeps
 * its stored value. Immutable.
 *
 * @implements IteratorAggregate<int, string>
 */
final class SubmittedAttributeValues implements IteratorAggregate
{
    /**
     * @param array<int, string> $values
     */
    private function __construct(private readonly array $values)
    {
    }

    public static function none(): self
    {
        return new self(values: []);
    }

    /**
     * @param array<int|string, string|null> $values by attribute id; null is a blank
     */
    public static function fromArray(array $values): self
    {
        $sent = [];
        foreach ($values as $id => $value) {
            $sent[(int) $id] = (string) $value;
        }

        return new self(values: $sent);
    }

    public function has(int $attributeId): bool
    {
        return array_key_exists(key: $attributeId, array: $this->values);
    }

    /**
     * The value as sent, '' for a blank, or null when the attribute was not sent.
     */
    public function value(int $attributeId): ?string
    {
        return $this->values[$attributeId] ?? null;
    }

    /**
     * The submission without its blanks, for a form where a blank field
     * means "leave unchanged".
     */
    public function withoutBlanks(): self
    {
        return new self(values: array_filter(array: $this->values, callback: static fn (string $value): bool => $value !== ''));
    }

    public function isEmpty(): bool
    {
        return $this->values === [];
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator(array: $this->values);
    }
}
