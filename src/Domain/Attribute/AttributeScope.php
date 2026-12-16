<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

/**
 * Where an attribute applies: in any of its cases. No case means everywhere.
 */
final class AttributeScope
{
    /**
     * @var list<ScopeCase>
     */
    public readonly array $cases;

    /**
     * @param ScopeCase[] $cases
     */
    public function __construct(array $cases = [])
    {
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

    public function appliesTo(AttributeSubject $subject): bool
    {
        if ($this->cases === []) {
            return true;
        }
        foreach ($this->cases as $case) {
            if ($case->appliesTo(subject: $subject)) {
                return true;
            }
        }

        return false;
    }
}
