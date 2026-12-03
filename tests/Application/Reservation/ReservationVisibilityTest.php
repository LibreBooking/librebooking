<?php

declare(strict_types=1);

use PHPUnit\Framework\MockObject\MockObject;

require_once(ROOT_DIR . 'lib/Application/Reservation/namespace.php');

class ReservationVisibilityTest extends TestBase
{
    private const VIEWER_ID = 123;
    private const OWNER_ID = 999;
    private const RESOURCE_ID = 5;
    private const ADDITIONAL_RESOURCE_ID = 7;
    private const UNRELATED_RESOURCE_ID = 1;

    private IReservationAuthorization&MockObject $reservationAuthorization;

    private IResourceRepository&MockObject $resourceRepository;

    private ReservationVisibility $visibility;

    private FakeUserSession $viewer;

    private ReservationView $reservation;

    public function setUp(): void
    {
        parent::setUp();

        $this->reservationAuthorization = $this->createMock(IReservationAuthorization::class);
        $this->resourceRepository = $this->createMock(IResourceRepository::class);

        $this->visibility = new ReservationVisibility(
            reservationAuthorization: $this->reservationAuthorization,
            resourceRepository: $this->resourceRepository,
        );

        $this->viewer = new FakeUserSession(isAdmin: false, timezone: 'UTC', userId: self::VIEWER_ID);

        $this->reservation = new ReservationView();
        $this->reservation->ReferenceNumber = 'abc';
        $this->reservation->OwnerId = self::OWNER_ID;
        $this->reservation->ResourceId = self::RESOURCE_ID;
        $this->reservation->AdditionalResourceIds = [self::ADDITIONAL_RESOURCE_ID];
    }

    public function testUserWithoutPermissionOnAnyResourceCannotView(): void
    {
        $this->PermittedResources(resourceIds: [self::UNRELATED_RESOURCE_ID]);

        $this->assertFalse($this->CanView());
    }

    public function testUserWithPermissionOnThePrimaryResourceCanView(): void
    {
        $this->PermittedResources(resourceIds: [self::RESOURCE_ID]);

        $this->assertTrue($this->CanView());
    }

    public function testUserWithPermissionOnAnAdditionalResourceCanView(): void
    {
        $this->PermittedResources(resourceIds: [self::ADDITIONAL_RESOURCE_ID]);

        $this->assertTrue($this->CanView());
    }

    public function testOwnerCanViewWithoutResourcePermission(): void
    {
        $this->reservation->OwnerId = self::VIEWER_ID;
        $this->PermittedResources(resourceIds: []);

        $this->assertTrue($this->CanView());
    }

    public function testParticipantCanViewWithoutResourcePermission(): void
    {
        $this->reservation->Participants = [$this->ReservationUser(levelId: ReservationUserLevel::PARTICIPANT)];
        $this->PermittedResources(resourceIds: []);

        $this->assertTrue($this->CanView());
    }

    public function testInviteeCanViewWithoutResourcePermission(): void
    {
        $this->reservation->Invitees = [$this->ReservationUser(levelId: ReservationUserLevel::INVITEE)];
        $this->PermittedResources(resourceIds: []);

        $this->assertTrue($this->CanView());
    }

    public function testApplicationAdminCanViewWithoutLookingUpPermissions(): void
    {
        $this->viewer->IsAdmin = true;
        $this->resourceRepository->expects($this->never())->method('GetUserResourceIdList');

        $this->assertTrue($this->CanView());
    }

    public function testAdminOfTheOwnerOrOfAResourceCanViewWithoutResourcePermission(): void
    {
        // group admins and resource admins can edit the reservation
        $this->reservationAuthorization->method('CanViewDetails')
            ->with($this->identicalTo($this->reservation), $this->identicalTo($this->viewer))
            ->willReturn(true);
        $this->PermittedResources(resourceIds: []);

        $this->assertTrue($this->CanView());
    }

    public function testVisitorWhoIsNotSignedInCannotView(): void
    {
        $this->resourceRepository->expects($this->never())->method('GetUserResourceIdList');

        $canView = $this->visibility->CanView(reservation: $this->reservation, user: new NullUserSession());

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
        $this->PermittedResources(resourceIds: [self::RESOURCE_ID]);

        $this->assertFalse($this->visibility->CanView(reservation: new ReservationView(), user: $this->viewer));
    }

    private function CanView(): bool
    {
        return $this->visibility->CanView(reservation: $this->reservation, user: $this->viewer);
    }

    /**
     * @param int[] $resourceIds
     */
    private function PermittedResources(array $resourceIds): void
    {
        // looked up for the user being checked, not for the ambient session
        $this->resourceRepository->method('GetUserResourceIdList')
            ->with($this->identicalTo($this->viewer))
            ->willReturn($resourceIds);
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
