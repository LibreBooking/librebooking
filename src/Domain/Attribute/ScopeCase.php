<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

use InvalidArgumentException;

/**
 * One case of a scope: it applies when all its conditions hold.
 */
final class ScopeCase
{
    /**
     * @var list<ScopeCondition>
     */
    public readonly array $conditions;

    /**
     * @param ScopeCondition[] $conditions at least one, at most one per dimension
     */
    public function __construct(array $conditions)
    {
        if ($conditions === []) {
            throw new InvalidArgumentException(message: 'A scope case needs at least one condition');
        }
        $dimensions = array_map(callback: static fn (ScopeCondition $condition): string => $condition->dimension->value, array: $conditions);
        if (count($dimensions) !== count(array_unique(array: $dimensions))) {
            throw new InvalidArgumentException(message: 'A scope case has at most one condition per dimension');
        }
        $this->conditions = array_values($conditions);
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
