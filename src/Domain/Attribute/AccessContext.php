<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

/**
 * Who is looking at a subject: its owner (or someone acting for the owner) or an admin for it.
 */
final class AccessContext
{
    public function __construct(
        public readonly bool $isOwner,
        public readonly bool $isAdmin,
    ) {
    }

    /**
     * The owner, or someone acting for the owner, without admin rights.
     */
    public static function owner(): self
    {
        return new self(isOwner: true, isAdmin: false);
    }

    /**
     * An admin for the subject who is not its owner.
     */
    public static function admin(): self
    {
        return new self(isOwner: false, isAdmin: true);
    }

    /**
     * Neither owner nor admin: sees and changes only what everyone may.
     */
    public static function nobody(): self
    {
        return new self(isOwner: false, isAdmin: false);
    }
}
