<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

/**
 * How an attribute is entered and shown; stored in custom_attributes.display_type.
 */
enum AttributeType: int
{
    case SingleLineText = 1;
    case MultiLineText = 2;
    case Select = 3;
    case Checkbox = 4;
    case DateTime = 5;
}
