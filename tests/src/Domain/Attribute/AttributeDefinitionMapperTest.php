<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Domain\Attribute;

use ColumnNames;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinitionMapper;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\ScopeDimension;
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

    public function testReadsScopeAndLevels(): void
    {
        $definition = AttributeDefinitionMapper::fromRow(row: $this->row(changes: [
            ColumnNames::ATTRIBUTE_SCOPE => '0:resource:7!sep!0:schedule:2!sep!0:schedule:4',
            ColumnNames::ATTRIBUTE_VIEW_LEVEL => 'owner',
            ColumnNames::ATTRIBUTE_EDIT_LEVEL => 'admin',
        ]));

        $this->assertSame([7], $definition->scope->singleCase()?->condition(dimension: ScopeDimension::Resource)?->ids);
        $this->assertSame([2, 4], $definition->scope->singleCase()->condition(dimension: ScopeDimension::Schedule)?->ids);
        $this->assertSame(AttributeAccessLevel::Owner, $definition->access->viewLevel);
        $this->assertSame(AttributeAccessLevel::Admin, $definition->access->editLevel);
    }

    public function testTheMapperGroupsPairsByCase(): void
    {
        $scope = AttributeDefinitionMapper::scope(text: '0:resource:7!sep!0:user:3!sep!0:user:5!sep!2:resource:7!sep!1:user:4');

        $this->assertCount(3, $scope->cases);
        $this->assertSame([3, 5], $scope->cases[0]->condition(dimension: ScopeDimension::User)?->ids);
        $this->assertSame([7], $scope->cases[0]->condition(dimension: ScopeDimension::Resource)?->ids);
        $this->assertSame([4], $scope->cases[1]->condition(dimension: ScopeDimension::User)?->ids);
        $this->assertNull($scope->cases[1]->condition(dimension: ScopeDimension::Resource));
        $this->assertCount(1, $scope->cases[1]->conditions);
        $this->assertSame([7], $scope->cases[2]->condition(dimension: ScopeDimension::Resource)?->ids);
        $this->assertCount(1, $scope->cases[2]->conditions);
    }
}
