<?php

declare(strict_types=1);

use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeType;

require_once(ROOT_DIR . 'Domain/Access/namespace.php');

class AttributeFilterTest extends TestBase
{
    private const COLUMN = '`u`.`user_id`';

    public function testEachAttributeIsOneSubqueryLimitedToTheEntityTheAttributeAndTheCategory(): void
    {
        $filter = AttributeFilter::Create(
            entityColumn: self::COLUMN,
            category: AttributeCategory::User,
            values: [3 => 'part', 4 => '0', 5 => 'b'],
            definitions: [
                self::Attribute(id: 3, type: AttributeType::SingleLineText),
                self::Attribute(id: 4, type: AttributeType::Checkbox),
                self::Attribute(id: 5, type: AttributeType::Select),
            ],
        );

        $this->assertSame(
            '1=1 AND ( ' . self::Subquery(id: 3, exists: 'EXISTS', comparison: 'LIKE') . ' )'
            . ' AND ( ' . self::Subquery(id: 4, exists: 'NOT EXISTS', comparison: '=') . ' )'
            . ' AND ( ' . self::Subquery(id: 5, exists: 'EXISTS', comparison: '=') . ' )',
            $filter?->Where()
        );
        $this->assertSame(
            [3, 2, '%part%', 4, 2, '1', 5, 2, 'b'],
            array_map(callback: static fn (Criteria $criteria): mixed => $criteria->Value, array: $filter->Criteria())
        );
    }

    public function testValuesAreBoundAsParameters(): void
    {
        $filter = AttributeFilter::Create(
            entityColumn: self::COLUMN,
            category: AttributeCategory::User,
            values: [3 => "x' OR '1'='1"],
            definitions: [self::Attribute(id: 3, type: AttributeType::Select)],
        );

        $this->assertStringNotContainsString("OR '1'='1", (string) $filter?->Where());
        $this->assertSame("x' OR '1'='1", $filter?->Criteria()[2]->Value);
    }

    public function testATextFilterTakesWildcardsLiterally(): void
    {
        $filter = AttributeFilter::Create(
            entityColumn: self::COLUMN,
            category: AttributeCategory::User,
            values: [3 => '50%_a\b'],
            definitions: [self::Attribute(id: 3, type: AttributeType::SingleLineText)],
        );

        $this->assertSame('%50\%\_a\\\\b%', $filter?->Criteria()[2]->Value);
    }

    public function testATickedCheckboxAndADateMatchExactly(): void
    {
        $filter = AttributeFilter::Create(
            entityColumn: self::COLUMN,
            category: AttributeCategory::User,
            values: [4 => '1', 6 => '2026-12-17'],
            definitions: [
                self::Attribute(id: 4, type: AttributeType::Checkbox),
                self::Attribute(id: 6, type: AttributeType::DateTime),
            ],
        );

        $this->assertSame(
            '1=1 AND ( ' . self::Subquery(id: 4, exists: 'EXISTS', comparison: '=') . ' ) AND ( ' . self::Subquery(id: 6, exists: 'EXISTS', comparison: '=') . ' )',
            $filter?->Where()
        );
    }

    public function testBlankValuesUnknownIdsAndOtherCategoriesDoNotFilter(): void
    {
        $filter = AttributeFilter::Create(
            entityColumn: self::COLUMN,
            category: AttributeCategory::User->value,
            values: [3 => ' ', 7 => 'x', 8 => 'x'],
            definitions: [
                self::Attribute(id: 3, type: AttributeType::SingleLineText),
                self::Attribute(id: 8, type: AttributeType::SingleLineText, category: AttributeCategory::Resource),
            ],
        );

        $this->assertNull($filter);
    }

    public function testMatchesAsTheSqlDoes(): void
    {
        $text = self::Attribute(id: 1, type: AttributeType::MultiLineText);
        $checkbox = self::Attribute(id: 2, type: AttributeType::Checkbox);
        $select = self::Attribute(id: 3, type: AttributeType::Select);

        $this->assertTrue(AttributeFilter::Matches(definition: $text, value: 'A Long Text', filterValue: 'long'));
        $this->assertFalse(AttributeFilter::Matches(definition: $text, value: null, filterValue: 'long'));
        $this->assertTrue(AttributeFilter::Matches(definition: $checkbox, value: null, filterValue: '0'));
        $this->assertTrue(AttributeFilter::Matches(definition: $checkbox, value: '0', filterValue: '0'));
        $this->assertFalse(AttributeFilter::Matches(definition: $checkbox, value: '1', filterValue: '0'));
        $this->assertFalse(AttributeFilter::Matches(definition: $checkbox, value: null, filterValue: '1'));
        $this->assertTrue(AttributeFilter::Matches(definition: $select, value: 'b', filterValue: 'b'));
        $this->assertFalse(AttributeFilter::Matches(definition: $select, value: 'bb', filterValue: 'b'));
        $this->assertTrue(AttributeFilter::Matches(definition: $text, value: 'about 50% off', filterValue: '50%'));
        $this->assertFalse(AttributeFilter::Matches(definition: $text, value: '50', filterValue: '5_'));
    }

    private static function Subquery(int $id, string $exists, string $comparison): string
    {
        $column = static fn (string $name): string => "`afv{$id}`.`{$name}`";
        $parameter = static fn (string $name): string => "@repeating{$id}`afv{$id}`.`{$name}`";

        return "{$exists} (SELECT 1 FROM `custom_attribute_values` `afv{$id}` WHERE `afv{$id}`.`entity_id` = " . self::COLUMN . ' AND ('
            . $column('custom_attribute_id') . ' = ' . $parameter('custom_attribute_id')
            . ' AND ( ' . $column('attribute_category') . ' = ' . $parameter('attribute_category') . ' )'
            . ' AND ( ' . $column('attribute_value') . " {$comparison} " . $parameter('attribute_value') . ' )'
            . '))';
    }

    private static function Attribute(int $id, AttributeType $type, AttributeCategory $category = AttributeCategory::User): CustomAttribute
    {
        return CustomAttribute::FromDefinition(definition: new AttributeDefinition(id: $id, label: "attribute {$id}", type: $type, category: $category));
    }
}
