<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

/**
 * What an attribute describes; stored in custom_attributes.attribute_category
 * and custom_attribute_values.attribute_category.
 */
enum AttributeCategory: int
{
    case Reservation = 1;
    case User = 2;
    case Resource = 4;
    case ResourceType = 5;

    /**
     * The scope dimension of the entities this category describes; reservations have none.
     */
    public function ownDimension(): ?ScopeDimension
    {
        return match ($this) {
            self::Reservation => null,
            self::User => ScopeDimension::User,
            self::Resource => ScopeDimension::Resource,
            self::ResourceType => ScopeDimension::ResourceType,
        };
    }

    /**
     * The dimensions a scope of this category may limit by, in the order the admin page shows them.
     *
     * @return list<ScopeDimension>
     */
    public function scopeDimensions(): array
    {
        return match ($this) {
            self::User => [ScopeDimension::User, ScopeDimension::Group],
            self::Resource => [ScopeDimension::Resource, ScopeDimension::ResourceType, ScopeDimension::Schedule],
            self::ResourceType => [ScopeDimension::ResourceType],
            self::Reservation => [ScopeDimension::User, ScopeDimension::Group, ScopeDimension::Resource, ScopeDimension::ResourceType, ScopeDimension::Schedule],
        };
    }
}
