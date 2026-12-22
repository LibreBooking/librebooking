<?php

use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeDefinitionMapper;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeSubject;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;

class CustomAttributeTypes
{
    public const SINGLE_LINE_TEXTBOX = 1;
    public const MULTI_LINE_TEXTBOX = 2;
    public const SELECT_LIST = 3;
    public const CHECKBOX = 4;
    public const DATETIME = 5;
}

class CustomAttributeCategory
{
    public const RESERVATION = 1;
    public const USER = 2;
    //const GROUP = 3;
    public const RESOURCE = 4;
    public const RESOURCE_TYPE = 5;
}

class CustomAttribute
{
    /**
     * Everything stored about the attribute, including its scope and access.
     */
    protected AttributeDefinition $definition;

    /**
     * Display names of the scope ids, for the admin page, by dimension and id.
     * An id without a name is shown as #id: its entity is gone.
     *
     * @var array<string, array<int, string>>
     */
    protected array $entityNames = [];

    public function Definition(): AttributeDefinition
    {
        return $this->definition;
    }

    public function Id(): ?int
    {
        return $this->definition->id;
    }

    public function Label(): string
    {
        return $this->definition->label;
    }

    public function PossibleValues(): ?string
    {
        return AttributeDefinitionMapper::optionsColumn(options: $this->definition->options);
    }

    /**
     * @return list<string>
     */
    public function PossibleValueList(): array
    {
        return $this->definition->options;
    }

    public function Regex(): ?string
    {
        return $this->definition->regex;
    }

    public function Required(): bool
    {
        return $this->definition->required;
    }

    /**
     * @return int a CustomAttributeCategory value
     */
    public function Category(): int
    {
        return $this->definition->category->value;
    }

    /**
     * @return int a CustomAttributeTypes value
     */
    public function Type(): int
    {
        return $this->definition->type->value;
    }

    public function SortOrder(): int
    {
        return $this->definition->sortOrder;
    }

    public function Description(): ?string
    {
        return $this->definition->description;
    }

    /**
     * @return bool
     */
    public function UniquePerEntity()
    {
        return $this->OwnCondition() !== null;
    }

    /**
     * @return int[]
     */
    public function EntityIds()
    {
        return $this->OwnCondition()->ids ?? [];
    }

    /**
     * Whether every case of the scope names particular entities: users,
     * resources or resource types for a reservation attribute, the entities
     * it describes otherwise. Such an attribute is left out where values are
     * entered for many entities at once (imports, bulk edit).
     */
    public function LimitedToEntities(): bool
    {
        $dimensions = $this->definition->category === AttributeCategory::Reservation
            ? [ScopeDimension::User, ScopeDimension::Resource, ScopeDimension::ResourceType]
            : [$this->definition->category->ownDimension()];
        foreach ($this->definition->scope->cases as $case) {
            $namesEntities = array_filter(array: $dimensions, callback: static fn (ScopeDimension $dimension): bool => $case->condition(dimension: $dimension) !== null);
            if ($namesEntities === []) {
                return false;
            }
        }

        return !$this->definition->scope->isEmpty();
    }

    /**
     * @return array|string[]
     */
    public function EntityDescriptions()
    {
        return $this->Names(condition: $this->OwnCondition());
    }

    public function HasSecondaryEntities()
    {
        return $this->SecondaryCategory() !== null;
    }

    /**
     * @return int|null the CustomAttributeCategory value of a reservation attribute's scope condition
     */
    public function SecondaryCategory()
    {
        return match ($this->SecondaryCondition()?->dimension) {
            ScopeDimension::User => CustomAttributeCategory::USER,
            ScopeDimension::Resource => CustomAttributeCategory::RESOURCE,
            ScopeDimension::ResourceType => CustomAttributeCategory::RESOURCE_TYPE,
            default => null,
        };
    }

    /**
     * @return int[]
     */
    public function SecondaryEntityIds()
    {
        return $this->SecondaryCondition()->ids ?? [];
    }

    /**
     * @return string[]
     */
    public function SecondaryEntityDescriptions()
    {
        return $this->Names(condition: $this->SecondaryCondition());
    }

