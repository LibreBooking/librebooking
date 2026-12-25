<?php

declare(strict_types=1);

class FakeCustomAttribute extends CustomAttribute
{
    /**
     * A reservation attribute has no entity ids, and a scope cannot hold
     * them; the fake keeps its own.
     *
     * @var int[]
     */
    private array $fakeEntityIds;

    /**
     * @param int $id
     * @param bool $isRequiredOk false makes any value an error
     * @param bool $isRegexOk false makes any value an error
     * @param int|int[]|null $entityIds a single id is wrapped in a list
     * @param bool $adminOnly
     */
    public function __construct($id = 1, $isRequiredOk = true, $isRegexOk = true, $entityIds = [], $adminOnly = false)
    {
        parent::__construct(
            id: $id,
            label: "fakeCustomAttribute$id",
            type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX,
            category: CustomAttributeCategory::RESERVATION,
            regex: $isRequiredOk && $isRegexOk ? null : '/^$/', // matches no value
            required: false,
            possibleValues: null,
            sortOrder: 0,
            entityIds: [],
            adminOnly: $adminOnly
        );
        $this->fakeEntityIds = is_array($entityIds) ? $entityIds : [$entityIds];
    }

    public function EntityIds()
    {
        return $this->fakeEntityIds;
    }

    public function UniquePerEntity()
    {
        return $this->fakeEntityIds !== [];
    }

    public function AppliesToEntity($entityId)
    {
        return $this->fakeEntityIds === [] || in_array(needle: $entityId, haystack: $this->fakeEntityIds);
    }
}

class TestCustomAttribute extends CustomAttribute
{
    /**
     * @param int $id
     * @param string $label
     * @param int|int[] $entityIds a single id is wrapped in a list
     */
    public function __construct($id, $label, $entityIds = [])
    {
        parent::__construct(
            id: $id,
            label: $label,
            type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX,
            category: CustomAttributeCategory::USER,
            regex: null,
            required: false,
            possibleValues: null,
            sortOrder: 0,
            entityIds: is_array($entityIds) ? $entityIds : [$entityIds]
        );
    }
}
