<?php

declare(strict_types=1);

use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeType;

/**
 * Filters entities by their attribute values, with the same meaning in SQL
 * (reservations, users, resources) and in PHP (the schedule):
 * - text matches partially, ignoring case; % and _ are taken literally;
 * - select, date and a ticked checkbox match the value exactly;
 * - an unticked checkbox ("0") matches no stored value as well as "0";
 * - every attribute given must match;
 * - only values stored for the attribute's own category count.
 *
 * The SQL filters do not apply the attribute's scope: a value stored while
 * the attribute applied to the entity still matches after the scope changed.
 * The schedule's filter in PHP checks the scope.
 */
class AttributeFilter
{
    private const UNTICKED = '0';
    private const TICKED = '1';

    /**
     * @param array<int, string> $values attribute id => filter value (blank = no filter)
     * @param iterable<CustomAttribute> $definitions of $category; ids not in it are ignored
     */
    public static function Create(string $entityColumn, AttributeCategory|int $category, array $values, iterable $definitions): ?ISqlFilter
    {
        $category = is_int($category) ? AttributeCategory::from($category) : $category;

        $filtering = self::Filtering(values: $values, definitions: $definitions, category: $category);
        if ($filtering === []) {
            return null;
        }

        // a free form filter binds only its own parameters, so each subquery hangs off a neutral filter
        $filter = new SqlFilterNull();
        foreach ($filtering as [$definition, $value]) {
            $filter->_And(self::Subquery(entityColumn: $entityColumn, category: $category, attribute: $definition, value: $value));
        }

        return $filter;
    }

    /**
     * Whether an entity's value passes one filter value, as Create() decides in SQL.
     *
     * @param string|null $value the entity's value; null when it has none or the viewer may not see it
     */
    public static function Matches(CustomAttribute $definition, ?string $value, string $filterValue): bool
    {
        $type = AttributeType::from($definition->Type());
        if ($type === AttributeType::Checkbox && $filterValue === self::UNTICKED) {
            return $value !== self::TICKED;
        }
        if ($value === null) {
            return false;
        }
        if (self::IsText(type: $type)) {
            return mb_stripos(haystack: $value, needle: $filterValue) !== false;
        }

        return $value === $filterValue;
    }

    /**
     * The attributes a viewer may filter by: those whose values it may see.
     * A SQL filter cannot check each entity, so its context must hold for
     * every entity it runs over; a filter that checks each entity in PHP may
     * pass the best case.
     *
     * @param iterable<CustomAttribute> $definitions
     * @return list<CustomAttribute>
     */
    public static function Offered(iterable $definitions, AccessContext $viewer): array
    {
        $offered = [];
        foreach ($definitions as $definition) {
            if ($definition->Access()->canView(context: $viewer)) {
                $offered[] = $definition;
            }
        }

        return $offered;
    }

    /**
     * The filter values that filter: not blank, for one of the definitions
     * of the category.
     *
     * @param array<int, string> $values attribute id => filter value
     * @param iterable<CustomAttribute> $definitions
     * @return array<int, array{CustomAttribute, string}> attribute id => [definition, filter value]
     */
    public static function Filtering(array $values, iterable $definitions, AttributeCategory $category): array
    {
        $filtering = [];
        foreach ($definitions as $definition) {
            $id = (int) $definition->Id();
            $value = $values[$id] ?? null;
            if ($definition->Category() === $category->value && $value !== null && trim($value) !== '') {
                $filtering[$id] = [$definition, $value];
            }
        }

        return $filtering;
    }

    private static function Subquery(string $entityColumn, AttributeCategory $category, CustomAttribute $attribute, string $value): ISqlFilter
    {
        $id = (int) $attribute->Id();
        $alias = 'afv' . $id;
        $column = static fn (string $name): SqlRepeatingFilterColumn => new SqlRepeatingFilterColumn(tableName: $alias, columnName: $name, index: $id);
        $type = AttributeType::from($attribute->Type());

        $condition = new SqlFilterEquals(columnName: $column(ColumnNames::CUSTOM_ATTRIBUTE_ID), columnValue: $id);
        $condition->_And(new SqlFilterEquals(columnName: $column(ColumnNames::ATTRIBUTE_CATEGORY), columnValue: $category->value));

        $exists = 'EXISTS';
        if ($type === AttributeType::Checkbox && $value === self::UNTICKED) {
            // "no" is no stored value or 0: no ticked value stored
            $exists = 'NOT EXISTS';
            $condition->_And(new SqlFilterEquals(columnName: $column(ColumnNames::CUSTOM_ATTRIBUTE_VALUE), columnValue: self::TICKED));
        } elseif (self::IsText(type: $type)) {
            // the value is taken literally: its wildcards are escaped with
            // MariaDB's default LIKE escape character, the backslash (the
            // connection's sql_mode keeps it), and it is always wrapped
            $literal = addcslashes(string: $value, characters: '\\%_');
            $condition->_And(new SqlFilterLike(columnName: $column(ColumnNames::CUSTOM_ATTRIBUTE_VALUE), columnValue: '%' . $literal . '%'));
        } else {
            $condition->_And(new SqlFilterEquals(columnName: $column(ColumnNames::CUSTOM_ATTRIBUTE_VALUE), columnValue: $value));
        }

        $subquery = new SqlFilterFreeForm(
            "{$exists} (SELECT 1 FROM `" . TableNames::CUSTOM_ATTRIBUTE_VALUES . "` `{$alias}`"
            . " WHERE `{$alias}`.`" . ColumnNames::ATTRIBUTE_ENTITY_ID . "` = {$entityColumn} AND ([condition]))"
        );
        $subquery->Substitute(token: 'condition', filter: $condition);

        return $subquery;
    }

    private static function IsText(AttributeType $type): bool
    {
        return $type === AttributeType::SingleLineText || $type === AttributeType::MultiLineText;
    }
}