    public function Scope(): AttributeScope
    {
        return $this->definition->scope;
    }

    /**
     * @param CustomAttribute[] $attributes
     * @return CustomAttribute[] those whose scope applies to the subject, keys kept
     */
    public static function ApplyingTo(array $attributes, AttributeSubject $subject): array
    {
        return array_filter(array: $attributes, callback: static fn (CustomAttribute $attribute): bool => $attribute->Scope()->appliesTo(subject: $subject));
    }

    /**
     * @param CustomAttribute[] $attributes
     * @return CustomAttribute[] those whose scope applies to the subject and
     *                           whose view level shows them to the viewer, keys kept
     */
    public static function VisibleTo(array $attributes, AttributeSubject $subject, AccessContext $viewer): array
    {
        return array_filter(
            array: self::ApplyingTo(attributes: $attributes, subject: $subject),
            callback: static fn (CustomAttribute $attribute): bool => $attribute->Access()->canView(context: $viewer),
        );
    }

    public function Access(): AttributeAccess
    {
        return $this->definition->access;
    }

    /**
     * @throws InvalidArgumentException when a condition limits by a dimension the category does not have
     */
    public function ChangeScope(AttributeScope $scope): void
    {
        $scope->checkFor(category: $this->definition->category);
        $this->definition = $this->definition->with(scope: $scope);
    }

    public function ChangeAccess(AttributeAccess $access): void
    {
        $this->definition = $this->definition->with(access: $access);
    }

    /**
     * @return list<array<string, list<string>>> per case, the names of each condition's ids by dimension, aligned with the ids
     */
    public function ScopeDescriptions(): array
    {
        $descriptions = [];
        foreach ($this->definition->scope->cases as $case) {
            $names = [];
            foreach ($case->conditions as $condition) {
                $names[$condition->dimension->value] = $this->Names(condition: $condition);
            }
            $descriptions[] = $names;
        }

        return $descriptions;
    }

    /**
     * Returns 1 when the attribute is admin-only, otherwise 0. Kept as an int
     * because the API exposes it as a number.
     */
    public function AdminOnly(): int
    {
        return $this->definition->access->viewLevel === AttributeAccessLevel::Admin ? 1 : 0;
    }

    /**
     * @return bool
     */
    public function IsPrivate()
    {
        return $this->definition->access->viewLevel === AttributeAccessLevel::Owner;
    }

    /**
     * Accepts database values (numeric strings, 0/1) as well as typed ones.
     *
     * @param int|numeric-string|null $id
     * @param string $label
     * @param int|numeric-string $type a CustomAttributeTypes value
     * @param int|numeric-string $category a CustomAttributeCategory value
     * @param string|null $regex
     * @param bool|int|string $required
     * @param string|null $possibleValues
     * @param int|numeric-string $sortOrder
     * @param int[]|int|null $entityIds a list, a single id, or null/empty for none; ignored for reservation attributes
     * @param bool|int|string $adminOnly
     */
    public function __construct(
        $id,
        $label,
        $type,
        $category,
        $regex,
        $required,
        $possibleValues,
        $sortOrder,
        $entityIds = [],
        $adminOnly = false
    ) {
        $this->definition = new AttributeDefinition(
            id: $id === null ? null : (int)$id,
            label: (string)$label,
            type: AttributeType::from((int)$type),
            category: AttributeCategory::from((int)$category),
            required: BooleanConverter::ConvertValue($required),
            regex: AttributeDefinitionMapper::pattern(regex: $regex),
            options: AttributeDefinitionMapper::options(text: $possibleValues),
            sortOrder: (int)$sortOrder,
        );
        $this->SetEntityIds(entityIds: $entityIds);
        $this->SetAdminOnly(adminOnly: $adminOnly);
    }

    /**
     * @static
     * @param string $label
     * @param CustomAttributeTypes|int $type
     * @param CustomAttributeCategory|int $category
     * @param string|null $regex
     * @param bool $required
     * @param string|null $possibleValues
     * @param int $sortOrder
     * @param int[] $entityIds
     * @param bool $adminOnly
     * @return CustomAttribute
     */
    public static function Create(
        $label,
        $type,
        $category,
        $regex,
        $required,
        $possibleValues,
        $sortOrder,
        $entityIds = [],
        $adminOnly = false
    ) {
        return new CustomAttribute(
            null,
            $label,
            $type,
            $category,
            $regex,
            $required,
            $possibleValues,
            $sortOrder,
            $entityIds,
            $adminOnly
        );
    }

