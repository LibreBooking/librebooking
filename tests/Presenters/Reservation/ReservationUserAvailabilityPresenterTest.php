<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once(ROOT_DIR . 'Presenters/Reservation/ReservationUserAvailabilityPresenter.php');

class ReservationUserAvailabilityPresenterTest extends TestBase
{
    /**
     * @var ReservationUserAvailabilityPresenter
     */
    private $presenter;

    /**
     * @var FakeReservationUserAvailabilityPage
     */
    private $page;

    /**
     * @var FakeReservationViewRepository
     */
    private $reservationRepository;

    /**
     * @var FakeScheduleRepository
     */
    private $scheduleRepository;

    /**
     * @var FakeUserRepository
     */
    private $userRepository;

    /**
     * @var FakeResourceRepository
     */
    private $resourceRepository;

    private FakePermissionService $permissionService;

    /** @var UserDto[] */
    private array $expectedInvitees;
    /** @var UserDto[] */
    private array $expectedParticipants;
    /** @var BookableResource[] */
    private array $expectedResources;
    private UserDto $expectedUser;
    private FakeScheduleLayout $scheduleLayout;
    private DateRange $listingDates;
    private TestReservationItemView $resourceReservation;
    private TestBlackoutItemView $resourceBlackout;
    private TestReservationItemView $userReservation;
    private TestReservationItemView $participantReservation;
    private TestReservationItemView $inviteeReservation;

    public function setUp(): void
    {
        parent::setup();

        $this->page = new FakeReservationUserAvailabilityPage();
        $this->reservationRepository = new FakeReservationViewRepository();
        $this->scheduleRepository = new FakeScheduleRepository();
        $this->userRepository = new FakeUserRepository();
        $this->resourceRepository = new FakeResourceRepository();
        $this->permissionService = new FakePermissionService(returnValues: [true]);

        $this->presenter = new ReservationUserAvailabilityPresenter(
            $this->page,
            $this->reservationRepository,
            $this->scheduleRepository,
            $this->userRepository,
            $this->resourceRepository,
            $this->permissionService
        );
    }

    public function testBindsResourceAndUserLayout()
    {
        $this->ArrangeAvailability();

        $this->presenter->PageLoad($this->fakeUser);

        $start = Date::Parse($this->page->_StartDate . ' ' . $this->page->_StartTime, $this->fakeUser->Timezone);
        $end = Date::Parse($this->page->_EndDate . ' ' . $this->page->_EndTime, $this->fakeUser->Timezone);
        $this->assertEquals(new DateRange($start->GetDate(), $end->GetDate()->AddDays(1)), $this->reservationRepository->_LastRange);
        $this->assertEquals($this->expectedInvitees, $this->page->_Invitees);
        $this->assertEquals($this->expectedParticipants, $this->page->_Participants);
        $this->assertEquals($this->expectedResources, $this->page->_Resources);
        $this->assertEquals($this->expectedUser, $this->page->_User);
        $this->assertEquals($this->ExpectedLayout(includeParticipant: true, includeInvitee: true), $this->page->_Layout);
    }

    public function testIgnoresResourcesTheUserCannotAccess(): void
    {
        $this->ArrangeAvailability();
        $this->permissionService->ReturnValues = [false];
        // Without the resource query, the user's reservations come first.
        $this->reservationRepository->_ReservationsIteration = [
            [$this->userReservation],
            [$this->participantReservation],
            [$this->inviteeReservation],
        ];

        $this->presenter->PageLoad($this->fakeUser);

        $this->assertSame(1, $this->permissionService->Resources[0]->GetResourceId());
        $this->assertSame($this->fakeUser, $this->permissionService->User);
        $this->assertSame([], $this->page->_Resources);
        $this->assertEquals(
            $this->ExpectedLayout(includeParticipant: true, includeInvitee: true, includeResource: false),
            $this->page->_Layout
        );
    }

    /**
     * @return array<string, array{int}>
     */
    public static function unavailableStatuses(): array
    {
        return [
            'hidden' => [ResourceStatus::HIDDEN],
            'unavailable' => [ResourceStatus::UNAVAILABLE],
        ];
    }

