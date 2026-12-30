<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

/**
 * Decides which values a save stores. A value the person may not edit, or
 * whose attribute does not apply to the subject, keeps its stored state. An
 * editable value is set from the submission (a blank clears it); a value
 * that is not submitted keeps its stored state. Forms submit every value
 * they show, an unticked checkbox as a blank.
 */
final class AttributeEdit
{
    /**
     * @param iterable<AttributeDefinition> $definitions of the subject's category
     */
    public static function apply(
        iterable $definitions,
        AttributeSubject $subject,
        AccessContext $access,
        AttributeValues $stored,
        SubmittedAttributeValues $submitted,
    ): AttributeValues {
        $result = $stored;
        foreach ($definitions as $definition) {
            $id = (int) $definition->id;
            if (!$definition->scope->appliesTo(subject: $subject) || !$definition->access->canEdit(context: $access)) {
                continue;
            }

            if ($submitted->has(attributeId: $id)) {
                $result = $result->with(value: new AttributeValue(attributeId: $id, value: (string) $submitted->value(attributeId: $id)));
            }
        }

        return $result;
    }
}