    public static function FromDefinition(AttributeDefinition $definition): CustomAttribute
    {
        $attribute = new CustomAttribute(
            id: $definition->id,
            label: $definition->label,
            type: $definition->type->value,
            category: $definition->category->value,
            regex: $definition->regex,
            required: $definition->required,
            possibleValues: null,
            sortOrder: $definition->sortOrder
        );
        $attribute->definition = $definition;

        return $attribute;
    }

    /**
     * @static
     * @param $row array
     * @return CustomAttribute
     */
    public static function FromRow($row)
    {
        $attribute = self::FromDefinition(definition: AttributeDefinitionMapper::fromRow(row: $row));

        // The descriptions column has one entry per scope entry, in the same order. It is
        // empty when the entity is gone.
        $pairs = AttributeDefinitionMapper::scopePairs(text: $row[ColumnNames::ATTRIBUTE_SCOPE] ?? null);
        $descriptions = explode(separator: '!sep!', string: (string)($row[ColumnNames::ATTRIBUTE_SCOPE_DESCRIPTIONS] ?? ''));
        foreach ($pairs as $index => [, $dimension, $id]) {
            $attribute->Name(dimension: $dimension, id: $id, name: $descriptions[$index] ?? '');
        }

        return $attribute;
    }

    /**
     * @param string $label
     * @param string|null $regex
     * @param bool $required
     * @param string|null $possibleValues
     * @param int $sortOrder
     * @param int[] $entityIds
     * @param bool $adminOnly
     */
    public function Update($label, $regex, $required, $possibleValues, $sortOrder, $entityIds, $adminOnly)
    {
        $this->definition = $this->definition->with(
            label: (string)$label,
            required: BooleanConverter::ConvertValue($required),
            regex: AttributeDefinitionMapper::pattern(regex: $regex),
            options: AttributeDefinitionMapper::options(text: $possibleValues),
            sortOrder: (int)$sortOrder,
        );
        $this->SetEntityIds(entityIds: $entityIds);
        $this->SetAdminOnly(adminOnly: $adminOnly);
    }

    /**
     * @param string[] $entityDescriptions
     */
    public function WithEntityDescriptions($entityDescriptions)
    {
        $dimension = $this->definition->category->ownDimension();
        if ($dimension === null) {
            return;
        }
        foreach (array_values($this->EntityIds()) as $index => $id) {
            $this->Name(dimension: $dimension, id: $id, name: (string)($entityDescriptions[$index] ?? ''));
        }
    }

