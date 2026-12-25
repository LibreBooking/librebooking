<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Domain\Attribute;

use InvalidArgumentException;
use LibreBooking\Domain\Attribute\AttributeSubject;
use LibreBooking\Domain\Attribute\ScopeCase;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use TestBase;

class ScopeCaseTest extends TestBase
{
    public function testACaseAppliesWhenAllConditionsHold(): void
    {
        $case = new ScopeCase(conditions: [
            new ScopeCondition(dimension: ScopeDimension::ResourceType, ids: [1]),
            new ScopeCondition(dimension: ScopeDimension::Schedule, ids: [9]),
        ]);

        $this->assertTrue($case->appliesTo(subject: AttributeSubject::forResource(resourceId: 4, resourceTypeId: 1, scheduleId: 9)));
        $this->assertFalse($case->appliesTo(subject: AttributeSubject::forResource(resourceId: 4, resourceTypeId: 1, scheduleId: 8)));
        $this->assertFalse($case->appliesTo(subject: AttributeSubject::forResource(resourceId: 4, resourceTypeId: 2, scheduleId: 9)));
    }

    public function testACaseNeedsAtLeastOneCondition(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ScopeCase(conditions: []);
    }

    public function testACaseHasOneConditionPerDimension(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ScopeCase(conditions: [
            new ScopeCondition(dimension: ScopeDimension::User, ids: [1]),
            new ScopeCondition(dimension: ScopeDimension::User, ids: [2]),
        ]);
    }
}