    #[DataProvider('unavailableStatuses')]
    public function testIgnoresResourcesThatAreNotAvailableForNonResourceAdmins(int $statusId): void
    {
        $this->ArrangeAvailability();
        $this->expectedResources[0]->ChangeStatus($statusId);
        $this->ArrangeCurrentUser(administeredResourceIds: []);
        // Without the resource query, the user's reservations come first.
        $this->reservationRepository->_ReservationsIteration = [
            [$this->userReservation],
            [$this->participantReservation],
            [$this->inviteeReservation],
        ];

        $this->presenter->PageLoad($this->fakeUser);

        $this->assertSame([], $this->page->_Resources);
        $this->assertEquals(
            $this->ExpectedLayout(includeParticipant: true, includeInvitee: true, includeResource: false),
            $this->page->_Layout
        );
    }

    #[DataProvider('unavailableStatuses')]
    public function testResourceAdminSeesTheResourcesTheyAdministerWhateverTheirStatus(int $statusId): void
    {
        $this->ArrangeAvailability();
        $this->expectedResources[0]->ChangeStatus($statusId);
        $this->ArrangeCurrentUser(administeredResourceIds: [1]);

        $this->presenter->PageLoad($this->fakeUser);

        $this->assertEquals($this->expectedResources, $this->page->_Resources);
        $this->assertEquals($this->ExpectedLayout(includeParticipant: true, includeInvitee: true), $this->page->_Layout);
    }

    public function testHidesOtherUsersWhenUserDetailsAreHidden(): void
    {
        $this->fakeConfig->SetKey(ConfigKeys::PRIVACY_HIDE_USER_DETAILS, true);
        $this->ArrangeAvailability();

        $this->presenter->PageLoad($this->fakeUser);

        $this->assertSame([], $this->page->_Participants);
        $this->assertSame([], $this->page->_Invitees);
        $this->assertEquals($this->expectedResources, $this->page->_Resources);
        $this->assertEquals($this->expectedUser, $this->page->_User);
        $this->assertEquals($this->ExpectedLayout(includeParticipant: false, includeInvitee: false), $this->page->_Layout);
    }

    public function testAdminSeesOtherUsersWhenUserDetailsAreHidden(): void
    {
        $this->fakeConfig->SetKey(ConfigKeys::PRIVACY_HIDE_USER_DETAILS, true);
        $this->fakeUser->IsAdmin = true;
        $this->ArrangeAvailability();

        $this->presenter->PageLoad($this->fakeUser);

        $this->assertEquals($this->expectedParticipants, $this->page->_Participants);
        $this->assertEquals($this->expectedInvitees, $this->page->_Invitees);
        $this->assertEquals($this->ExpectedLayout(includeParticipant: true, includeInvitee: true), $this->page->_Layout);
    }

    public function testGroupAdminSeesOnlyTheUsersTheyAdministerWhenUserDetailsAreHidden(): void
    {
        $this->fakeConfig->SetKey(ConfigKeys::PRIVACY_HIDE_USER_DETAILS, true);
        $this->fakeUser->IsGroupAdmin = true;
        $this->ArrangeAvailability();
        $this->ArrangeGroupAdminOfParticipantOnly();

        $this->presenter->PageLoad($this->fakeUser);

        $this->assertEquals($this->expectedParticipants, $this->page->_Participants);
        $this->assertSame([], $this->page->_Invitees);
        $this->assertEquals($this->ExpectedLayout(includeParticipant: true, includeInvitee: false), $this->page->_Layout);
    }

    public function testGroupAdminSeesEveryoneWhenUserDetailsAreShown(): void
    {
        $this->fakeUser->IsGroupAdmin = true;
        $this->ArrangeAvailability();
        $this->ArrangeGroupAdminOfParticipantOnly();

        $this->presenter->PageLoad($this->fakeUser);

        $this->assertEquals($this->expectedParticipants, $this->page->_Participants);
        $this->assertEquals($this->expectedInvitees, $this->page->_Invitees);
        $this->assertEquals($this->ExpectedLayout(includeParticipant: true, includeInvitee: true), $this->page->_Layout);
    }

