<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

use InvalidArgumentException;

/**
 * Where an attribute applies. All conditions must hold; no condition means everywhere.
 */
final class AttributeScope
{
    /**
     * @var list<ScopeCondition>
     */
    public readonly array $conditions;

    /**
     * @param ScopeCondition[] $conditions at most one per dimension
     */
    public function __construct(array $conditions = [])
    {
        $dimensions = array_map(callback: static fn (ScopeCondition $condition): string => $condition->dimension->value, array: $conditions);
        if (count($dimensions) !== count(array_unique(array: $dimensions))) {
            throw new InvalidArgumentException(message: 'A scope has at most one condition per dimension');
        }
        $this->conditions = array_values($conditions);
    }

    public function isEmpty(): bool
    {
        return $this->conditions === [];
    }

    public function condition(ScopeDimension $dimension): ?ScopeCondition
    {
        foreach ($this->conditions as $condition) {
            if ($condition->dimension === $dimension) {
                return $condition;
            }
        }

        return null;
    }

    public function appliesTo(AttributeSubject $subject): bool
    {
        foreach ($this->conditions as $condition) {
            if (array_intersect($condition->ids, $subject->ids(dimension: $condition->dimension)) === []) {
                return false;
            }
        }

        return true;
    }
}
