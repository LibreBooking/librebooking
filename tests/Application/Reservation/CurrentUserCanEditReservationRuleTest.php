<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/Reservation/Validation/namespace.php');

class CurrentUserCanEditReservationRuleTest extends TestBase
{
    private const OWNER_ID = 200;
    private const OTHER_USER_ID = 300;
    private const RESOURCE_A = 10;
    private const RESOURCE_B = 20;
    private const RESOURCE_C = 30;

    /**
     * @var int[] users the current user may reserve for, besides themselves
     */
    private array $reserveForIds = [];

    /**
     * @var int[] resources the current user administers
     */
    private array $managedResourceIds = [];

    private CurrentUserCanEditReservationRule $rule;

    public function setUp(): void
    {
        parent::setup();

        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = false;
        $this->fakeUser->IsResourceAdmin = false;
        $this->fakeUser->IsScheduleAdmin = false;

        $authorizationService = $this->createMock('IAuthorizationService');
        $authorizationService->method('CanReserveFor')
                             ->willReturnCallback(fn (UserSession $session, $userId) => $userId == $session->UserId || in_array($userId, $this->reserveForIds));
        $authorizationService->method('CanEditForResource')
                             ->willReturnCallback(fn (UserSession $session, IResource $resource) => in_array($resource->GetId(), $this->managedResourceIds));

        $this->rule = new CurrentUserCanEditReservationRule($this->fakeUser, $authorizationService);
    }

    public function testOwnerCanEditWithoutChangingOwner()
    {
        $series = $this->LoadSeries($this->fakeUser->UserId, [self::RESOURCE_A]);
        $this->UpdateSeries($series, $this->fakeUser->UserId, self::RESOURCE_A);

        $this->assertTrue($this->rule->Validate($series, null)->IsValid());
    }

    public function testOwnerCanMoveToAnotherResource()
    {
        $series = $this->LoadSeries($this->fakeUser->UserId, [self::RESOURCE_A]);
        $this->UpdateSeries($series, $this->fakeUser->UserId, self::RESOURCE_B);

        $this->assertTrue($this->rule->Validate($series, null)->IsValid());
    }

    public function testOrdinaryUserCannotTakeOverAnotherUsersReservation()
    {
        $series = $this->LoadSeries(self::OWNER_ID, [self::RESOURCE_A]);
        $this->UpdateSeries($series, $this->fakeUser->UserId, self::RESOURCE_A);

        $result = $this->rule->Validate($series, null);

        $this->assertFalse($result->IsValid());
        $this->assertEquals(Resources::GetInstance()->GetString('NoReservationAccess'), $result->ErrorMessage());
    }

    public function testOrdinaryUserCannotEditAnotherUsersReservation()
    {
        $series = $this->LoadSeries(self::OWNER_ID, [self::RESOURCE_A]);
        $this->UpdateSeries($series, self::OWNER_ID, self::RESOURCE_A);

        $this->assertFalse($this->rule->Validate($series, null)->IsValid());
    }

    public function testGroupAdminOfOwnerCanEdit()
    {
        $this->reserveForIds = [self::OWNER_ID];
        $series = $this->LoadSeries(self::OWNER_ID, [self::RESOURCE_A]);
        $this->UpdateSeries($series, self::OWNER_ID, self::RESOURCE_A);

        $this->assertTrue($this->rule->Validate($series, null)->IsValid());
    }

    public function testGroupAdminCanChangeOwnerToUserTheyAdminister()
    {
        $this->reserveForIds = [self::OWNER_ID, self::OTHER_USER_ID];
        $series = $this->LoadSeries(self::OWNER_ID, [self::RESOURCE_A]);
        $this->UpdateSeries($series, self::OTHER_USER_ID, self::RESOURCE_A);

        $this->assertTrue($this->rule->Validate($series, null)->IsValid());
    }

    public function testGroupAdminCannotChangeOwnerToUserTheyDoNotAdminister()
    {
        $this->reserveForIds = [self::OWNER_ID];
        $series = $this->LoadSeries(self::OWNER_ID, [self::RESOURCE_A]);
        $this->UpdateSeries($series, self::OTHER_USER_ID, self::RESOURCE_A);

        $this->assertFalse($this->rule->Validate($series, null)->IsValid());
    }

    public function testGroupAdminOfOwnerCanChangeOwnerToThemselves()
    {
        $this->reserveForIds = [self::OWNER_ID];
        $series = $this->LoadSeries(self::OWNER_ID, [self::RESOURCE_A]);
        $this->UpdateSeries($series, $this->fakeUser->UserId, self::RESOURCE_A);

        $this->assertTrue($this->rule->Validate($series, null)->IsValid());
    }

    public function testOwnerCannotGiveReservationToUserTheyDoNotAdminister()
    {
        $series = $this->LoadSeries($this->fakeUser->UserId, [self::RESOURCE_A]);
        $this->UpdateSeries($series, self::OTHER_USER_ID, self::RESOURCE_A);

        $this->assertFalse($this->rule->Validate($series, null)->IsValid());
    }

    public function testGroupAdminOfAnotherUserCannotTakeOverReservation()
    {
        $this->reserveForIds = [self::OTHER_USER_ID];
        $series = $this->LoadSeries(self::OWNER_ID, [self::RESOURCE_A]);
        $this->UpdateSeries($series, self::OTHER_USER_ID, self::RESOURCE_A);

        $this->assertFalse($this->rule->Validate($series, null)->IsValid());
    }

    public function testResourceAdminCanEditReservationOnTheirResource()
    {
        $this->managedResourceIds = [self::RESOURCE_A];
        $series = $this->LoadSeries(self::OWNER_ID, [self::RESOURCE_A]);
        $this->UpdateSeries($series, self::OWNER_ID, self::RESOURCE_A);

        $this->assertTrue($this->rule->Validate($series, null)->IsValid());
    }

