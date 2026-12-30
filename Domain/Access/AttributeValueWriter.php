<?php

declare(strict_types=1);

use LibreBooking\Domain\Attribute\AttributeValues;

/**
 * Stores the attribute values of one entity in place of its stored ones.
 */
class AttributeValueWriter
{
    public static function Replace(Database $db, int $entityId, int $category, AttributeValues $values): void
    {
        $db->Execute(new DeleteEntityAttributeValuesCommand(entityId: $entityId, category: $category));
        foreach ($values->all() as $value) {
            $db->Execute(new AddAttributeValueCommand(attributeId: $value->attributeId, value: $value->value, entityId: $entityId, attributeCategory: $category));
        }
    }
}
