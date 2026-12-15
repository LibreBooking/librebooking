<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

/**
 * Why a submitted attribute value is refused.
 */
enum AttributeErrorReason: string
{
    case Required = 'required';
    case NotAnOption = 'not_an_option';
    case NoMatch = 'no_match';
    case InvalidType = 'invalid_type';
}
