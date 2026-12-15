<?php

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeDefinitionMapper;
use LibreBooking\Domain\Attribute\AttributeScope;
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
     * Display names of the entity ids, for the admin page.
     *
     * @var string[]
     */
    protected $entityDescriptions = [];

    /**
     * Display names of the secondary entity ids, for the admin page.
     *
     * @var string[]|null
     */
    protected ?array $secondaryEntityDescriptions = [];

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
     * @return array|string[]
     */
    public function EntityDescriptions()
    {
        return empty($this->entityDescriptions) ? [] : $this->entityDescriptions;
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
        return empty($this->secondaryEntityDescriptions) ? [] : $this->secondaryEntityDescriptions;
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
     * @param $entityId
     * @return bool
     */
    public function AppliesToEntity($entityId)
    {
        if ($this->UniquePerEntity()) {
            return in_array($entityId, $this->EntityIds());
        }
        return true;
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

        // The descriptions column has one entry per scope pair, in the same order. A pair without
        // a valid id is not part of the scope, so its description is dropped with it.
        $pairs = AttributeDefinitionMapper::scopePairs(text: $row[ColumnNames::ATTRIBUTE_SCOPE] ?? null);
        $descriptions = explode(separator: '!sep!', string: (string)($row[ColumnNames::ATTRIBUTE_SCOPE_DESCRIPTIONS] ?? ''));
        $ownDimension = $attribute->definition->category->ownDimension();
        $attribute->entityDescriptions = [];
        $attribute->secondaryEntityDescriptions = [];
        foreach ($pairs as $index => [$dimension, $id]) {
            if ($id < 1) {
                continue;
            }
            if ($dimension === $ownDimension) {
                $attribute->entityDescriptions[] = $descriptions[$index] ?? '';
            } else {
                $attribute->secondaryEntityDescriptions[] = $descriptions[$index] ?? '';
            }
        }

        return $attribute;
    }

    /**
     * @param $value mixed
     * @return bool
     */
    public function SatisfiesRequired(mixed $value): bool
    {
        if (!$this->definition->required) {
            return true;
        }

        $trimmed = trim((string) ($value ?? ''));
        return ($trimmed !== '');
    }

    /**
     * @param $value mixed
     * @return bool
     */
    public function SatisfiesConstraint(mixed $value): bool
    {
        if ($this->definition->regex !== null) {
            return preg_match(pattern: $this->definition->regex, subject: (string) ($value ?? '')) > 0;
        }

        if ($this->definition->options !== []) {
            if (!$this->definition->required) {
                return true;
            }

            return in_array(needle: $value, haystack: $this->definition->options);
        }

        return true;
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
        $this->entityDescriptions = $entityDescriptions;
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
            $this->definition = $this->definition->with(scope: new AttributeScope(conditions: [new ScopeCondition(dimension: $dimension, ids: $ids)]));

            $descriptions = [];
            if (!empty($entityDescriptions)) {
                $descriptions = explode(separator: '!sep!', string: $entityDescriptions);
            }
            $this->secondaryEntityDescriptions = $descriptions;
        } else {
            $this->definition = $this->definition->with(scope: new AttributeScope());
            $this->secondaryEntityDescriptions = null;
        }
    }

    /**
     * Private means only the owner and admins see the value. Admin only wins.
     * Only reservation attributes can be private.
     *
     * @param int|bool $isPrivate
     */
    public function WithIsPrivate($isPrivate)
    {
        $viewLevel = $this->definition->access->viewLevel;
        if ($this->definition->category !== AttributeCategory::Reservation || $viewLevel === AttributeAccessLevel::Admin) {
            return;
        }
        if (BooleanConverter::ConvertValue($isPrivate)) {
            $this->definition = $this->definition->with(access: new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Owner));
        } elseif ($viewLevel === AttributeAccessLevel::Owner) {
            $this->definition = $this->definition->with(access: new AttributeAccess());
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
    protected function SetAdminOnly($adminOnly): void
    {
        if ((bool)(int)$adminOnly) {
            $this->definition = $this->definition->with(access: new AttributeAccess(viewLevel: AttributeAccessLevel::Admin, editLevel: AttributeAccessLevel::Admin));
        } elseif ($this->definition->access->viewLevel === AttributeAccessLevel::Admin) {
            $this->definition = $this->definition->with(access: new AttributeAccess());
        }
    }

    /**
     * The entities a user, resource or resource type attribute is limited to.
     * Reservation attributes ignore them.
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
            array: $this->definition->scope->conditions,
            callback: static fn (ScopeCondition $condition): bool => $condition->dimension !== $dimension
        );
        if ($ids !== []) {
            $conditions[] = new ScopeCondition(dimension: $dimension, ids: $ids);
        }
        $this->definition = $this->definition->with(scope: new AttributeScope(conditions: $conditions));
    }

    private function OwnCondition(): ?ScopeCondition
    {
        $dimension = $this->definition->category->ownDimension();

        return $dimension === null ? null : $this->definition->scope->condition(dimension: $dimension);
    }

    /**
     * The scope condition of a reservation attribute, shown as its secondary entities.
     */
    private function SecondaryCondition(): ?ScopeCondition
    {
        if ($this->definition->category !== AttributeCategory::Reservation) {
            return null;
        }

        return $this->definition->scope->conditions[0] ?? null;
    }
}
