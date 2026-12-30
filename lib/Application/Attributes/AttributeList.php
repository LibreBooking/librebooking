<?php

use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeSubject;
use LibreBooking\Domain\Attribute\AttributeValues;
use LibreBooking\Domain\Attribute\AttributeCategory;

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
     * @return list<array{definition: CustomAttribute, value: ?string}> the attributes whose scope applies and that the viewer may see, with the entity's values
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
     * @var array<int, AttributeValues> by entity id
     */
    private array $values = [];

    /**
     * Marks what the editor may see but not change as read-only: a form shows
     * its value, not a field.
     *
     * @param list<array{definition: CustomAttribute, value: ?string}> $attributes
     * @return list<array{definition: CustomAttribute, value: ?string, readonly: bool}>
     */
    public static function WithReadOnly(array $attributes, AccessContext $editor): array
    {
        return array_map(
            callback: static fn (array $attribute): array => $attribute + ['readonly' => !$attribute['definition']->Access()->canEdit(context: $editor)],
            array: $attributes,
        );
    }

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

    public function AddValues(int $entityId, AttributeValues $values): void
    {
        $this->values[$entityId] = $values;
    }

    public function GetAttributes($entityId, AccessContext $viewer, ?AttributeSubject $subject = null)
    {
        $attributes = [];
        foreach ($this->GetDefinitions(entityId: $entityId, subject: $subject) as $attributeId => $definition) {
            if (!$definition->Access()->canView(context: $viewer)) {
                continue;
            }
            $value = empty($entityId) ? null : ($this->values[(int) $entityId] ?? null)?->value(attributeId: (int) $attributeId);
            $attributes[] = ['definition' => $definition, 'value' => $value];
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

        return match ($category === false ? AttributeCategory::User : $category->Definition()->category) {
            AttributeCategory::Resource => AttributeSubject::forResource(resourceId: $id, resourceTypeId: null, scheduleId: null),
            AttributeCategory::ResourceType => AttributeSubject::forResourceType(resourceTypeId: $id),
            AttributeCategory::Reservation => AttributeSubject::forReservation(ownerId: null, resourceIds: [], resourceTypeIds: [], scheduleIds: []),
            AttributeCategory::User => AttributeSubject::forUser(userId: $id),
        };
    }
}
