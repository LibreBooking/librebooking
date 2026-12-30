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

    public function testDiffListsSetAndRemovedAttributes(): void
    {
        $before = AttributeValues::fromArray(values: [1 => 'same', 2 => 'old', 3 => 'gone']);
        $after = AttributeValues::fromArray(values: [1 => 'same', 2 => 'new', 4 => 'added']);

        $changes = $after->diff(before: $before);

        $this->assertEquals([new AttributeValue(attributeId: 2, value: 'new'), new AttributeValue(attributeId: 4, value: 'added')], $changes->set);
        $this->assertSame([3], $changes->removed);
    }

    public function testNoChangeGivesAnEmptyDiff(): void
    {
        $values = AttributeValues::fromArray(values: [1 => 'a']);

        $this->assertTrue($values->diff(before: AttributeValues::fromArray(values: [1 => ' a ']))->isEmpty());
    }

    public function testValuesCompareAsText(): void
    {
        $changes = AttributeValues::fromArray(values: [1 => '01'])->diff(before: AttributeValues::fromArray(values: [1 => '1']));

        $this->assertEquals([new AttributeValue(attributeId: 1, value: '01')], $changes->set);
    }
}
