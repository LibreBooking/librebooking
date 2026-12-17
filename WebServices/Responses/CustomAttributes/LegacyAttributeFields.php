<?php

declare(strict_types=1);

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;

/**
 * The attribute fields of the API before scope and levels: appliesToIds,
 * secondaryCategoryId, secondaryEntityIds, adminOnly and isPrivate. They
 * describe a scope of one case with one condition, and two of the levels.
 * CustomAttribute::SetAdminOnly maps adminOnly back.
 */
class LegacyAttributeFields
{
    /**
     * @return int[] the ids of the condition on the category's own dimension, when the scope has a single case
     */
    public static function EntityIds(CustomAttribute $attribute): array
    {
        $definition = $attribute->Definition();
        $dimension = $definition->category->ownDimension();

        return $dimension === null ? [] : ($definition->scope->singleCase()?->condition(dimension: $dimension)->ids ?? []);
    }

    /**
     * @return int|null the CustomAttributeCategory value of a reservation attribute's scope condition
     */
    public static function SecondaryCategory(CustomAttribute $attribute): ?int
    {
        return match (self::SecondaryCondition(attribute: $attribute)?->dimension) {
            ScopeDimension::User => CustomAttributeCategory::USER,
            ScopeDimension::Resource => CustomAttributeCategory::RESOURCE,
            ScopeDimension::ResourceType => CustomAttributeCategory::RESOURCE_TYPE,
            default => null,
        };
    }

    /**
     * @return int[]
     */
    public static function SecondaryEntityIds(CustomAttribute $attribute): array
    {
        return self::SecondaryCondition(attribute: $attribute)->ids ?? [];
    }

    /**
     * 1 when only admins see the value, otherwise 0: the API sends a number.
     */
    public static function AdminOnly(CustomAttribute $attribute): int
    {
        return $attribute->Access()->viewLevel === AttributeAccessLevel::Admin ? 1 : 0;
    }

    public static function IsPrivate(CustomAttribute $attribute): bool
    {
        return $attribute->Access()->viewLevel === AttributeAccessLevel::Owner;
    }

    /**
     * Private means only the owner and admins see the value: it sets the view
     * level to owner, not private sets it to everyone. The edit level stays;
     * it is never below owner. Admin only wins. Only reservation attributes
     * can be private.
     */
    public static function SetPrivate(CustomAttribute $attribute, mixed $isPrivate): void
    {
        $access = $attribute->Access();
        if ($attribute->Definition()->category !== AttributeCategory::Reservation || $access->viewLevel === AttributeAccessLevel::Admin) {
            return;
        }
        $viewLevel = BooleanConverter::ConvertValue($isPrivate) ? AttributeAccessLevel::Owner : AttributeAccessLevel::Everyone;
        if ($viewLevel !== $access->viewLevel) {
            $attribute->ChangeAccess(access: new AttributeAccess(viewLevel: $viewLevel, editLevel: $access->editLevel));
        }
    }

    /**
     * Limits a reservation attribute to users, resources or resource types.
     *
     * @param int|string|null $category a CustomAttributeCategory value; null, or one without entities, clears the scope
     * @param string|int[]|null $entityIds comma-separated ids or a list; none clears the scope
     */
    public static function SetSecondaryEntities(CustomAttribute $attribute, mixed $category, mixed $entityIds): void
    {
        if ($attribute->Definition()->category !== AttributeCategory::Reservation) {
            return;
        }

        $dimension = empty($category) ? null : AttributeCategory::tryFrom((int) $category)?->ownDimension();
        $ids = [];
        if ($dimension !== null && !empty($entityIds)) {
            $ids = is_array($entityIds) ? $entityIds : array_filter(
                array: array_map(callback: intval(...), array: explode(separator: ',', string: (string) $entityIds)),
                callback: static fn (int $id): bool => $id > 0 // a trailing comma gives 0
            );
        }

        $attribute->ChangeScope(scope: $dimension !== null && $ids !== []
            ? AttributeScope::single(conditions: [new ScopeCondition(dimension: $dimension, ids: array_values($ids))])
            : new AttributeScope());
    }

    /**
     * The secondary entities of a reservation attribute: its scope is a single
     * case with exactly one user, resource or resource type condition.
     */
    private static function SecondaryCondition(CustomAttribute $attribute): ?ScopeCondition
    {
        $definition = $attribute->Definition();
        $conditions = $definition->scope->singleCase()->conditions ?? [];
        if ($definition->category !== AttributeCategory::Reservation || count($conditions) !== 1) {
            return null;
        }

        return in_array(needle: $conditions[0]->dimension, haystack: [ScopeDimension::User, ScopeDimension::Resource, ScopeDimension::ResourceType], strict: true)
            ? $conditions[0]
            : null;
    }
}