    /**
     * @param int|CustomAttributeCategory|null $category null clears the secondary entities
     * @param string|int[]|null $entityIds comma-separated IDs or an array; null clears
     * @param string|null $entityDescriptions
     */
    public function WithSecondaryEntities($category, $entityIds, $entityDescriptions = null)
    {
        if ($this->definition->category !== AttributeCategory::Reservation) {
            return;
        }

        // An unknown category, or one without entities, means no secondary scope.
        $dimension = empty($category) ? null : AttributeCategory::tryFrom((int)$category)?->ownDimension();
        $ids = [];
        if ($dimension !== null && !empty($entityIds)) {
            $ids = is_array($entityIds) ? $entityIds : array_filter(
                array: array_map(callback: intval(...), array: explode(separator: ',', string: $entityIds)),
                callback: static fn (int $id): bool => $id > 0 // a trailing comma gives 0
            );
        }
        if ($dimension !== null && $ids !== []) {
            $this->definition = $this->definition->with(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: $dimension, ids: $ids)]));

            $descriptions = empty($entityDescriptions) ? [] : explode(separator: '!sep!', string: $entityDescriptions);
            foreach (array_values($ids) as $index => $id) {
                $this->Name(dimension: $dimension, id: (int)$id, name: $descriptions[$index] ?? '');
            }
        } else {
            $this->definition = $this->definition->with(scope: new AttributeScope());
        }
    }

    /**
     * Private means only the owner and admins see the value: it sets the view
     * level to owner, not private sets it to everyone. The edit level stays;
     * it is never below owner. Admin only wins. Only reservation attributes
     * can be private.
     *
     * @param int|bool $isPrivate
     */
    public function WithIsPrivate($isPrivate)
    {
        $access = $this->definition->access;
        if ($this->definition->category !== AttributeCategory::Reservation || $access->viewLevel === AttributeAccessLevel::Admin) {
            return;
        }
        $viewLevel = BooleanConverter::ConvertValue($isPrivate) ? AttributeAccessLevel::Owner : AttributeAccessLevel::Everyone;
        if ($viewLevel !== $access->viewLevel) {
            $this->definition = $this->definition->with(access: new AttributeAccess(viewLevel: $viewLevel, editLevel: $access->editLevel));
        }
    }

    /**
     * @param string|null $description
     */
    public function WithDescription($description)
    {
        $this->definition = $this->definition->with(description: AttributeDefinitionMapper::description(text: $description === null ? null : (string)$description));
    }

    /**
     * Admin only means only admins see and change the value.
     *
     * @param bool|int|string|null $adminOnly
     */
    public function SetAdminOnly($adminOnly): void
    {
        if ((bool)(int)$adminOnly) {
            $this->definition = $this->definition->with(access: new AttributeAccess(viewLevel: AttributeAccessLevel::Admin, editLevel: AttributeAccessLevel::Admin));
        } elseif ($this->definition->access->viewLevel === AttributeAccessLevel::Admin) {
            $this->definition = $this->definition->with(access: new AttributeAccess());
        }
    }

    /**
     * The entities a user, resource or resource type attribute is limited to.
     * Reservation attributes ignore them. The scope becomes one case: the
     * other conditions of a single case stay, several cases are replaced.
     *
     * @param int[]|int|null $entityIds a list, a single id, or null/empty for none
     */
    private function SetEntityIds($entityIds): void
    {
        $dimension = $this->definition->category->ownDimension();
        if ($dimension === null) {
            return;
        }

        $ids = is_array($entityIds) ? $entityIds : (empty($entityIds) ? [] : [$entityIds]);
        $conditions = array_filter(
            array: $this->definition->scope->singleCase()->conditions ?? [],
            callback: static fn (ScopeCondition $condition): bool => $condition->dimension !== $dimension
        );
        if ($ids !== []) {
            $conditions[] = new ScopeCondition(dimension: $dimension, ids: $ids);
        }
        $this->definition = $this->definition->with(scope: AttributeScope::single(conditions: $conditions));
    }

    /**
     * The condition on the category's own dimension, when the scope has a single case.
     */
    private function OwnCondition(): ?ScopeCondition
    {
        $dimension = $this->definition->category->ownDimension();

        return $dimension === null ? null : $this->definition->scope->singleCase()?->condition(dimension: $dimension);
    }

    /**
     * The secondary entities of a reservation attribute: its scope is a single
     * case with exactly one user, resource or resource type condition.
     */
    private function SecondaryCondition(): ?ScopeCondition
    {
        $conditions = $this->definition->scope->singleCase()->conditions ?? [];
        if ($this->definition->category !== AttributeCategory::Reservation || count($conditions) !== 1) {
            return null;
        }

        return in_array(needle: $conditions[0]->dimension, haystack: [ScopeDimension::User, ScopeDimension::Resource, ScopeDimension::ResourceType], strict: true)
            ? $conditions[0]
            : null;
    }

    /**
     * @return list<string> the names of the condition's ids, #id for an entity that is gone
     */
    private function Names(?ScopeCondition $condition): array
    {
        if ($condition === null) {
            return [];
        }

        return array_map(
            callback: fn (int $id): string => $this->entityNames[$condition->dimension->value][$id] ?? '#' . $id,
            array: $condition->ids
        );
    }

    private function Name(ScopeDimension $dimension, int $id, string $name): void
    {
        if ($id > 0 && $name !== '') {
            $this->entityNames[$dimension->value][$id] = $name;
        }
    }
}
