<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Domain\Attribute;

use ColumnNames;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinitionMapper;
use LibreBooking\Domain\Attribute\AttributeType;
use TestBase;

class AttributeDefinitionMapperTest extends TestBase
{
    /**
     * @param array<string, mixed> $changes columns to replace
     * @return array<string, mixed> a custom_attributes row as the database returns it
     */
    private function row(array $changes = []): array
    {
        return array_merge([
            ColumnNames::ATTRIBUTE_ID => '7',
            ColumnNames::ATTRIBUTE_LABEL => 'Colour',
            ColumnNames::ATTRIBUTE_TYPE => '3',
            ColumnNames::ATTRIBUTE_CATEGORY => '4',
            ColumnNames::ATTRIBUTE_CONSTRAINT => null,
            ColumnNames::ATTRIBUTE_REQUIRED => '1',
            ColumnNames::ATTRIBUTE_POSSIBLE_VALUES => 'red,green',
            ColumnNames::ATTRIBUTE_SORT_ORDER => '2',
            ColumnNames::ATTRIBUTE_DESCRIPTION => '  Paint colour  ',
        ], $changes);
    }

    public function testMapsAStringRowToTypedValues(): void
    {
        $definition = AttributeDefinitionMapper::fromRow(row: $this->row());

        $this->assertSame(7, $definition->id);
        $this->assertSame('Colour', $definition->label);
        $this->assertSame(AttributeType::Select, $definition->type);
        $this->assertSame(AttributeCategory::Resource, $definition->category);
        $this->assertTrue($definition->required);
        $this->assertNull($definition->regex);
        $this->assertSame(['red', 'green'], $definition->options);
        $this->assertSame(2, $definition->sortOrder);
        $this->assertSame('Paint colour', $definition->description);
    }

    public function testReadsANotRequiredAttributeAndAMissingDescription(): void
    {
        $row = $this->row(changes: [ColumnNames::ATTRIBUTE_REQUIRED => '0']);
        unset($row[ColumnNames::ATTRIBUTE_DESCRIPTION]);

        $definition = AttributeDefinitionMapper::fromRow(row: $row);

        $this->assertFalse($definition->required);
        $this->assertNull($definition->description);
    }

    public function testParsesOptions(): void
    {
        $this->assertSame(['1', 'abc', '1abc3'], AttributeDefinitionMapper::options(text: '  1, abc    ,1abc3   '));
        $this->assertSame(['a', 'b'], AttributeDefinitionMapper::options(text: 'a,,b, '));
        $this->assertSame([], AttributeDefinitionMapper::options(text: '  '));
        $this->assertSame([], AttributeDefinitionMapper::options(text: null));
    }

    public function testWritesOptionsAsTheColumnStoresThem(): void
    {
        $this->assertSame('red,green', AttributeDefinitionMapper::optionsColumn(options: ['red', 'green']));
        $this->assertNull(AttributeDefinitionMapper::optionsColumn(options: []));
    }

    public function testWrapsAPatternLikeBefore(): void
    {
        $this->assertSame('/^\d+$/', AttributeDefinitionMapper::pattern(regex: '^\d+$'));
        $this->assertSame('/^\d+$/', AttributeDefinitionMapper::pattern(regex: '/^\d+$/'));
        $this->assertSame('/abc/', AttributeDefinitionMapper::pattern(regex: '/abc'));
        $this->assertNull(AttributeDefinitionMapper::pattern(regex: ''));
        $this->assertNull(AttributeDefinitionMapper::pattern(regex: null));
    }

    public function testTrimsADescription(): void
    {
        $this->assertSame('Help', AttributeDefinitionMapper::description(text: '  Help '));
        $this->assertNull(AttributeDefinitionMapper::description(text: '   '));
        $this->assertNull(AttributeDefinitionMapper::description(text: null));
    }
}
