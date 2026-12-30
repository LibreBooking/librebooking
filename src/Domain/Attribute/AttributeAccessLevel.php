<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

/**
 * Who may see or change an attribute's value; stored in custom_attributes.view_level and edit_level.
 */
enum AttributeAccessLevel: string
{
    case Everyone = 'everyone';
    case Owner = 'owner';
    case Admin = 'admin';

    public function allows(AccessContext $context): bool
    {
        return match ($this) {
            self::Everyone => true,
            self::Owner => $context->isOwner || $context->isAdmin,
            self::Admin => $context->isAdmin,
        };
    }

    /**
     * How strict the level is: everyone 0, owner 1, admin 2.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Everyone => 0,
            self::Owner => 1,
            self::Admin => 2,
        };
    }
}
