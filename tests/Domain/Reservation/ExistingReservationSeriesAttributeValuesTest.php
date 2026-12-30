<?php

declare(strict_types=1);

use LibreBooking\Domain\Attribute\AttributeValues;
use LibreBooking\Domain\Attribute\AttributeValue;

class ExistingReservationSeriesAttributeValuesTest extends TestBase
{
    public function testAnUnchangedValueRaisesNoEvent(): void
    {
        $series = $this->SeriesWith(values: [1 => 'same']);

        $series->ChangeAttributeValues(values: AttributeValues::fromArray(values: [1 => 'same']));

        $this->assertSame([], $this->AttributeEvents(series: $series));
    }

    public function testAChangedValueRaisesRemoveThenAdd(): void
    {
        $series = $this->SeriesWith(values: [1 => 'old']);

        $series->ChangeAttributeValues(values: AttributeValues::fromArray(values: [1 => 'new']));

        $this->assertEquals([
            new AttributeRemovedEvent(attribute: new AttributeValue(attributeId: 1, value: 'old'), series: $series),
            new AttributeAddedEvent(attribute: new AttributeValue(attributeId: 1, value: 'new'), series: $series),
        ], $this->AttributeEvents(series: $series));
        $this->assertSame('new', $series->GetAttributeValue(1));
    }

    public function testANewValueRaisesRemoveThenAdd(): void
    {
        // an old save may have stored a blank row, which is not loaded
        $series = $this->SeriesWith(values: []);

        $series->ChangeAttributeValues(values: AttributeValues::fromArray(values: [2 => 'added']));

        $this->assertEquals([
            new AttributeRemovedEvent(attribute: new AttributeValue(attributeId: 2, value: ''), series: $series),
            new AttributeAddedEvent(attribute: new AttributeValue(attributeId: 2, value: 'added'), series: $series),
        ], $this->AttributeEvents(series: $series));
    }

    public function testARemovedValueRaisesOnlyARemove(): void
    {
        $series = $this->SeriesWith(values: [3 => 'gone']);

        $series->ChangeAttributeValues(values: AttributeValues::fromArray(values: []));

        $this->assertEquals(
            [new AttributeRemovedEvent(attribute: new AttributeValue(attributeId: 3, value: 'gone'), series: $series)],
            $this->AttributeEvents(series: $series)
        );
        $this->assertNull($series->GetAttributeValue(3));
    }

    /**
     * @param array<int, string> $values
     */
    private function SeriesWith(array $values): ExistingReservationSeries
    {
        $series = (new ExistingReservationSeriesBuilder())->Build();
        $series->WithAttributeValues(values: AttributeValues::fromArray(values: $values));

        return $series;
    }

    /**
     * @return list<SeriesEvent>
     */
    private function AttributeEvents(ExistingReservationSeries $series): array
    {
        return array_values(array_filter(
            array: $series->GetEvents(),
            callback: static fn (SeriesEvent $event): bool => $event instanceof AttributeAddedEvent || $event instanceof AttributeRemovedEvent,
        ));
    }
}
