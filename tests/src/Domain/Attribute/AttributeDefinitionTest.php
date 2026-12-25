<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Domain\Attribute;

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeType;
use TestBase;

class AttributeDefinitionTest extends TestBase
{
    public function testTypesMatchTheStoredNumbers(): void
    {
        $this->assertSame(1, AttributeType::SingleLineText->value);
        $this->assertSame(2, AttributeType::MultiLineText->value);
        $this->assertSame(3, AttributeType::Select->value);
        $this->assertSame(4, AttributeType::Checkbox->value);
        $this->assertSame(5, AttributeType::DateTime->value);
    }

    public function testCategoriesMatchTheStoredNumbers(): void
    {
        $this->assertSame(1, AttributeCategory::Reservation->value);
        $this->assertSame(2, AttributeCategory::User->value);
        $this->assertSame(4, AttributeCategory::Resource->value);
        $this->assertSame(5, AttributeCategory::ResourceType->value);
    }

    public function testDefaults(): void
    {
        $definition = new AttributeDefinition(
            id: null,
            label: 'Badge',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::User,
        );

        $this->assertNull($definition->id);
        $this->assertFalse($definition->required);
        $this->assertNull($definition->regex);
        $this->assertSame([], $definition->options);
        $this->assertSame(0, $definition->sortOrder);
        $this->assertNull($definition->description);
        $this->assertTrue($definition->scope->isEmpty());
        $this->assertEquals(new AttributeAccess(), $definition->access);
    }

    public function testWithChangesOnlyTheNamedFields(): void
    {
        $definition = new AttributeDefinition(id: 3, label: 'Badge', type: AttributeType::SingleLineText, category: AttributeCategory::User, regex: '/^a/', description: 'Shown');

        $changed = $definition->with(label: 'Card', regex: null);

        $this->assertSame('Card', $changed->label);
        $this->assertNull($changed->regex);
        $this->assertSame(3, $changed->id);
        $this->assertSame('Shown', $changed->description);
        $this->assertSame('Badge', $definition->label);
    }
}
