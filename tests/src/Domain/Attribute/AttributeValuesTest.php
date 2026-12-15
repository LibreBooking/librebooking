<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Domain\Attribute;

use LibreBooking\Domain\Attribute\AttributeValue;
use LibreBooking\Domain\Attribute\AttributeValues;

class AttributeValuesTest extends \TestBase
{
    public function testAValueIsTrimmed(): void
    {
        $this->assertSame('x', (new AttributeValue(attributeId: 1, value: ' x '))->value);
    }

    public function testABlankValueIsNoValue(): void
    {
        $values = AttributeValues::fromArray(values: [1 => 'a', 2 => '  ']);

        $this->assertTrue($values->has(attributeId: 1));
        $this->assertFalse($values->has(attributeId: 2));
        $this->assertFalse($values->with(value: new AttributeValue(attributeId: 1, value: ''))->has(attributeId: 1));
    }

    public function testZeroIsAValue(): void
    {
        $this->assertSame('0', AttributeValues::fromArray(values: [1 => '0'])->value(attributeId: 1));
    }

    public function testValuesAreImmutable(): void
    {
        $values = AttributeValues::fromArray(values: [1 => 'a']);
        $values->with(value: new AttributeValue(attributeId: 2, value: 'b'));

        $this->assertFalse($values->has(attributeId: 2));
    }

    public function testAllIsSortedById(): void
    {
        $values = AttributeValues::fromArray(values: [3 => 'c', 1 => 'a', 2 => 'b']);

        $this->assertSame([1, 2, 3], array_keys($values->all()));
    }

    public function testALaterValueWins(): void
    {
        $values = AttributeValues::fromList(values: [
            new AttributeValue(attributeId: 1, value: 'first'),
            new AttributeValue(attributeId: 1, value: 'second'),
        ]);

        $this->assertSame('second', $values->value(attributeId: 1));
    }

    public function testALaterBlankClearsAnEarlierValue(): void
    {
        $values = AttributeValues::fromList(values: [
            new AttributeValue(attributeId: 1, value: 'first'),
            new AttributeValue(attributeId: 1, value: ' '),
        ]);

        $this->assertFalse($values->has(attributeId: 1));
    }
}
