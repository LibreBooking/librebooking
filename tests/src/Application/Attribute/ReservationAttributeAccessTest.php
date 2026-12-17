<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Application\Attribute;

use AttributeService;
use FakeAttributeRepository;
use FakeAuthorizationService;
use FakeBookableResource;
use FakeCustomAttribute;
use FakeResourceService;
use FakeUser;
use FakeUserRepository;
use FakeUserSession;
use IResourceRepository;
use LBAttribute;
use LibreBooking\Application\Attribute\ReservationAttributeAccess;
use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use ReservationView;
use TestBase;
use TestReservationSeries;
use TestResourceDto;
use UserGroup;

class ReservationAttributeAccessTest extends TestBase
{
    private FakeUserRepository $userRepository;

    private FakeUser $owner;

    private FakeUser $booker;

    private TestReservationSeries $series;

    private FakeAuthorizationService $authorization;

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

        $this->authorization = new FakeAuthorizationService();
        $this->fakePluginManager->authorizationPlugin = $this->authorization;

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

    public function testWhoMayBookForTheOwnerIsOwner(): void
    {
        $this->assertFalse($this->Access()->access(series: $this->series)->isOwner);

        $this->authorization->_CanReserveFor = true;

        $this->assertTrue($this->Access()->access(series: $this->series)->isOwner);
    }

    public function testAnAdminForTheOwnerIsAnAdmin(): void
    {
        $this->authorization->_IsAdminFor = true;

        $this->assertTrue($this->Access()->access(series: $this->series)->isAdmin);
    }

    public function testAResourceAdminOfABookedResourceIsAnAdmin(): void
    {
        $this->authorization->_CanEditForResource = true;
        $this->series->WithResource(new FakeBookableResource(10));

        $this->assertTrue($this->Access()->access(series: $this->series)->isAdmin);
    }

    public function testABookingWithoutAdminPrivilegesIsNoAdmin(): void
    {
        $this->authorization->_IsAdminFor = true;
        $this->authorization->_CanEditForResource = true;
        $session = new FakeUserSession(isAdmin: true, timezone: 'America/New_York', userId: 2);
        $this->series->WithBookedBy($session->WithoutAdminPrivileges());

        $this->assertFalse($this->Access()->access(series: $this->series)->isAdmin);
    }

    public function testADisplayBookingIsMadeByTheOwnerWithoutAdminRights(): void
    {
        // the resource display books for the person booking and strips their admin rights
        $this->authorization->_IsAdminFor = true;
        $this->authorization->_CanEditForResource = true;
        $session = new FakeUserSession(isAdmin: true, timezone: 'America/New_York', userId: 1);
        $this->series->WithBookedBy($session->WithoutAdminPrivileges());
        $this->series->WithResource(new FakeBookableResource(10));

        $this->assertEquals(AccessContext::owner(), $this->Access()->access(series: $this->series));
    }

    public function testFormAndSaveAgreeForAResourceAdmin(): void
    {
        // the authorization plugin makes the booker a resource admin of
        // resource 10; the booker's stored roles do not
        $this->authorization->_CanEditForResource = true;
        $this->authorization->_CanReserveFor = true;
        $booker = new FakeUserSession(isAdmin: false, timezone: 'America/New_York', userId: 2);
        $resource = new FakeBookableResource(10);
        $this->series->WithBookedBy($booker);
        $this->series->WithResource($resource);

        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [new FakeCustomAttribute(id: 1, adminOnly: true)];
        $resourceService = new FakeResourceService();
        $resourceService->_AllResources = [new TestResourceDto(10)];
        $form = new AttributeService($attributeRepository);
        $form->SetResourceService($resourceService);

        $shown = $form->GetReservationAttributes(userSession: $booker, reservationView: new ReservationView(), requestedUserId: 1, requestedResourceIds: [10]);

        $this->assertCount(1, $shown, 'the form shows the admin only attribute');
        $this->assertTrue($this->Access()->access(series: $this->series)->isAdmin, 'saving treats the booker as admin');
    }

    public function testFormAndSaveAgreeOnTheSubjectForAResourceAdmin(): void
    {
        // a resource admin edits someone else's reservation: it may not book
        // for the owner or book resource 11, but saving clears an attribute
        // the form leaves out, so the form must show what the save applies to
        $this->authorization->_CanEditForResource = true;
        $booker = new FakeUserSession(isAdmin: false, timezone: 'America/New_York', userId: 2);
        $this->series->WithBookedBy($booker);
        $this->series->WithResource(new FakeBookableResource(10));
        $this->series->AddResource(new FakeBookableResource(11));

        $forOwnersGroup = new FakeCustomAttribute(id: 1);
        $forOwnersGroup->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [4])]));
        $forResource11 = new FakeCustomAttribute(id: 2);
        $forResource11->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [11])]));
        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [$forOwnersGroup, $forResource11];
        $resourceService = new FakeResourceService();
        $resourceService->_AllResources = [new TestResourceDto(10)];
        $resourceRepository = $this->createStub(IResourceRepository::class);
        $resourceRepository->method('LoadById')->willReturnCallback(static fn ($id): FakeBookableResource => new FakeBookableResource($id));
        $form = new AttributeService(attributeRepository: $attributeRepository, userRepository: $this->userRepository, resourceRepository: $resourceRepository);
        $form->SetResourceService($resourceService);

        $stored = new ReservationView();
        $stored->ReferenceNumber = 'ref';
        $shown = $form->GetReservationAttributes(userSession: $booker, reservationView: $stored, requestedUserId: 1, requestedResourceIds: [10, 11]);

        $subject = $this->Access()->subject(series: $this->series);
        $this->assertTrue($forOwnersGroup->Definition()->scope->appliesTo(subject: $subject), 'the save applies the group attribute');
        $this->assertTrue($forResource11->Definition()->scope->appliesTo(subject: $subject), 'the save applies the resource attribute');
        $this->assertSame([1, 2], array_map(callback: static fn (LBAttribute $attribute): int => $attribute->Id(), array: $shown));
    }

    private function Access(): ReservationAttributeAccess
    {
        return new ReservationAttributeAccess(userRepository: $this->userRepository);
    }
}
