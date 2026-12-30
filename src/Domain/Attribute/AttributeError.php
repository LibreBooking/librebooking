<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

/**
 * A refused attribute value; the message is produced where it is shown.
 */
final class AttributeError
{
    public function __construct(
        public readonly int $attributeId,
        public readonly AttributeErrorReason $reason,
    ) {
    }
}