    /**
     * The current user, as loaded to check their resource admin rights.
     *
     * @param int[] $administeredResourceIds
     */
    private function ArrangeCurrentUser(array $administeredResourceIds): void
    {
        $currentUser = new FakeUser(userId: 3);
        $currentUser->_IsResourceAdmin = false;
        $currentUser->_ResourceAdminResourceIds = $administeredResourceIds;
        $this->userRepository->_User = $currentUser;
    }

    /**
     * Current user 3 administers the group of participant 2, but not the
     * group of invitee 1.
     */
    private function ArrangeGroupAdminOfParticipantOnly(): void
    {
        $adminGroupId = 99;
        $administeredGroupId = 2;
        $otherGroupId = 1;

        $groupAdmin = new User();
        $groupAdmin->WithGroups(groups: [new UserGroup(groupId: $adminGroupId, groupName: 'admins', roleLevel: RoleLevel::GROUP_ADMIN)]);

        $participant = new User();
        $participant->WithGroups(groups: [new UserGroup(groupId: $administeredGroupId, groupName: 'administered', adminGroupId: $adminGroupId)]);

        $invitee = new User();
        $invitee->WithGroups(groups: [new UserGroup(groupId: $otherGroupId, groupName: 'other')]);

        $this->userRepository->_UserById[3] = $groupAdmin;
        $this->userRepository->_UserById[2] = $participant;
        $this->userRepository->_UserById[1] = $invitee;
    }

    /**
     * Current user 3 checks availability of resource 1 with participant 2
     * and invitee 1; each of them has one reservation.
     */
    private function ArrangeAvailability(): void
    {
        $tz = $this->fakeUser->Timezone;

        $this->expectedInvitees = [new UserDto(1, 'user1', 'invitee', '1@1.com')];
        $this->expectedParticipants = [new UserDto(2, 'user2', 'participant', '2@2.com')];
        $this->expectedResources = [new FakeBookableResource(1, 'resource1')];
        $this->expectedUser = new UserDto('3', 'user3', 'user', '3@3.com');

        $this->page->_ResourceIds = [1];
        $this->page->_InviteeIds = [1];
        $this->page->_ParticipantIds = [2];
        $this->page->_ScheduleId = 1;

        $startDate = Date::Now()->ToTimezone($tz);
        $endDate = Date::Now()->ToTimezone($tz)->AddDays(1);

        $this->page->_StartDate = $startDate->Format('Y-m-d');
        $this->page->_StartTime = '07:29';
        $this->page->_EndDate = $endDate->Format('Y-m-d');
        $this->page->_EndTime = '14:15';
        $this->fakeUser->UserId = 3;

        $this->resourceRepository->_Resource = $this->expectedResources[0];
        $this->userRepository->_UserDtos[3] = $this->expectedUser;
        $this->userRepository->_UserDtos[2] = $this->expectedParticipants[0];
        $this->userRepository->_UserDtos[1] = $this->expectedInvitees[0];

        $this->resourceReservation = new TestReservationItemView(1, Date::Now(), Date::Now(), 1);
        $this->resourceReservation->UserId = 100;
        $this->resourceReservation->ResourceName = 'resource1';
        $this->resourceBlackout = new TestBlackoutItemView(1, Date::Now(), Date::Now(), 1);
        $this->resourceBlackout->ResourceName = 'resource1';
        $this->participantReservation = new TestReservationItemView(2, Date::Now(), Date::Now(), 100);
        $this->participantReservation->UserId = 2;
        $this->participantReservation->FirstName = 'user2';
        $this->participantReservation->LastName = 'participant';
        $this->participantReservation->ResourceName = 'whatever2';
        $this->inviteeReservation = new TestReservationItemView(3, Date::Now(), Date::Now(), 200);
        $this->inviteeReservation->UserId = 1;
        $this->inviteeReservation->FirstName = 'user1';
        $this->inviteeReservation->LastName = 'invitee';
        $this->inviteeReservation->ResourceName = 'whatever1';
        $this->userReservation = new TestReservationItemView(3, Date::Now(), Date::Now(), 200);
        $this->userReservation->UserId = 3;
        $this->userReservation->FirstName = 'user3';
        $this->userReservation->LastName = 'user';
        $this->userReservation->ResourceName = 'whatever3';

        $this->reservationRepository->_ReservationsIteration[0] = [$this->resourceReservation];
        $this->reservationRepository->_ReservationsIteration[1] = [$this->userReservation];
        $this->reservationRepository->_ReservationsIteration[2] = [$this->participantReservation];
        $this->reservationRepository->_ReservationsIteration[3] = [$this->inviteeReservation];
        $this->reservationRepository->_Blackouts = [$this->resourceBlackout];

        $this->listingDates = new DateRange($startDate->SetTimeString($this->page->_StartTime), $endDate->SetTimeString($this->page->_EndTime));

        $this->scheduleLayout = new FakeScheduleLayout();
        $this->scheduleLayout->_Layout = [new SchedulePeriod(Date::Now(), Date::Now())];
        $this->scheduleRepository->_Layout = $this->scheduleLayout;
    }

