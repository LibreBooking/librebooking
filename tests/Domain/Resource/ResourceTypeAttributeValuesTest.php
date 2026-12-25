<?php

declare(strict_types=1);

use LibreBooking\Domain\Attribute\AttributeValues;

class ResourceTypeAttributeValuesTest extends TestBase
{
    public function testChangedValuesReplaceTheLoadedOnes(): void
    {
        $type = new ResourceType(id: 1, name: 'Type', description: '');
        $type->WithAttributeValues(values: AttributeValues::fromArray(values: [1 => 'same', 2 => 'old', 3 => 'gone']));

        $type->ChangeAttributeValues(values: AttributeValues::fromArray(values: [1 => 'same', 2 => 'new', 4 => 'added']));

        $this->assertTrue($type->AttributeValuesChanged());
        $this->assertSame('new', $type->GetAttributeValue(2));
        $this->assertNull($type->GetAttributeValue(3));
        $this->assertSame('added', $type->GetAttributeValue(4));
    }

    public function testLoadedValuesAreNotAChange(): void
    {
        $type = new ResourceType(id: 1, name: 'Type', description: '');

        $type->WithAttributeValues(values: AttributeValues::fromArray(values: [1 => 'a']));

        $this->assertFalse($type->AttributeValuesChanged());
        $this->assertSame('a', $type->AttributeValues()->value(attributeId: 1));
    }

    public function testAnAttributeListIsLoadedWithoutAChange(): void
    {
        $type = new ResourceType(id: 1, name: 'Type', description: '', attributeList: '5=x!sep!6=y');

        $this->assertSame('x', $type->GetAttributeValue(5));
        $this->assertFalse($type->AttributeValuesChanged());
    }
}
