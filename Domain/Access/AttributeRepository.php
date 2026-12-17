<?php

use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeValues;

require_once(ROOT_DIR . 'Domain/CustomAttribute.php');

interface IAttributeRepository
{
    /**
     * @abstract
     * @param CustomAttribute $attribute
     * @return int
     */
    public function Add(CustomAttribute $attribute);

    /**
     * @abstract
     * @param $attributeId int
     * @return CustomAttribute
     */
    public function LoadById($attributeId);

    /**
     * @abstract
     * @param CustomAttribute $attribute
     */
    public function Update(CustomAttribute $attribute);

    /**
     * @abstract
     * @param $attributeId int
     * @return void
     */
    public function DeleteById($attributeId);

    /**
     * @abstract
     * @param int|CustomAttributeCategory $category
     * @return array|CustomAttribute[]
     */
    public function GetByCategory($category);

    /**
     * @abstract
     * @param int|CustomAttributeCategory $category
     * @param array|int[] $entityIds if null is passed, get all entity values
     * @return array<int, AttributeValues> by entity id
     */
    public function GetEntityValues($category, $entityIds = null);
}

class AttributeRepository implements IAttributeRepository
{
    /**
     * @var DomainCache
     */
    private $cache;

    public function __construct()
    {
        $this->cache = new DomainCache();
    }

    public function Add(CustomAttribute $attribute)
    {
        $definition = $attribute->Definition();
        $id = ServiceLocator::GetDatabase()->ExecuteInsert(
            new AddAttributeCommand(
                label: $definition->label,
                type: $definition->type->value,
                category: $definition->category->value,
                regex: $definition->regex,
                required: $definition->required,
                possibleValues: $attribute->PossibleValues(),
                sortOrder: $definition->sortOrder,
                viewLevel: $definition->access->viewLevel->value,
                editLevel: $definition->access->editLevel->value,
                description: $definition->description
            )
        );
        $this->AddScope(attributeId: (int)$id, scope: $definition->scope);

        return $id;
    }

    /**
     * @param int|CustomAttributeCategory $category
     * @return array|CustomAttribute[]
     */
    public function GetByCategory($category)
    {
        if (!$this->cache->Exists($category)) {
            $reader = ServiceLocator::GetDatabase()->Query(new GetAttributesByCategoryCommand($category));

            $attributes = [];
            while ($row = $reader->GetRow()) {
                $attributes[] = CustomAttribute::FromRow($row);
            }

            $this->cache->Add($category, $attributes);
            $reader->Free();
        }

        return $this->cache->Get($category);
    }

    /**
     * @param $attributeId int
     * @return CustomAttribute
     */
    public function LoadById($attributeId)
    {
        $reader = ServiceLocator::GetDatabase()->Query(new GetAttributeByIdCommand($attributeId));

        $attribute = null;
        if ($row = $reader->GetRow()) {
            $attribute = CustomAttribute::FromRow($row);
        }

        $reader->Free();
        return $attribute;
    }

    /**
     * @param CustomAttribute $attribute
     */
    public function Update(CustomAttribute $attribute)
    {
        $definition = $attribute->Definition();
        $db = ServiceLocator::GetDatabase();
        $db->Execute(new UpdateAttributeCommand(
            attributeId: $definition->id,
            label: $definition->label,
            type: $definition->type->value,
            category: $definition->category->value,
            regex: $definition->regex,
            required: $definition->required,
            possibleValues: $attribute->PossibleValues(),
            sortOrder: $definition->sortOrder,
            viewLevel: $definition->access->viewLevel->value,
            editLevel: $definition->access->editLevel->value,
            description: $definition->description
        ));
        $db->Execute(new DeleteAttributeScopeCommand(attributeId: $definition->id));
        $this->AddScope(attributeId: (int)$definition->id, scope: $definition->scope);
    }

    private function AddScope(int $attributeId, AttributeScope $scope): void
    {
        $db = ServiceLocator::GetDatabase();
        foreach ($scope->cases as $caseNo => $case) {
            foreach ($case->conditions as $condition) {
                foreach ($condition->ids as $entityId) {
                    $db->Execute(new AddAttributeScopeCommand(
                        attributeId: $attributeId,
                        caseNo: $caseNo,
                        dimension: $condition->dimension->value,
                        entityId: $entityId
                    ));
                }
            }
        }
    }

    /**
     * @param int|CustomAttributeCategory $category
     * @param int[]|int $entityIds
     * @return array<int, AttributeValues> by entity id
     */
    public function GetEntityValues($category, $entityIds = null)
    {
        $values = [];

        if (!is_array($entityIds) && !empty($entityIds)) {
            $entityIds = [$entityIds];
        }

        if (empty($entityIds)) {
            $reader = ServiceLocator::GetDatabase()
                                    ->Query(new GetAttributeAllValuesCommand($category));
        } else {
            $reader = ServiceLocator::GetDatabase()
                                    ->Query(new GetAttributeMultipleValuesCommand($category, $entityIds));
        }
        while ($row = $reader->GetRow()) {
            $values[(int) $row[ColumnNames::ATTRIBUTE_ENTITY_ID]][(int) $row[ColumnNames::ATTRIBUTE_ID]] = (string) $row[ColumnNames::ATTRIBUTE_VALUE];
        }

        $reader->Free();
        return array_map(callback: AttributeValues::fromArray(...), array: $values);
    }

    public function DeleteById($attributeId)
    {
        ServiceLocator::GetDatabase()->Execute(new DeleteAttributeCommand($attributeId));
        ServiceLocator::GetDatabase()->Execute(new DeleteAttributeValuesCommand($attributeId));
        ServiceLocator::GetDatabase()->Execute(new DeleteAttributeColorRulesCommand($attributeId));
    }
}
