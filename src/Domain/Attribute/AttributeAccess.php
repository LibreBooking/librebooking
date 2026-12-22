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

    /**
     * The levels with the submitted ones changed; a level that is not
     * submitted (null) stays.
     *
     * @throws InvalidArgumentException when a level is unknown or the pair is not allowed
     */
    public function withLevels(mixed $viewLevel, mixed $editLevel): self
    {
        $level = static function (mixed $value, AttributeAccessLevel $current, string $name): AttributeAccessLevel {
            if ($value === null) {
                return $current;
            }

            return (is_string($value) ? AttributeAccessLevel::tryFrom($value) : null) ?? throw new InvalidArgumentException(message: sprintf(
                'Unknown %s. Allowed values: %s',
                $name,
                implode(separator: ', ', array: array_column(array: AttributeAccessLevel::cases(), column_key: 'value'))
            ));
        };

        return new self(
            viewLevel: $level(value: $viewLevel, current: $this->viewLevel, name: 'view level'),
            editLevel: $level(value: $editLevel, current: $this->editLevel, name: 'edit level'),
        );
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
