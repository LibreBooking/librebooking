<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

use InvalidArgumentException;

/**
 * Where an attribute applies: in any of its cases. No case means everywhere.
 */
final class AttributeScope
{
    /**
     * The most cases a scope can have: the case_no column is a tinyint unsigned.
     */
    public const MAX_CASES = 255;

    /**
     * @var list<ScopeCase>
     */
    public readonly array $cases;

    /**
     * @param ScopeCase[] $cases at most MAX_CASES
     * @throws InvalidArgumentException when there are more cases than the column can number
     */
    public function __construct(array $cases = [])
    {
        if (count($cases) > self::MAX_CASES) {
            throw new InvalidArgumentException(message: sprintf('A scope has at most %d cases', self::MAX_CASES));
        }
        $this->cases = array_values($cases);
    }

    /**
     * @param ScopeCondition[] $conditions at most one per dimension
     * @return self one case with these conditions, or an empty scope when there are none
     */
    public static function single(array $conditions): self
    {
        return new self(cases: $conditions === [] ? [] : [new ScopeCase(conditions: $conditions)]);
    }

    /**
     * Builds a scope from submitted cases: each case is a list of conditions,
     * each condition a dimension name and a list of ids (an array or object).
     *
     * @throws InvalidArgumentException naming what is wrong, also when a
     *                                  condition limits by a dimension the
     *                                  category does not have
     */
    public static function parse(mixed $cases, AttributeCategory $category): self
    {
        if (!is_array($cases) || !array_is_list($cases)) {
            throw new InvalidArgumentException(message: 'A scope must be a list of cases');
        }

        $parsed = [];
        foreach ($cases as $conditions) {
            if (!is_array($conditions) || !array_is_list($conditions)) {
                throw new InvalidArgumentException(message: 'A scope case must be a list of conditions');
            }
            $parsed[] = new ScopeCase(conditions: array_map(callback: self::parseCondition(...), array: $conditions));
        }
        $scope = new self(cases: $parsed);
        $scope->checkFor(category: $category);

        return $scope;
    }

    /**
     * @throws InvalidArgumentException when a condition limits by a dimension the category does not have
     */
    public function checkFor(AttributeCategory $category): void
    {
        foreach ($this->cases as $case) {
            foreach ($case->conditions as $condition) {
                if (!in_array(needle: $condition->dimension, haystack: $category->scopeDimensions(), strict: true)) {
                    throw new InvalidArgumentException(message: sprintf('A %s attribute cannot be limited by %s', $category->name, $condition->dimension->value));
                }
            }
        }
    }

    public function isEmpty(): bool
    {
        return $this->cases === [];
    }

    /**
     * @return ScopeCase|null the case when there is exactly one
     */
    public function singleCase(): ?ScopeCase
    {
        return count($this->cases) === 1 ? $this->cases[0] : null;
    }

    private static function parseCondition(mixed $condition): ScopeCondition
    {
        $fields = is_object($condition) ? get_object_vars($condition) : $condition;
        $dimension = is_array($fields) && is_string($fields['dimension'] ?? null) ? ScopeDimension::tryFrom($fields['dimension']) : null;
        if ($dimension === null) {
            throw new InvalidArgumentException(message: sprintf(
                'A scope condition needs a dimension, one of %s, and ids',
                implode(separator: ', ', array: array_column(array: ScopeDimension::cases(), column_key: 'value'))
            ));
        }
        $ids = $fields['ids'] ?? null;
        if (!is_array($ids) || array_filter(array: $ids, callback: static fn (mixed $id): bool => !is_int($id) && !(is_string($id) && ctype_digit(text: $id))) !== []) {
            throw new InvalidArgumentException(message: sprintf('The ids of %s must be a list of whole numbers', $dimension->value));
        }

        return new ScopeCondition(dimension: $dimension, ids: $ids);
    }

    /**
     * @param ScopeDimension[] $unknown dimensions not known yet, whose conditions count as met
     */
    public function appliesTo(AttributeSubject $subject, array $unknown = []): bool
    {
        if ($this->cases === []) {
            return true;
        }
        foreach ($this->cases as $case) {
            if ($case->appliesTo(subject: $subject, unknown: $unknown)) {
                return true;
            }
        }

        return false;
    }
}
