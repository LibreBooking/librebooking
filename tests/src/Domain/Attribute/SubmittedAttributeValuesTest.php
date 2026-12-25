<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Domain\Attribute;

use LibreBooking\Domain\Attribute\SubmittedAttributeValues;

class SubmittedAttributeValuesTest extends \TestBase
{
    public function testABlankIsSentAndClears(): void
    {
        $values = SubmittedAttributeValues::fromArray(values: [1 => '', 2 => null]);

        $this->assertTrue($values->has(attributeId: 1));
        $this->assertSame('', $values->value(attributeId: 1));
        $this->assertSame('', $values->value(attributeId: 2));
    }

    public function testAnAttributeThatIsNotSentHasNoValue(): void
    {
        $values = SubmittedAttributeValues::fromArray(values: [1 => 'a']);

        $this->assertFalse($values->has(attributeId: 2));
        $this->assertNull($values->value(attributeId: 2));
    }

    public function testIdsAreReadAsNumbers(): void
    {
        $values = SubmittedAttributeValues::fromArray(values: ['5' => 'x']);

        $this->assertSame('x', $values->value(attributeId: 5));
        $this->assertSame([5 => 'x'], iterator_to_array($values));
    }

    public function testNoneIsEmpty(): void
    {
        $this->assertTrue(SubmittedAttributeValues::none()->isEmpty());
        $this->assertFalse(SubmittedAttributeValues::fromArray(values: [1 => ''])->isEmpty());
    }

    public function testWithoutBlanksKeepsZero(): void
    {
        $values = SubmittedAttributeValues::fromArray(values: [1 => '', 2 => '0', 3 => 'x'])->withoutBlanks();

        $this->assertSame([2 => '0', 3 => 'x'], iterator_to_array($values));
    }
}
