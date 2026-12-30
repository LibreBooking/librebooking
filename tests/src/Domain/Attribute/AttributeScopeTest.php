<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Domain\Attribute;

use InvalidArgumentException;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeSubject;
use LibreBooking\Domain\Attribute\ScopeCase;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use PHPUnit\Framework\Attributes\DataProvider;
use TestBase;

class AttributeScopeTest extends TestBase
{
    public function testAnEmptyScopeAppliesEverywhere(): void
    {
        $scope = new AttributeScope();

        $this->assertSame([], $scope->cases);
        $this->assertTrue($scope->isEmpty());
        $this->assertTrue($scope->appliesTo(subject: AttributeSubject::forUser(userId: null)));
        $this->assertTrue($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: null, resourceIds: [], resourceTypeIds: [], scheduleIds: [])));
    }

    public function testAConditionHoldsWhenTheSubjectHasOneOfItsIds(): void
    {
        $scope = AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [3, 5])]);

        $this->assertTrue($scope->appliesTo(subject: AttributeSubject::forUser(userId: 5)));
        $this->assertFalse($scope->appliesTo(subject: AttributeSubject::forUser(userId: 4)));
    }

    public function testAReservationMatchesWhenAnyBookedResourceFits(): void
    {
        $scope = AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [7])]);

        $this->assertTrue($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: 1, resourceIds: [2, 7], resourceTypeIds: [], scheduleIds: [])));
        $this->assertFalse($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: 1, resourceIds: [2], resourceTypeIds: [], scheduleIds: [])));
    }

    public function testADimensionTheSubjectDoesNotHaveDoesNotHold(): void
    {
        $scope = AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Schedule, ids: [9])]);

        $this->assertFalse($scope->appliesTo(subject: AttributeSubject::forUser(userId: 9)));
    }

    public function testANewEntityDoesNotMatchAConditionOnItsOwnDimension(): void
    {
        $own = AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [7])]);
        $byType = AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::ResourceType, ids: [2])]);
        $newResource = AttributeSubject::forResource(resourceId: null, resourceTypeId: 2, scheduleId: null);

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

    public function testAScopeAppliesWhenAnyCaseApplies(): void
    {
        $scope = new AttributeScope(cases: [
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [3])]),
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [7])]),
        ]);

        $this->assertTrue($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: 3, resourceIds: [1], resourceTypeIds: [], scheduleIds: [])));
        $this->assertTrue($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: 4, resourceIds: [7], resourceTypeIds: [], scheduleIds: [])));
        $this->assertFalse($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: 4, resourceIds: [1], resourceTypeIds: [], scheduleIds: [])));
    }

    public function testSingleWithoutConditionsIsEmpty(): void
    {
        $this->assertTrue(AttributeScope::single(conditions: [])->isEmpty());
    }

    public function testTheSingleCaseIsOnlyThereWithExactlyOneCase(): void
    {
        $case = new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [3])]);
        $other = new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [4])]);

        $this->assertSame($case, (new AttributeScope(cases: [$case]))->singleCase());
        $this->assertNull((new AttributeScope())->singleCase());
        $this->assertNull((new AttributeScope(cases: [$case, $other]))->singleCase());
    }

    public function testEachCategoryKnowsItsOwnDimension(): void
    {
        $this->assertNull(AttributeCategory::Reservation->ownDimension());
        $this->assertSame(ScopeDimension::User, AttributeCategory::User->ownDimension());
        $this->assertSame(ScopeDimension::Resource, AttributeCategory::Resource->ownDimension());
        $this->assertSame(ScopeDimension::ResourceType, AttributeCategory::ResourceType->ownDimension());
    }

    public function testEachCategoryHasItsScopeDimensions(): void
    {
        $this->assertSame([ScopeDimension::User, ScopeDimension::Group], AttributeCategory::User->scopeDimensions());
        $this->assertSame([ScopeDimension::Resource, ScopeDimension::ResourceType, ScopeDimension::Schedule], AttributeCategory::Resource->scopeDimensions());
        $this->assertSame([ScopeDimension::ResourceType], AttributeCategory::ResourceType->scopeDimensions());
        $this->assertSame(
            [ScopeDimension::User, ScopeDimension::Group, ScopeDimension::Resource, ScopeDimension::ResourceType, ScopeDimension::Schedule],
            AttributeCategory::Reservation->scopeDimensions()
        );
    }

    public function testAGroupConditionMatchesTheUsersGroups(): void
    {
        $scope = AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [4, 6])]);

        $this->assertTrue($scope->appliesTo(subject: AttributeSubject::forUser(userId: 1, groupIds: [2, 6])));
        $this->assertFalse($scope->appliesTo(subject: AttributeSubject::forUser(userId: 1, groupIds: [2])));
        $this->assertFalse($scope->appliesTo(subject: AttributeSubject::forUser(userId: 1)));
        $this->assertFalse($scope->appliesTo(subject: AttributeSubject::forUser(userId: null)));
    }

    public function testAReservationAttributeLimitedToAGroupFollowsTheOwnersGroups(): void
    {
        $scope = AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [4])]);

        $this->assertTrue($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: 1, resourceIds: [2], resourceTypeIds: [], scheduleIds: [1], ownerGroupIds: [4])));
        $this->assertFalse($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: 1, resourceIds: [2], resourceTypeIds: [], scheduleIds: [1], ownerGroupIds: [5])));
        $this->assertFalse($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: 1, resourceIds: [2], resourceTypeIds: [], scheduleIds: [1])));
    }

    public function testAScopeHasAtMostAsManyCasesAsTheColumnNumbers(): void
    {
        $case = new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [1])]);

        $this->assertCount(AttributeScope::MAX_CASES, (new AttributeScope(cases: array_fill(start_index: 0, count: AttributeScope::MAX_CASES, value: $case)))->cases);

        $this->expectException(InvalidArgumentException::class);
        new AttributeScope(cases: array_fill(start_index: 0, count: AttributeScope::MAX_CASES + 1, value: $case));
    }

    public function testParsesSubmittedCases(): void
    {
        $scope = AttributeScope::parse(
            cases: [[['dimension' => 'resource', 'ids' => ['2', 1]], (object) ['dimension' => 'schedule', 'ids' => [3]]], [['dimension' => 'group', 'ids' => [4]]]],
            category: AttributeCategory::Reservation
        );

        $this->assertEquals(new AttributeScope(cases: [
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [1, 2]), new ScopeCondition(dimension: ScopeDimension::Schedule, ids: [3])]),
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [4])]),
        ]), $scope);
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function invalidSubmittedScopes(): array
    {
        return [
            'not a list' => ['user', 'A scope must be a list of cases'],
            'a case that is not a list' => [[['dimension' => 'user', 'ids' => [1]]], 'A scope case must be a list of conditions'],
            'an empty case' => [[[]], 'A scope case needs at least one condition'],
            'an unknown dimension' => [[[['dimension' => 'room', 'ids' => [1]]]], 'A scope condition needs a dimension'],
            'a dimension the category does not have' => [[[['dimension' => 'schedule', 'ids' => [1]]]], 'A User attribute cannot be limited by schedule'],
            'ids that are not whole numbers' => [[[['dimension' => 'user', 'ids' => ['1.5']]]], 'The ids of user must be a list of whole numbers'],
            'no ids' => [[[['dimension' => 'user', 'ids' => []]]], 'A scope condition needs at least one id'],
            'a dimension twice' => [[[['dimension' => 'user', 'ids' => [1]], ['dimension' => 'user', 'ids' => [2]]]], 'A scope case has at most one condition per dimension'],
        ];
    }

    #[DataProvider('invalidSubmittedScopes')]
    public function testRejectsAnInvalidSubmittedScope(mixed $cases, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        AttributeScope::parse(cases: $cases, category: AttributeCategory::User);
    }

    public function testAConditionOnAnUnknownDimensionCountsAsMet(): void
    {
        $scope = AttributeScope::single(conditions: [
            new ScopeCondition(dimension: ScopeDimension::Group, ids: [7]),
            new ScopeCondition(dimension: ScopeDimension::Resource, ids: [1]),
        ]);
        $subject = AttributeSubject::forReservation(ownerId: null, resourceIds: [1], resourceTypeIds: [], scheduleIds: []);

        $this->assertFalse($scope->appliesTo(subject: $subject));
        $this->assertTrue($scope->appliesTo(subject: $subject, unknown: [ScopeDimension::User, ScopeDimension::Group]));
        $this->assertFalse($scope->appliesTo(subject: AttributeSubject::forReservation(ownerId: null, resourceIds: [2], resourceTypeIds: [], scheduleIds: []), unknown: [ScopeDimension::Group]));
    }
}
