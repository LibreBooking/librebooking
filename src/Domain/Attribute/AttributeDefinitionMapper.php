<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

use ColumnNames;

/**
 * Converts between AttributeDefinition and the custom_attributes columns,
 * and parses what administrators type (options as comma-separated text,
 * patterns without delimiters).
 */
final class AttributeDefinitionMapper
{
    /**
     * @param array<string, mixed> $row a custom_attributes row
     */
    public static function fromRow(array $row): AttributeDefinition
    {
        return new AttributeDefinition(
            id: (int)$row[ColumnNames::ATTRIBUTE_ID],
            label: (string)$row[ColumnNames::ATTRIBUTE_LABEL],
            type: AttributeType::from((int)$row[ColumnNames::ATTRIBUTE_TYPE]),
            category: AttributeCategory::from((int)$row[ColumnNames::ATTRIBUTE_CATEGORY]),
            required: (bool)(int)$row[ColumnNames::ATTRIBUTE_REQUIRED],
            regex: self::pattern(regex: $row[ColumnNames::ATTRIBUTE_CONSTRAINT]),
            options: self::options(text: $row[ColumnNames::ATTRIBUTE_POSSIBLE_VALUES]),
            sortOrder: (int)$row[ColumnNames::ATTRIBUTE_SORT_ORDER],
            description: self::description(text: $row[ColumnNames::ATTRIBUTE_DESCRIPTION] ?? null),
            scope: self::scope(text: $row[ColumnNames::ATTRIBUTE_SCOPE] ?? null),
            access: new AttributeAccess(
                viewLevel: AttributeAccessLevel::from((string)($row[ColumnNames::ATTRIBUTE_VIEW_LEVEL] ?? AttributeAccessLevel::Everyone->value)),
                editLevel: AttributeAccessLevel::from((string)($row[ColumnNames::ATTRIBUTE_EDIT_LEVEL] ?? AttributeAccessLevel::Owner->value)),
            ),
        );
    }

    /**
     * @return list<array{int, ScopeDimension, int}> every case, dimension and id of the scope column,
     *         in column order, so it lines up with the descriptions column
     */
    public static function scopePairs(?string $text): array
    {
        if ($text === null || $text === '') {
            return [];
        }

        return array_map(
            callback: static function (string $pair): array {
                [$case, $dimension, $id] = explode(separator: ':', string: $pair, limit: 3);

                return [(int)$case, ScopeDimension::from($dimension), (int)$id];
            },
            array: explode(separator: '!sep!', string: $text)
        );
    }

    /**
     * @param string|null $text the scope column: case:dimension:id entries separated by !sep!
     * @return AttributeScope the cases in ascending case number
     */
    public static function scope(?string $text): AttributeScope
    {
        $ids = [];
        foreach (self::scopePairs(text: $text) as [$case, $dimension, $id]) {
            $ids[$case][$dimension->value][] = $id;
        }
        ksort($ids);

        $cases = [];
        foreach ($ids as $caseIds) {
            $conditions = [];
            foreach ($caseIds as $dimension => $dimensionIds) {
                $conditions[] = new ScopeCondition(dimension: ScopeDimension::from($dimension), ids: $dimensionIds);
            }
            $cases[] = new ScopeCase(conditions: $conditions);
        }

        return new AttributeScope(cases: $cases);
    }

    /**
     * @return list<string> the options in comma-separated text, trimmed, without empty entries
     */
    public static function options(?string $text): array
    {
        $options = array_map(callback: trim(...), array: explode(separator: ',', string: (string)$text));

        return array_values(array_filter(array: $options, callback: static fn (string $option): bool => $option !== ''));
    }

    /**
     * @param list<string> $options
     */
    public static function optionsColumn(array $options): ?string
    {
        return $options === [] ? null : implode(separator: ',', array: $options);
    }

    /**
     * Administrators may type a pattern without its slashes.
     */
    public static function pattern(?string $regex): ?string
    {
        if ($regex === null || trim($regex) === '') {
            return null;
        }

        if (!str_starts_with(haystack: $regex, needle: '/')) {
            $regex = '/' . $regex;
        }
        if (!str_ends_with(haystack: $regex, needle: '/')) {
            $regex = $regex . '/';
        }

        return $regex;
    }

    public static function description(?string $text): ?string
    {
        $text = trim((string)$text);

        return $text === '' ? null : $text;
    }
}
