<?php

use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeDefinitionMapper;
use LibreBooking\Domain\Attribute\AttributeType;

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
     * Label, type, category, constraints, sort order and description.
     */
    protected AttributeDefinition $definition;

    /**
     * @var int[]
     */
    protected $entityIds = [];

    /**
     * @var int[]
     */
    protected $addedEntityIds = [];

    /**
     * @var int[]
     */
    protected $removedEntityIds = [];

    /**
     * @var string[]
     */
    protected $entityDescriptions = [];

    /**
     * @var bool
     */
    protected $adminOnly = false;

    /**
     * @var int|null CustomAttributeCategory value, null when there is no secondary entity
     */
    protected $secondaryCategory;

    /**
     * @var int[]|null
     */
    protected ?array $secondaryEntityIds = [];

    /**
     * @var string[]|null
     */
    protected ?array $secondaryEntityDescriptions = [];

    /**
     * @var bool
     */
    protected $isPrivate = false;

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
        return !empty($this->entityIds);
    }

    /**
     * @return int[]
     */
    public function EntityIds()
    {
        return empty($this->entityIds) ? [] : $this->entityIds;
    }

    /**
     * @return int[]
     */
    public function AddedEntityIds()
    {
        return empty($this->addedEntityIds) ? [] : $this->addedEntityIds;
    }

    /**
     * @return int[]
     */
    public function RemovedEntityIds()
    {
        return empty($this->removedEntityIds) ? [] : $this->removedEntityIds;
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
        return !empty($this->secondaryCategory) && !empty($this->secondaryEntityIds);
    }

    /**
     * @return CustomAttributeCategory|int|null
     */
    public function SecondaryCategory()
    {
        return $this->secondaryCategory;
    }

    /**
     * @return int[]
     */
    public function SecondaryEntityIds()
    {
        return empty($this->secondaryEntityIds) ? [] : $this->secondaryEntityIds;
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
        return (int)$this->adminOnly;
    }

    /**
     * @return bool
     */
    public function IsPrivate()
    {
        return $this->isPrivate;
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
        if ($this->definition->category !== AttributeCategory::Reservation) {
            // null or an empty value means "no entities", as before
            $this->entityIds = is_array($entityIds) ? $entityIds : (empty($entityIds) ? [] : [$entityIds]);
        }
        $this->adminOnly = $adminOnly;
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

    /**
     * @param int[] $entityIds
     * @param bool|int|string $adminOnly
     */
    public static function FromDefinition(AttributeDefinition $definition, array $entityIds = [], mixed $adminOnly = false): CustomAttribute
    {
        $attribute = new CustomAttribute(
            id: $definition->id,
            label: $definition->label,
            type: $definition->type->value,
            category: $definition->category->value,
            regex: $definition->regex,
            required: $definition->required,
            possibleValues: null,
            sortOrder: $definition->sortOrder,
            entityIds: $entityIds,
            adminOnly: $adminOnly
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
        $entityIds = [];
        if (!empty($row[ColumnNames::ATTRIBUTE_ENTITY_IDS])) {
            $entityIds = array_map(intval(...), explode('!sep!', $row[ColumnNames::ATTRIBUTE_ENTITY_IDS]));
        }

        $descriptions = [];
        if (!empty($row[ColumnNames::ATTRIBUTE_ENTITY_DESCRIPTIONS])) {
            $descriptions = explode('!sep!', $row[ColumnNames::ATTRIBUTE_ENTITY_DESCRIPTIONS]);
        }

        $attribute = self::FromDefinition(
            definition: AttributeDefinitionMapper::fromRow(row: $row),
            entityIds: $entityIds,
            adminOnly: $row[ColumnNames::ATTRIBUTE_ADMIN_ONLY]
        );

        $attribute->WithEntityDescriptions($descriptions);

        if (isset($row[ColumnNames::ATTRIBUTE_SECONDARY_CATEGORY])) {
            $attribute->WithSecondaryEntities(
                $row[ColumnNames::ATTRIBUTE_SECONDARY_CATEGORY],
                $row[ColumnNames::ATTRIBUTE_SECONDARY_ENTITY_IDS],
                $row[ColumnNames::ATTRIBUTE_SECONDARY_ENTITY_DESCRIPTIONS]
            );
        }

        if (isset($row[ColumnNames::ATTRIBUTE_IS_PRIVATE])) {
            $attribute->WithIsPrivate($row[ColumnNames::ATTRIBUTE_IS_PRIVATE]);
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
        $current = $this->definition;
        $this->definition = new AttributeDefinition(
            id: $current->id,
            label: (string)$label,
            type: $current->type,
            category: $current->category,
            required: BooleanConverter::ConvertValue($required),
            regex: AttributeDefinitionMapper::pattern(regex: $regex),
            options: AttributeDefinitionMapper::options(text: $possibleValues),
            sortOrder: (int)$sortOrder,
            description: $current->description,
        );

        if ($current->category !== AttributeCategory::Reservation) {
            $entityIds = is_array($entityIds) ? $entityIds : [$entityIds];
            $removed = array_diff($this->entityIds, $entityIds);
            $added = array_diff($entityIds, $this->entityIds);

            if (!empty($removed) || !empty($added)) {
                $this->removedEntityIds = $removed;
                $this->addedEntityIds = $added;
            }

            $this->entityIds = $entityIds;
        }

        $this->adminOnly = $adminOnly;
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

        if (!empty($category) && !empty($entityIds)) {
            $this->secondaryCategory = $category;

            if (is_array($entityIds)) {
                $this->secondaryEntityIds = $entityIds;
            } else {
                $this->secondaryEntityIds = array_map(intval(...), explode(',', $entityIds));
            }

            $descriptions = [];
            if (!empty($entityDescriptions)) {
                $descriptions = explode('!sep!', $entityDescriptions);
            }
            $this->secondaryEntityDescriptions = $descriptions;
        } else {
            $this->secondaryCategory = null;
            $this->secondaryEntityIds = null;
            $this->secondaryEntityDescriptions = null;
        }
    }

    /**
     * @param int|bool $isPrivate
     */
    public function WithIsPrivate($isPrivate)
    {
        $this->isPrivate = BooleanConverter::ConvertValue($isPrivate);
    }

    /**
     * @param string|null $description
     */
    public function WithDescription($description)
    {
        $current = $this->definition;
        $this->definition = new AttributeDefinition(
            id: $current->id,
            label: $current->label,
            type: $current->type,
            category: $current->category,
            required: $current->required,
            regex: $current->regex,
            options: $current->options,
            sortOrder: $current->sortOrder,
            description: AttributeDefinitionMapper::description(text: $description === null ? null : (string)$description),
        );
    }
}
