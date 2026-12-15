<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

/**
 * The attribute values of one entity, by attribute id. Immutable; blank values are not held.
 */
final class AttributeValues
{
    /**
     * @param array<int, AttributeValue> $values
     */
    private function __construct(private readonly array $values)
    {
    }

    /**
     * @param iterable<AttributeValue> $values a later value for the same attribute wins
     */
    public static function fromList(iterable $values): self
    {
        $result = new self(values: []);
        foreach ($values as $value) {
            $result = $result->with(value: $value);
        }

        return $result;
    }

    /**
     * @param array<int|string, string|null> $values by attribute id
     */
    public static function fromArray(array $values): self
    {
        $list = [];
        foreach ($values as $id => $value) {
            $list[] = new AttributeValue(attributeId: (int) $id, value: (string) $value);
        }

        return self::fromList(values: $list);
    }

    public function with(AttributeValue $value): self
    {
        if ($value->isEmpty()) {
            return $this->without(attributeId: $value->attributeId);
        }

        $values = $this->values;
        $values[$value->attributeId] = $value;
        ksort($values);

        return new self(values: $values);
    }

    public function without(int $attributeId): self
    {
        $values = $this->values;
        unset($values[$attributeId]);

        return new self(values: $values);
    }

    public function get(int $attributeId): ?AttributeValue
    {
        return $this->values[$attributeId] ?? null;
    }

    public function has(int $attributeId): bool
    {
        return isset($this->values[$attributeId]);
    }

    public function value(int $attributeId): ?string
    {
        return $this->get(attributeId: $attributeId)?->value;
    }

    /**
     * @return array<int, AttributeValue>
     */
    public function all(): array
    {
        return $this->values;
    }

    public function isEmpty(): bool
    {
        return $this->values === [];
    }

    public function diff(AttributeValues $before): AttributeValueChanges
    {
        $set = [];
        foreach ($this->values as $id => $value) {
            if ($before->value(attributeId: $id) !== $value->value) {
                $set[] = $value;
            }
        }

        $removed = array_values(array_filter(
            array: array_keys($before->values),
            callback: fn (int $id): bool => !$this->has(attributeId: $id),
        ));

        return new AttributeValueChanges(set: $set, removed: $removed);
    }
}
