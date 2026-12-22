<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

/**
 * What a scope condition limits by; stored in custom_attribute_scope.dimension.
 */
enum ScopeDimension: string
{
    case User = 'user';
    case Group = 'group';
    case Resource = 'resource';
    case ResourceType = 'resource_type';
    case Schedule = 'schedule';
}