    public function testResourceAdminCannotChangeOwnerToAnotherUser()
    {
        $this->managedResourceIds = [self::RESOURCE_A];
        $series = $this->LoadSeries(self::OWNER_ID, [self::RESOURCE_A]);
        $this->UpdateSeries($series, self::OTHER_USER_ID, self::RESOURCE_A);

        $this->assertFalse($this->rule->Validate($series, null)->IsValid());
    }

    public function testResourceAdminCannotChangeOwnerToThemselves()
    {
        $this->managedResourceIds = [self::RESOURCE_A];
        $series = $this->LoadSeries(self::OWNER_ID, [self::RESOURCE_A]);
        $this->UpdateSeries($series, $this->fakeUser->UserId, self::RESOURCE_A);

        $this->assertFalse($this->rule->Validate($series, null)->IsValid());
    }

    public function testResourceAdminCannotChangeOwnerToUserTheyGroupAdminister()
    {
        $this->managedResourceIds = [self::RESOURCE_A];
        $this->reserveForIds = [self::OTHER_USER_ID];
        $series = $this->LoadSeries(self::OWNER_ID, [self::RESOURCE_A]);
        $this->UpdateSeries($series, self::OTHER_USER_ID, self::RESOURCE_A);

        $this->assertFalse($this->rule->Validate($series, null)->IsValid());
    }

    public function testResourceAdminCannotMoveReservationToResourceTheyDoNotAdminister()
    {
        $this->managedResourceIds = [self::RESOURCE_A];
        $series = $this->LoadSeries(self::OWNER_ID, [self::RESOURCE_A]);
        $this->UpdateSeries($series, self::OWNER_ID, self::RESOURCE_B);

        $this->assertFalse($this->rule->Validate($series, null)->IsValid());
    }

    public function testResourceAdminCannotPullReservationOntoTheirResource()
    {
        $this->managedResourceIds = [self::RESOURCE_B];
        $series = $this->LoadSeries(self::OWNER_ID, [self::RESOURCE_A]);
        $this->UpdateSeries($series, self::OWNER_ID, self::RESOURCE_B);

        $this->assertFalse($this->rule->Validate($series, null)->IsValid());
    }

    public function testResourceAdminOfBothResourcesCanMoveReservation()
    {
        $this->managedResourceIds = [self::RESOURCE_A, self::RESOURCE_B];
        $series = $this->LoadSeries(self::OWNER_ID, [self::RESOURCE_A]);
        $this->UpdateSeries($series, self::OWNER_ID, self::RESOURCE_B);

        $this->assertTrue($this->rule->Validate($series, null)->IsValid());
    }

    public function testResourceAdminOfOneResourceCannotEditMultiResourceReservation()
    {
        $this->managedResourceIds = [self::RESOURCE_A];
        $series = $this->LoadSeries(self::OWNER_ID, [self::RESOURCE_A, self::RESOURCE_C]);
        $this->UpdateSeries($series, self::OWNER_ID, self::RESOURCE_A);
        $series->ChangeResources([]);

        $this->assertFalse($this->rule->Validate($series, null)->IsValid());
    }

    public function testResourceAdminCannotAddResourceTheyDoNotAdminister()
    {
        $this->managedResourceIds = [self::RESOURCE_A];
        $series = $this->LoadSeries(self::OWNER_ID, [self::RESOURCE_A]);
        $this->UpdateSeries($series, self::OWNER_ID, self::RESOURCE_A);
        $series->ChangeResources([new FakeBookableResource(self::RESOURCE_C)]);

        $this->assertFalse($this->rule->Validate($series, null)->IsValid());
    }

    public function testApplicationAdminCanEditAndChangeOwner()
    {
        $adminUser = new FakeUserSession(true, null, 999);
        $adminUser->IsResourceAdmin = false;

        $userRepository = $this->createMock('IUserRepository');
        $userRepository->expects($this->never())
                       ->method('LoadById');

        $rule = new CurrentUserCanEditReservationRule($adminUser, new AuthorizationService($userRepository));

        $series = $this->LoadSeries(self::OWNER_ID, [self::RESOURCE_A]);
        $this->UpdateSeries($series, self::OTHER_USER_ID, self::RESOURCE_B);

        $this->assertTrue($rule->Validate($series, null)->IsValid());
    }

    public function testFailsWhenOriginalOwnerIsUnknown()
    {
        $this->managedResourceIds = [self::RESOURCE_A];
        $series = new ExistingReservationSeries();
        $series->WithPrimaryResource(new FakeBookableResource(self::RESOURCE_A));
        $this->UpdateSeries($series, $this->fakeUser->UserId, self::RESOURCE_A);

        $this->assertNull($series->OriginalUserId());
        $this->assertFalse($this->rule->Validate($series, null)->IsValid());
    }

    /**
     * Builds the series the way ReservationRepository::LoadById() does
     * @param int[] $resourceIds primary resource first
     */
    private function LoadSeries(int $ownerId, array $resourceIds): ExistingReservationSeries
    {
        $series = new ExistingReservationSeries();
        $series->WithOwner($ownerId);
        $series->WithPrimaryResource(new FakeBookableResource(array_shift($resourceIds)));
        foreach ($resourceIds as $resourceId) {
            $series->WithResource(new FakeBookableResource($resourceId));
        }

        return $series;
    }

    /**
     * Applies the posted owner and primary resource, as ReservationUpdatePresenter::BuildReservation() does
     */
    private function UpdateSeries(ExistingReservationSeries $series, int $userId, int $resourceId): void
    {
        $series->Update($userId, new FakeBookableResource($resourceId), 'title', 'description', $this->fakeUser);
    }
}
