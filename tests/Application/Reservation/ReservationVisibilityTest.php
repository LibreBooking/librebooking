<?php

declare(strict_types=1);

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;

require_once(ROOT_DIR . 'lib/Application/Reservation/namespace.php');

class ReservationVisibilityTest extends TestBase
{
    private const VIEWER_ID = 123;
    private const OWNER_ID = 999;
    private const RESOURCE_ID = 5;
    private const ADDITIONAL_RESOURCE_ID = 7;
    private const UNRELATED_RESOURCE_ID = 1;

    private IReservationAuthorization&Stub $reservationAuthorization;

    private IResourceRepository&Stub $resourceRepository;

    private ReservationVisibility $visibility;

    private FakeUserSession $viewer;

    private ReservationView $reservation;

    public function setUp(): void
    {
        parent::setUp();

        $this->reservationAuthorization = $this->createStub(IReservationAuthorization::class);
        $this->resourceRepository = $this->createStub(IResourceRepository::class);

        $this->visibility = $this->CreateVisibility();

        $this->viewer = new FakeUserSession(isAdmin: false, timezone: 'UTC', userId: self::VIEWER_ID);

        $this->reservation = new ReservationView();
        $this->reservation->ReferenceNumber = 'abc';
        $this->reservation->OwnerId = self::OWNER_ID;
        $this->reservation->ResourceId = self::RESOURCE_ID;
        $this->reservation->AdditionalResourceIds = [self::ADDITIONAL_RESOURCE_ID];
    }

    public function testUserWithoutPermissionOnAnyResourceCannotView(): void
    {
        $resourceRepository = $this->PermittedResources(resourceIds: [self::UNRELATED_RESOURCE_ID]);

        $this->assertFalse($this->CanView(resourceRepository: $resourceRepository));
    }

    public function testUserWithPermissionOnThePrimaryResourceCanView(): void
    {
        $resourceRepository = $this->PermittedResources(resourceIds: [self::RESOURCE_ID]);

        $this->assertTrue($this->CanView(resourceRepository: $resourceRepository));
    }

    public function testUserWithPermissionOnAnAdditionalResourceCanView(): void
    {
        $resourceRepository = $this->PermittedResources(resourceIds: [self::ADDITIONAL_RESOURCE_ID]);

        $this->assertTrue($this->CanView(resourceRepository: $resourceRepository));
    }

    public function testOwnerCanViewWithoutResourcePermission(): void
    {
        $this->reservation->OwnerId = self::VIEWER_ID;
        $resourceRepository = $this->PermittedResources(resourceIds: []);

        $this->assertTrue($this->CanView(resourceRepository: $resourceRepository));
    }

    public function testParticipantCanViewWithoutResourcePermission(): void
    {
        $this->reservation->Participants = [$this->ReservationUser(levelId: ReservationUserLevel::PARTICIPANT)];
        $resourceRepository = $this->PermittedResources(resourceIds: []);

        $this->assertTrue($this->CanView(resourceRepository: $resourceRepository));
    }

    public function testInviteeCanViewWithoutResourcePermission(): void
    {
        $this->reservation->Invitees = [$this->ReservationUser(levelId: ReservationUserLevel::INVITEE)];
        $resourceRepository = $this->PermittedResources(resourceIds: []);

        $this->assertTrue($this->CanView(resourceRepository: $resourceRepository));
    }

    public function testApplicationAdminCanViewWithoutLookingUpPermissions(): void
    {
        $this->viewer->IsAdmin = true;
        $resourceRepository = $this->createMock(IResourceRepository::class);
        $resourceRepository->expects($this->never())->method('GetUserResourceIdList');

        $this->assertTrue($this->CanView(resourceRepository: $resourceRepository));
    }

    public function testAdminOfTheOwnerOrOfAResourceCanViewWithoutResourcePermission(): void
    {
        // group admins and resource admins can edit the reservation
        $reservationAuthorization = $this->createMock(IReservationAuthorization::class);
        $reservationAuthorization->method('CanViewDetails')
            ->with($this->identicalTo($this->reservation), $this->identicalTo($this->viewer))
            ->willReturn(true);
        $resourceRepository = $this->PermittedResources(resourceIds: []);

        $this->assertTrue($this->CanView(
            resourceRepository: $resourceRepository,
            reservationAuthorization: $reservationAuthorization
        ));
    }

    public function testVisitorWhoIsNotSignedInCannotView(): void
    {
        $resourceRepository = $this->createMock(IResourceRepository::class);
        $resourceRepository->expects($this->never())->method('GetUserResourceIdList');

        $visibility = $this->CreateVisibility(resourceRepository: $resourceRepository);
        $canView = $visibility->CanView(reservation: $this->reservation, user: new NullUserSession());

        $this->assertFalse($canView);
    }

    public function testVisitorWhoIsNotSignedInDoesNotMatchAReservationWithoutAnOwner(): void
    {
        // both ids are empty, which must not count as "is the owner"
        $this->reservation->OwnerId = null;

        $canView = $this->visibility->CanView(reservation: $this->reservation, user: new NullUserSession());

        $this->assertFalse($canView);
    }

    public function testReservationThatWasNotFoundCannotBeViewed(): void
    {
        $resourceRepository = $this->PermittedResources(resourceIds: [self::RESOURCE_ID]);

        $visibility = $this->CreateVisibility(resourceRepository: $resourceRepository);

        $this->assertFalse($visibility->CanView(reservation: new ReservationView(), user: $this->viewer));
    }

    private function CreateVisibility(
        ?IResourceRepository $resourceRepository = null,
        ?IReservationAuthorization $reservationAuthorization = null
    ): ReservationVisibility {
        return new ReservationVisibility(
            reservationAuthorization: $reservationAuthorization ?? $this->reservationAuthorization,
            resourceRepository: $resourceRepository ?? $this->resourceRepository,
        );
    }

    private function CanView(
        ?IResourceRepository $resourceRepository = null,
        ?IReservationAuthorization $reservationAuthorization = null
    ): bool {
        $visibility = $this->CreateVisibility(
            resourceRepository: $resourceRepository,
            reservationAuthorization: $reservationAuthorization
        );

        return $visibility->CanView(reservation: $this->reservation, user: $this->viewer);
    }

    /**
     * @param int[] $resourceIds
     */
    private function PermittedResources(array $resourceIds): IResourceRepository&MockObject
    {
        $resourceRepository = $this->createMock(IResourceRepository::class);
        // looked up for the user being checked, not for the ambient session
        $resourceRepository->method('GetUserResourceIdList')
            ->with($this->identicalTo($this->viewer))
            ->willReturn($resourceIds);

        return $resourceRepository;
    }

    private function ReservationUser(int $levelId): ReservationUserView
    {
        return new ReservationUserView(
            userId: self::VIEWER_ID,
            firstName: 'First',
            lastName: 'Last',
            email: 'viewer@example.com',
            levelId: $levelId
        );
    }
}
