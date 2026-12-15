<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

/**
 * Decides whether submitted attribute values are valid for a subject.
 */
final class AttributeCheck
{
    // Y-m-d, optionally with a time (space or T), seconds with a fraction and, with a time, an offset.
    private const DATE = '/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2})(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/';

    /**
     * Checks, per definition: the scope must apply and the person must be
     * allowed to edit the value, otherwise it is skipped; a required value
     * must not be empty, unless an admin leaves it empty; a non-empty value
     * must fit its type, unless it is the stored value unchanged.
     *
     * @param iterable<AttributeDefinition> $definitions of the subject's category
     * @param array<int, string|null> $submitted values by attribute id
     * @param list<int> $unchanged ids whose submitted value is the stored one
     * @return list<AttributeError>
     */
    public static function check(iterable $definitions, AttributeSubject $subject, AccessContext $access, array $submitted, array $unchanged = []): array
    {
        $errors = [];
        foreach ($definitions as $definition) {
            $id = (int) $definition->id;
            if (!$definition->scope->appliesTo(subject: $subject) || !$definition->access->canEdit(context: $access)) {
                continue;
            }

            $value = trim((string) ($submitted[$id] ?? ''));
            if ($value === '') {
                if ($definition->required && !$access->isAdmin) {
                    $errors[] = new AttributeError(attributeId: $id, reason: AttributeErrorReason::Required);
                }
                continue;
            }

            // A stored value is kept even if it no longer fits, for example after an option was renamed
            if (in_array(needle: $id, haystack: $unchanged, strict: true)) {
                continue;
            }

            $reason = self::checkValue(definition: $definition, value: $value);
            if ($reason !== null) {
                $errors[] = new AttributeError(attributeId: $id, reason: $reason);
            }
        }

        return $errors;
    }

    /**
     * @param string $value a non-empty, trimmed value
     */
    public static function checkValue(AttributeDefinition $definition, string $value): ?AttributeErrorReason
    {
        return match ($definition->type) {
            AttributeType::SingleLineText, AttributeType::MultiLineText => $definition->regex === null || preg_match(pattern: $definition->regex, subject: $value) === 1
                ? null
                : AttributeErrorReason::NoMatch,
            AttributeType::Select => in_array(needle: $value, haystack: $definition->options, strict: true) ? null : AttributeErrorReason::NotAnOption,
            AttributeType::Checkbox => in_array(needle: $value, haystack: ['0', '1'], strict: true) ? null : AttributeErrorReason::InvalidType,
            AttributeType::DateTime => self::isDate(value: $value) ? null : AttributeErrorReason::InvalidType,
        };
    }

    private static function isDate(string $value): bool
    {
        if (preg_match(pattern: self::DATE, subject: $value, matches: $parts) !== 1) {
            return false;
        }

        if (!checkdate(month: (int) $parts[2], day: (int) $parts[3], year: (int) $parts[1])) {
            return false;
        }

        return (int) ($parts[4] ?? 0) < 24 && (int) ($parts[5] ?? 0) < 60 && (int) ($parts[6] ?? 0) < 60;
    }
}
