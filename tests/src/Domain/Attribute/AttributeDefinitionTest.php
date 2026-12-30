<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Domain\Attribute;

use CustomAttributeCategory;
use CustomAttributeTypes;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeType;
use TestBase;

class AttributeDefinitionTest extends TestBase
{
    public function testTypesMatchTheStoredNumbers(): void
    {
        $this->assertSame(CustomAttributeTypes::SINGLE_LINE_TEXTBOX, AttributeType::SingleLineText->value);
        $this->assertSame(CustomAttributeTypes::MULTI_LINE_TEXTBOX, AttributeType::MultiLineText->value);
        $this->assertSame(CustomAttributeTypes::SELECT_LIST, AttributeType::Select->value);
        $this->assertSame(CustomAttributeTypes::CHECKBOX, AttributeType::Checkbox->value);
        $this->assertSame(CustomAttributeTypes::DATETIME, AttributeType::DateTime->value);
    }

    public function testCategoriesMatchTheStoredNumbers(): void
    {
        $this->assertSame(CustomAttributeCategory::RESERVATION, AttributeCategory::Reservation->value);
        $this->assertSame(CustomAttributeCategory::USER, AttributeCategory::User->value);
        $this->assertSame(CustomAttributeCategory::RESOURCE, AttributeCategory::Resource->value);
        $this->assertSame(CustomAttributeCategory::RESOURCE_TYPE, AttributeCategory::ResourceType->value);
    }

    public function testDefaultsDescribeAnOptionalAttributeWithoutConstraints(): void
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
    }
}
