<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Application\Attribute;

use FakeBookableResource;
use FakeUser;
use FakeUserRepository;
use FakeUserSession;
use LibreBooking\Application\Attribute\ReservationAttributeAccess;
use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use TestBase;
use TestReservationSeries;
use UserGroup;

class ReservationAttributeAccessTest extends TestBase
{
    private FakeUserRepository $userRepository;

    private FakeUser $owner;

    private FakeUser $booker;

    private TestReservationSeries $series;

    public function setUp(): void
    {
        parent::setup();

        $this->owner = new FakeUser(1);
        $this->booker = new FakeUser(2);
        $this->booker->_IsResourceAdmin = false;
        $this->booker->_SetIsAdminForUser(false);
        $this->userRepository = new FakeUserRepository();
        $this->userRepository->_UserById = [1 => $this->owner, 2 => $this->booker];
        $this->userRepository->_GroupsByUserId = [1 => [new UserGroup(groupId: 4, groupName: 'owners'), new UserGroup(groupId: 6, groupName: 'others')], 2 => [new UserGroup(groupId: 5, groupName: 'bookers')]];

        $this->series = new TestReservationSeries();
        $this->series->WithOwnerId(1);
        $this->series->WithBookedBy(new FakeUserSession(isAdmin: false, timezone: 'America/New_York', userId: 2));
    }

    public function testTheSubjectIsTheOwnerAndTheBookedResources(): void
    {
        $typed = new FakeBookableResource(10);
        $typed->SetResourceTypeId(3);
        $typed->SetScheduleId(7);
        $untyped = new FakeBookableResource(11);
        $untyped->SetScheduleId(8);
        $this->series->WithResource($typed);
        $this->series->AddResource($untyped);

        $subject = $this->Access()->subject(series: $this->series);

        $this->assertSame([1], $subject->ids(ScopeDimension::User));
        $this->assertSame([10, 11], $subject->ids(ScopeDimension::Resource));
        $this->assertSame([3], $subject->ids(ScopeDimension::ResourceType), 'a resource without type adds no type');
        $this->assertSame([7, 8], $subject->ids(ScopeDimension::Schedule));
        $this->assertSame([4, 6], $subject->ids(ScopeDimension::Group), 'the owner\'s groups, not the booker\'s');
    }

    public function testAReservationAttributeLimitedToAGroupFollowsTheOwnersGroups(): void
    {
        $scope = AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [4])]);
        $this->series->WithResource(new FakeBookableResource(10));

        $this->assertTrue($scope->appliesTo(subject: $this->Access()->subject(series: $this->series)));

        $this->series->WithOwnerId(2);
        $this->assertFalse($scope->appliesTo(subject: $this->Access()->subject(series: $this->series)));
    }

    public function testTheBookerActsAsOwnerAndIsNoAdminByDefault(): void
    {
        $this->assertEquals(AccessContext::owner(), $this->Access()->access(series: $this->series));
    }

    public function testAnAdminForTheOwnerIsAnAdmin(): void
    {
        $this->booker->_SetIsAdminForUser(true);

        $this->assertTrue($this->Access()->access(series: $this->series)->isAdmin);
    }

    public function testAResourceAdminOfABookedResourceIsAnAdmin(): void
    {
        $this->booker->_ResourceAdminResourceIds = [10];
        $this->series->WithResource(new FakeBookableResource(10));

        $this->assertTrue($this->Access()->access(series: $this->series)->isAdmin);
    }

    public function testABookingWithoutAdminPrivilegesIsNoAdmin(): void
    {
        $this->booker->_SetIsAdminForUser(true);
        $session = new FakeUserSession(isAdmin: false, timezone: 'America/New_York', userId: 2);
        $this->series->WithBookedBy($session->WithoutAdminPrivileges());

        $this->assertFalse($this->Access()->access(series: $this->series)->isAdmin);
    }

    private function Access(): ReservationAttributeAccess
    {
        return new ReservationAttributeAccess(userRepository: $this->userRepository);
    }
}
