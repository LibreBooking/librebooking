<?php

use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeSubject;

interface IEntityAttributeList
{
    /**
     * @return array|string[]
     */
    public function GetLabels();

    /**
     * @param int|null $entityId
     * @param AttributeSubject|null $subject what the attributes are for; by default the entity alone
     * @return array|CustomAttribute[] the attributes whose scope applies, by attribute id
     */
    public function GetDefinitions($entityId = null, ?AttributeSubject $subject = null);

    /**
     * @param $entityId int|null
     * @param AccessContext $viewer who sees the values; attributes whose view
     *                              level hides them from the viewer are left out
     * @param AttributeSubject|null $subject what the attributes are for; by default the entity alone
     * @return array|LBAttribute[] the attributes whose scope applies and that the viewer may see, with the entity's values
     */
    public function GetAttributes($entityId, AccessContext $viewer, ?AttributeSubject $subject = null);
}

class AttributeList implements IEntityAttributeList
{
    /**
     * @var array<int, CustomAttribute> by attribute id, in the order added
     */
    private array $definitions = [];

    /**
     * @var array<int, array<int, mixed>> entity id => attribute id => value
     */
    private array $values = [];

    public function AddDefinition(CustomAttribute $attribute)
    {
        $this->definitions[$attribute->Id()] = $attribute;
    }

    /**
     * @return array|string[]
     */
    public function GetLabels()
    {
        return array_values(array_map(callback: static fn (CustomAttribute $attribute): string => $attribute->Label(), array: $this->definitions));
    }

    public function GetDefinitions($entityId = null, ?AttributeSubject $subject = null)
    {
        return CustomAttribute::ApplyingTo(attributes: $this->definitions, subject: $subject ?? $this->EntitySubject(entityId: $entityId));
    }

    /**
     * @param $attributeEntityValue AttributeEntityValue
     */
    public function AddValue($attributeEntityValue)
    {
        $this->values[$attributeEntityValue->EntityId][$attributeEntityValue->AttributeId] = $attributeEntityValue->Value;
    }

    public function GetAttributes($entityId, AccessContext $viewer, ?AttributeSubject $subject = null)
    {
        $attributes = [];
        foreach ($this->GetDefinitions(entityId: $entityId, subject: $subject) as $attributeId => $definition) {
            if (!$definition->Access()->canView(context: $viewer)) {
                continue;
            }
            $value = empty($entityId) ? null : ($this->values[$entityId][$attributeId] ?? null);
            $attributes[] = new LBAttribute(attributeDefinition: $definition, value: $value);
        }

        return $attributes;
    }

    /**
     * The entity known only by its id: enough for limits on the category's own
     * dimension. Callers that know more pass their own subject.
     */
    private function EntitySubject($entityId): AttributeSubject
    {
        $id = empty($entityId) ? null : (int) $entityId;
        $category = reset($this->definitions);

        return match ($category === false ? null : $category->Category()) {
            CustomAttributeCategory::RESOURCE => AttributeSubject::forResource(resourceId: $id, resourceTypeId: null, scheduleId: null),
            CustomAttributeCategory::RESOURCE_TYPE => AttributeSubject::forResourceType(resourceTypeId: $id),
            CustomAttributeCategory::RESERVATION => AttributeSubject::forReservation(ownerId: null, resourceIds: [], resourceTypeIds: [], scheduleIds: []),
            default => AttributeSubject::forUser(userId: $id),
        };
    }
}
