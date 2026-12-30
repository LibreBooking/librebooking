<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Domain\Attribute;

use InvalidArgumentException;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeSubject;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use PHPUnit\Framework\Attributes\DataProvider;
use TestBase;

class AttributeScopeTest extends TestBase
{
    public function testAnEmptyScopeAppliesEverywhere(): void
    {
        $scope = new AttributeScope();

        $this->assertTrue($scope->isEmpty());
        $this->assertTrue($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: null, resourceIds: [], resourceTypeIds: [], scheduleIds: [])));
        $this->assertTrue($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: null, resourceIds: [], resourceTypeIds: [], scheduleIds: [])));
    }

    public function testAConditionHoldsWhenTheSubjectHasOneOfItsIds(): void
    {
        $scope = new AttributeScope(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [3, 5])]);

        $this->assertTrue($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: 5, resourceIds: [], resourceTypeIds: [], scheduleIds: [])));
        $this->assertFalse($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: 4, resourceIds: [], resourceTypeIds: [], scheduleIds: [])));
    }

    public function testAReservationMatchesWhenAnyBookedResourceFits(): void
    {
        $scope = new AttributeScope(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [7])]);

        $this->assertTrue($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: 1, resourceIds: [2, 7], resourceTypeIds: [], scheduleIds: [])));
        $this->assertFalse($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: 1, resourceIds: [2], resourceTypeIds: [], scheduleIds: [])));
    }

    public function testAllConditionsMustHold(): void
    {
        $scope = new AttributeScope(conditions: [
            new ScopeCondition(dimension: ScopeDimension::ResourceType, ids: [1]),
            new ScopeCondition(dimension: ScopeDimension::Schedule, ids: [9]),
        ]);

        $this->assertTrue($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: null, resourceIds: [4], resourceTypeIds: [1], scheduleIds: [9])));
        $this->assertFalse($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: null, resourceIds: [4], resourceTypeIds: [1], scheduleIds: [8])));
    }

    public function testADimensionTheSubjectDoesNotHaveDoesNotHold(): void
    {
        $scope = new AttributeScope(conditions: [new ScopeCondition(dimension: ScopeDimension::Schedule, ids: [9])]);

        $this->assertFalse($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: 9, resourceIds: [], resourceTypeIds: [], scheduleIds: [])));
    }

    public function testANewEntityDoesNotMatchAConditionOnItsOwnDimension(): void
    {
        $own = new AttributeScope(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [7])]);
        $byType = new AttributeScope(conditions: [new ScopeCondition(dimension: ScopeDimension::ResourceType, ids: [2])]);
        $newResource = AttributeSubject::forReservation(ownerId: null, resourceIds: [], resourceTypeIds: [2], scheduleIds: []);

        $this->assertFalse($own->appliesTo(subject: $newResource));
        $this->assertTrue($byType->appliesTo(subject: $newResource));
    }

    public function testAConditionKeepsUniqueSortedIds(): void
    {
        $condition = new ScopeCondition(dimension: ScopeDimension::User, ids: [5, 3, 5]);

        $this->assertSame([3, 5], $condition->ids);
    }

    public function testAConditionNeedsIds(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ScopeCondition(dimension: ScopeDimension::User, ids: []);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function invalidIds(): array
    {
        return [
            'zero' => [0],
            'negative' => [-1],
            'above the column maximum' => [16777216],
        ];
    }

    #[DataProvider('invalidIds')]
    public function testAConditionRejectsAnIdTheColumnCannotStore(int $id): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ScopeCondition(dimension: ScopeDimension::User, ids: [3, $id]);
    }

    public function testAConditionAcceptsTheLargestStorableId(): void
    {
        $condition = new ScopeCondition(dimension: ScopeDimension::User, ids: [1, 16777215]);

        $this->assertSame([1, 16777215], $condition->ids);
    }

    public function testAScopeHasOneConditionPerDimension(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AttributeScope(conditions: [
            new ScopeCondition(dimension: ScopeDimension::User, ids: [1]),
            new ScopeCondition(dimension: ScopeDimension::User, ids: [2]),
        ]);
    }

    public function testFindsTheConditionOfADimension(): void
    {
        $user = new ScopeCondition(dimension: ScopeDimension::User, ids: [1]);
        $scope = new AttributeScope(conditions: [$user]);

        $this->assertSame($user, $scope->condition(dimension: ScopeDimension::User));
        $this->assertNull($scope->condition(dimension: ScopeDimension::Resource));
    }

    public function testEachCategoryKnowsItsOwnDimension(): void
    {
        $this->assertNull(AttributeCategory::Reservation->ownDimension());
        $this->assertSame(ScopeDimension::User, AttributeCategory::User->ownDimension());
        $this->assertSame(ScopeDimension::Resource, AttributeCategory::Resource->ownDimension());
        $this->assertSame(ScopeDimension::ResourceType, AttributeCategory::ResourceType->ownDimension());
    }
}