    /**
     * The presenter moves each user's reservations to a row with the
     * negated user id and the user's name.
     */
    private function ExpectedLayout(bool $includeParticipant, bool $includeInvitee, bool $includeResource = true): DailyLayout
    {
        $listing = new ReservationListing($this->fakeUser->Timezone, $this->listingDates);
        if ($includeResource) {
            $listing->Add($this->resourceReservation);
            $listing->AddBlackout($this->resourceBlackout);
        }
        $listing->Add($this->UserRow(reservation: $this->userReservation, userId: 3, name: 'user3 user'));

        if ($includeParticipant) {
            $listing->Add($this->UserRow(reservation: $this->participantReservation, userId: 2, name: 'user2 participant'));
        }
        if ($includeInvitee) {
            $listing->Add($this->UserRow(reservation: $this->inviteeReservation, userId: 1, name: 'user1 invitee'));
        }

        return new DailyLayout($listing, $this->scheduleLayout);
    }

    private function UserRow(TestReservationItemView $reservation, int $userId, string $name): TestReservationItemView
    {
        $row = clone $reservation;
        $row->ResourceId = -$userId;
        $row->ResourceName = $name;

        return $row;
    }
}

class FakeReservationUserAvailabilityPage extends ReservationUserAvailabilityPage
{
    /**
     * @var int
     */
    public $_ScheduleId;

    /**
     * @var int[]
     */
    public $_ResourceIds;

    /**
     * @var int[]
     */
    public $_InviteeIds;

    /**
     * @var int[]
     */
    public $_ParticipantIds;

    /**
     * @var UserDto[]
     */
    public $_Invitees;

    /**
     * @var UserDto[]
     */
    public $_Participants;

    /**
     * @var BookableResource[]
     */
    public $_Resources;

    /**
     * @var DailyLayout
     */
    public $_Layout;

    /**
     * @var UserDto
     */
    public $_User;

    /**
     * @var string
     */
    public $_StartDate;
    /**
     * @var string
     */
    public $_StartTime;
    /**
     * @var string
     */
    public $_EndDate;
    /**
     * @var string
     */
    public $_EndTime;

    public function GetScheduleId()
    {
        return $this->_ScheduleId;
    }

    public function GetResourceIds()
    {
        return $this->_ResourceIds;
    }

    public function GetInviteeIds()
    {
        return $this->_InviteeIds;
    }

    public function GetParticipantIds()
    {
        return $this->_ParticipantIds;
    }

    public function Bind($dailyLayout, $resources, $user, $participants, $invitees, $dateRange)
    {
        $this->_Layout = $dailyLayout;
        $this->_Resources = $resources;
        $this->_User = $user;
        $this->_Participants = $participants;
        $this->_Invitees = $invitees;
    }

    public function GetStartDate()
    {
        return $this->_StartDate;
    }

    public function GetStartTime()
    {
        return $this->_StartTime;
    }

    public function GetEndDate()
    {
        return $this->_EndDate;
    }

    public function GetEndTime()
    {
        return $this->_EndTime;
    }
}
