<?php

declare(strict_types=1);

use LibreBooking\Domain\Attribute\AttributeValues;

class BookableResourceAttributeValuesTest extends TestBase
{
    public function testChangedValuesReplaceTheLoadedOnes(): void
    {
        $resource = new BookableResource(resourceId: 1, name: 'Room', location: null, contact: null, notes: null, minLength: null, maxLength: null, autoAssign: false, requiresApproval: false, allowMultiday: false, maxParticipants: null, minNoticeAdd: null, maxNotice: null);
        $resource->WithAttributeValues(values: AttributeValues::fromArray(values: [1 => 'same', 2 => 'old', 3 => 'gone']));

        $resource->ChangeAttributeValues(values: AttributeValues::fromArray(values: [1 => 'same', 2 => 'new', 4 => 'added']));

        $this->assertTrue($resource->AttributeValuesChanged());
        $this->assertSame('new', $resource->GetAttributeValue(2));
        $this->assertNull($resource->GetAttributeValue(3));
        $this->assertSame('added', $resource->GetAttributeValue(4));
    }

    public function testLoadedValuesAreNotAChange(): void
    {
        $resource = new FakeBookableResource(1);

        $resource->WithAttributeValues(values: AttributeValues::fromArray(values: [1 => 'a']));

        $this->assertFalse($resource->AttributeValuesChanged());
        $this->assertSame('a', $resource->AttributeValues()->value(attributeId: 1));
    }
}
