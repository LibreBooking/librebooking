<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

use InvalidArgumentException;

/**
 * Who may see an attribute's value and who may change it, decided independently.
 * Changing a value one may not see makes no sense, so the edit level is never
 * less strict than the view level, and never everyone.
 */
final class AttributeAccess
{
    public function __construct(
        public readonly AttributeAccessLevel $viewLevel = AttributeAccessLevel::Everyone,
        public readonly AttributeAccessLevel $editLevel = AttributeAccessLevel::Owner,
    ) {
        if ($editLevel === AttributeAccessLevel::Everyone || $editLevel->rank() < $viewLevel->rank()) {
            throw new InvalidArgumentException(
                message: sprintf('Edit level %s is not allowed with view level %s', $editLevel->value, $viewLevel->value)
            );
        }
    }

    public function canView(AccessContext $context): bool
    {
        return $this->viewLevel->allows(context: $context);
    }

    public function canEdit(AccessContext $context): bool
    {
        return $this->editLevel->allows(context: $context);
    }
}
