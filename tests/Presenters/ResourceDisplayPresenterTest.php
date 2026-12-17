<?php

declare(strict_types=1);

use LibreBooking\Application\Attribute\ReservationAttributeAccess;
use LibreBooking\Domain\Attribute\SubmittedAttributeValues;
use LibreBooking\Application\Authentication\UserSessionBuilder;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeValues;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;

require_once(ROOT_DIR . 'Presenters/ResourceDisplayPresenter.php');
require_once(ROOT_DIR . 'Pages/ResourceDisplayPage.php');

class ResourceDisplayPresenterTest extends TestBase
{
    /**
     * @var FakeGuestUserService
     */
    private $guestUserService;

    /**
     * @var TestResourceDisplayPage
     */
    private $page;

    /**
     * @var FakeResourceRepository
     */
    private $resourceRepository;

    /**
     * @var FakeReservationService
     */
    private $reservationService;

    /**
     * @var ResourceDisplayPresenter
     */
    private $presenter;

    /**
     * @var FakeAuthorizationService
     */
    private $authorizationService;

    /**
     * @var FakeWebAuthentication
     */
    private $authentication;

    /**
     * @var FakeScheduleRepository
     */
    private $scheduleRepository;

    /**
     * @var DailyLayoutFactory
     */
    private $dailyLayoutFactory;

    /**
     * @var FakeReservationHandler
     */
    private $reservationCreateHandler;

    /**
     * @var FakeReservationHandler
     */
    private $reservationCheckinHandler;

    /**
     * @var FakeAttributeService
     */
    private $attributeService;

    /**
     * @var FakeReservationRepository
     */
    private $reservationRepository;

    /**
     * @var FakeTermsOfServiceRepository
     */
    private $termsOfServiceRepository;

    public function setUp(): void
    {
        parent::setup();

        $this->page = new TestResourceDisplayPage();
        $this->resourceRepository = new FakeResourceRepository();
        $this->scheduleRepository = new FakeScheduleRepository();
        $this->reservationService = new FakeReservationService();
        $this->authorizationService = new FakeAuthorizationService();
        $this->authentication = new FakeWebAuthentication();
        $this->dailyLayoutFactory = new DailyLayoutFactory();
        $this->guestUserService = new FakeGuestUserService();
        $this->reservationCreateHandler = new FakeReservationHandler();
        $this->reservationCheckinHandler = new FakeReservationHandler();
        $this->attributeService = new FakeAttributeService();
        $this->reservationRepository = new FakeReservationRepository();
        $this->termsOfServiceRepository = new FakeTermsOfServiceRepository();

        $this->presenter = new ResourceDisplayPresenter(
            $this->page,
            $this->resourceRepository,
            $this->reservationService,
            $this->authorizationService,
            $this->authentication,
            $this->scheduleRepository,
            $this->dailyLayoutFactory,
            $this->guestUserService,
            $this->attributeService,
            $this->reservationRepository,
            $this->termsOfServiceRepository,
            new ReservationAttributeAccess(userRepository: new FakeUserRepository())
        );
    }

    public function testDisplaysReservationsIfResourceAllowsDisplay()
    {
        Date::_SetNow(new Date('2016-03-07 11:28', 'UTC'));
        $now = Date::Now();
        $scheduleId = 123;
        $timezone = 'America/Chicago';

        $publicId = 'publicId';
        $resource = new FakeBookableResource(1);
        $resource->EnableSubscription();
        $resource->SetScheduleId($scheduleId);
        $this->resourceRepository->_Resource = $resource;
        $schedule = new FakeSchedule($scheduleId);
        $schedule->SetTimezone($timezone);
        $this->scheduleRepository->_Schedule = $schedule;
        $this->scheduleRepository->_Layout = new ScheduleLayout($timezone);
        $this->scheduleRepository->_Layout->AppendPeriod(Time::Parse('22:00', $timezone), Time::Parse('22:30', $timezone));
        $this->attributeService->_ReservationAttributes = [];

        $this->presenter->reservationCreateHandler = $this->reservationCreateHandler;
        $this->presenter->DisplayResource($publicId, null);
        $expectedDate = new DateRange(
            begin: $now->ToTimezone($timezone)->GetDate()->ToUtc(),
            end: $now->ToTimezone($timezone)->GetDate()->AddDays(1)->ToUtc(),
            timezone: 'UTC'
        );

        $this->assertEquals(new DailyLayout(
            $this->reservationService->_ReservationListing,
            $this->scheduleRepository->_Layout
        ), $this->page->_DailyLayout);
        $this->assertEquals($expectedDate, $this->reservationService->_LastDateRange);
        $this->assertEquals(1, $this->reservationService->_LastResourceId);
        $this->assertEquals($resource, $this->page->_BoundResource);
        $this->assertFalse($this->page->_DisplayNotEnabledMessage);
        $this->assertEquals($this->attributeService->_ReservationAttributes, $this->page->_Attributes);
    }

    public function testDisplaysUpcomingReservations()
    {
        Date::_SetNow(new Date('2018-03-07 11:28', 'UTC'));
        $now = Date::Now();

        $this->setupStandardExpectations();

        $pastItem = new ReservationListItem(new TestReservationItemView(1, $now->SubtractMinutes(60), $now->SubtractMinutes(30)));
        $currentItem = new ReservationListItem(new TestReservationItemView(2, $now->SubtractMinutes(30), $now->AddMinutes(30)));
        $nextItem = new ReservationListItem(new TestReservationItemView(3, $now->AddMinutes(60), $now->AddMinutes(90)));
        $this->reservationService->_ReservationListing->_Reservations = [
            $pastItem,
            $currentItem,
            $nextItem
        ];

        $this->presenter->DisplayResource(1, null);

        $this->assertEquals([$nextItem], $this->page->_UpcomingReservations);
        $this->assertEquals($nextItem, $this->page->_NextReservation);
    }

    public function testAsksForNextCheckin()
    {
        $now = Date::Now();

        $this->setupStandardExpectations(true, 5);

        $next = new TestReservationItemView(2, $now->AddMinutes(5), $now->AddMinutes(90), 1, 'refnum');
        $next->_RequiresCheckin = true;

        $r1 = new TestReservationItemView(1, $now->AddMinutes(-90), $now->AddMinutes(-30), 1, 'refnum1');
        $r2 = new TestReservationItemView(3, $now->AddMinutes(90), $now->AddMinutes(120), 1, 'refnum2');

        $this->reservationService->_ReservationListing->_Reservations = [
            new ReservationListItem($r1),
            new ReservationListItem($next),
            new ReservationListItem($r2),
        ];

        $this->presenter->DisplayResource(1, null);

        $this->assertEquals(true, $this->page->_RequiresCheckIn);
        $this->assertEquals('refnum', $this->page->_CheckinReferenceNumber);
    }

    public function testDisplaysAvailable()
    {
        Date::_SetNow(TestBase::GetTestDate());
        $now = Date::Now();

        $this->setupStandardExpectations();

        $pastItem = new ReservationListItem(new TestReservationItemView(1, $now->SubtractMinutes(60), $now->SubtractMinutes(30)));
        $currentItem = new ReservationListItem(new TestReservationItemView(2, $now->SubtractMinutes(30), $now));
        $nextItem = new ReservationListItem(new TestReservationItemView(3, $now->AddMinutes(15), $now->AddMinutes(90)));
        $this->reservationService->_ReservationListing->_Reservations = [
            $pastItem,
            $currentItem,
            $nextItem
        ];

        $this->presenter->DisplayResource(1, null);

        $this->assertEquals(true, $this->page->_AvailableNow);
        $this->assertEquals(false, $this->page->_RequiresCheckIn);
    }

    public function testDisplaysUnavailable()
    {
        Date::_SetNow(TestBase::GetTestDate());
        $now = Date::Now();

        $this->setupStandardExpectations();

        $pastItem = new ReservationListItem(new TestReservationItemView(1, $now->SubtractMinutes(60), $now->SubtractMinutes(30)));
        $currentItem = new ReservationListItem(new TestReservationItemView(2, $now->SubtractMinutes(30), $now->AddMinutes(15)));
        $nextItem = new ReservationListItem(new TestReservationItemView(3, $now->AddMinutes(60), $now->AddMinutes(90)));
        $this->reservationService->_ReservationListing->_Reservations = [
            $pastItem,
            $currentItem,
            $nextItem
        ];

        $this->presenter->DisplayResource(1, null);

        $this->assertEquals(false, $this->page->_AvailableNow);
        $this->assertEquals($currentItem, $this->page->_CurrentReservation);
    }

    public function testWhenNotEnabledToDisplay()
    {
        $resource = new FakeBookableResource(1);
        $this->resourceRepository->_Resource = $resource;

        $this->presenter->DisplayResource('whatever', null);

        $this->assertTrue($this->page->_DisplayNotEnabledMessage);
    }

    public function testWhenTheLastSlotIsAlreadyPast_GoToTomorrow()
    {
        Date::_SetNow(new Date('2016-03-07 18:28', 'UTC'));
        $now = Date::Now();
        $scheduleId = 123;
        $timezone = 'America/Chicago';

        $publicId = 'publicId';
        $resource = new FakeBookableResource(1);
        $resource->EnableSubscription();
        $resource->SetScheduleId($scheduleId);
        $this->resourceRepository->_Resource = $resource;
        $schedule = new FakeSchedule($scheduleId);
        $schedule->SetTimezone($timezone);
        $this->scheduleRepository->_Schedule = $schedule;
        $this->scheduleRepository->_Layout = new ScheduleLayout($timezone);
        $this->scheduleRepository->_Layout->AppendPeriod(Time::Parse('10:00', $timezone), Time::Parse('10:30', $timezone));
        $this->attributeService->_ReservationAttributes = [];

        $this->presenter->reservationCreateHandler = $this->reservationCreateHandler;
        $this->presenter->DisplayResource($publicId, null);
        $expectedDate = $now->ToTimezone($timezone)->GetDate()->AddDays(1);

        $this->assertEquals(new DailyLayout(
            $this->reservationService->_ReservationListing,
            $this->scheduleRepository->_Layout
        ), $this->page->_DailyLayout);
        $this->assertEquals($expectedDate, $this->page->_Today);
    }

    public function testWhenBookingSucceeds()
    {
        Date::_SetNow(Date::Parse('2016-03-11 13:46'));
        $this->page->_Email = 'some@user.com';
        $this->page->_BeginTime = '08:00';
        $this->page->_EndTime = '17:00';
        $this->page->_BeginDate = '2016-03-11';
        $this->page->_Timezone = 'America/New_York';

        $userAccount = new FakeUserSession(123);
        $this->guestUserService->_UserSession = $userAccount;
        $this->reservationCreateHandler->_Success = true;

        $resource = $this->displayEnabledResource(122, 'pub-122');
        $this->page->_ReservationResourcePublicId = 'pub-122';

        $begin = Date::Parse('2016-03-11 08:00', $this->page->_Timezone);
        $end = Date::Parse('2016-03-11 17:00', $this->page->_Timezone);

        $this->presenter->reservationCreateHandler = $this->reservationCreateHandler;

        $this->presenter->Reserve();

        $this->assertEquals(true, $this->page->_ReservationCreatedSuccessfully);
        $this->assertEquals($resource, $this->reservationCreateHandler->_LastSeries->Resource());
        $this->assertEquals($userAccount->UserId, $this->reservationCreateHandler->_LastSeries->UserId());
        $this->assertNotSame($userAccount, $this->reservationCreateHandler->_LastSeries->BookedBy());
        $this->assertEquals($userAccount->WithoutAdminPrivileges(), $this->reservationCreateHandler->_LastSeries->BookedBy());
        $this->assertEquals($begin, $this->reservationCreateHandler->_LastSeries->CurrentInstance()->StartDate());
        $this->assertEquals($end, $this->reservationCreateHandler->_LastSeries->CurrentInstance()->EndDate());
    }

    /**
     * @return array<string, array{FakeUserSession, AttributeAccess}>
     */
    public static function displayBookers(): array
    {
        return [
            // a resource admin's account: an email does not authenticate it
            'a resource admin' => [new FakeUserSession(123), new AttributeAccess(viewLevel: AttributeAccessLevel::Everyone, editLevel: AttributeAccessLevel::Admin)],
            // an application admin's account: neither
            'an application admin' => [new FakeUserSession(isAdmin: true, timezone: 'America/New_York', userId: 123), new AttributeAccess(viewLevel: AttributeAccessLevel::Admin, editLevel: AttributeAccessLevel::Admin)],
        ];
    }

    /**
     * A display booking acts as the owner, never as an admin.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('displayBookers')]
    public function testATabletBookingStoresOnlyTheValuesTheGuestMayEdit(FakeUserSession $session, AttributeAccess $adminOnly): void
    {
        Date::_SetNow(Date::Parse('2016-03-11 13:46'));
        $this->page->_Email = 'some@user.com';
        $this->page->_BeginTime = '08:00';
        $this->page->_EndTime = '17:00';
        $this->page->_BeginDate = '2016-03-11';
        $this->page->_Timezone = 'America/New_York';
        $this->page->_AttributeValues = [1 => 'by the guest', 2 => 'admin only'];
        $this->attributeService->_ByCategory[CustomAttributeCategory::RESERVATION] = [
            $this->RequiredReservationAttribute(id: 1, access: new AttributeAccess()),
            $this->RequiredReservationAttribute(id: 2, access: $adminOnly),
        ];
        $this->guestUserService->_UserSession = $session;
        $this->reservationCreateHandler->_Success = true;
        $this->displayEnabledResource(122, 'pub-122');
        $this->page->_ReservationResourcePublicId = 'pub-122';
        $this->presenter->reservationCreateHandler = $this->reservationCreateHandler;

        $this->presenter->Reserve();

        $this->assertEquals(AttributeValues::fromArray(values: [1 => 'by the guest']), $this->reservationCreateHandler->_LastSeries->AttributeValues());
    }

    public function testTheDisplayAsksForTheRequiredValuesTheWalkUpBookerMayEdit(): void
    {
        Date::_SetNow(new Date('2016-03-07 11:28', 'UTC'));
        $resource = new FakeBookableResource(1);
        $resource->EnableSubscription();
        $resource->SetScheduleId(123);
        $this->resourceRepository->_Resource = $resource;
        $schedule = new FakeSchedule(123);
        $schedule->SetTimezone('America/Chicago');
        $this->scheduleRepository->_Schedule = $schedule;
        $this->scheduleRepository->_Layout = new ScheduleLayout('America/Chicago');
        $this->scheduleRepository->_Layout->AppendPeriod(Time::Parse(time: '22:00', timezone: 'America/Chicago'), Time::Parse(time: '22:30', timezone: 'America/Chicago'));
        $ownerLevel = $this->RequiredReservationAttribute(id: 1, access: new AttributeAccess());
        $this->attributeService->_ByCategory[CustomAttributeCategory::RESERVATION] = [
            $ownerLevel,
            $this->RequiredReservationAttribute(id: 2, access: new AttributeAccess(viewLevel: AttributeAccessLevel::Admin, editLevel: AttributeAccessLevel::Admin)),
            $this->RequiredReservationAttribute(id: 3, access: new AttributeAccess(), scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [99])])),
            FakeAttributeService::ReservationAttribute(id: 4),
        ];
        // the booker is not known yet, so a rule on the group may hold
        $forAGroup = $this->RequiredReservationAttribute(id: 5, access: new AttributeAccess(), scope: AttributeScope::single(conditions: [
            new ScopeCondition(dimension: ScopeDimension::Group, ids: [7]),
            new ScopeCondition(dimension: ScopeDimension::Resource, ids: [1]),
        ]));
        $this->attributeService->_ByCategory[AttributeCategory::Reservation->value][] = $forAGroup;
        $this->fakeServer->SetUserSession(new NullUserSession());

        $this->presenter->DisplayResource(resourcePublicId: 'publicId', startDate: null);

        $this->assertEquals([new LBAttribute(attributeDefinition: $ownerLevel, value: null), new LBAttribute(attributeDefinition: $forAGroup, value: null)], $this->page->_Attributes, 'the owner level one and the one for a group, not the admin only, the one of another resource or the optional one');
    }

    private function RequiredReservationAttribute(int $id, AttributeAccess $access, ?AttributeScope $scope = null): CustomAttribute
    {
        return CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: $id,
            label: "attribute {$id}",
            type: AttributeType::SingleLineText,
            category: AttributeCategory::Reservation,
            required: true,
            scope: $scope ?? new AttributeScope(),
            access: $access,
        ));
    }

    public function testWhenReservationFails()
    {
        Date::_SetNow(Date::Parse('2016-03-11 13:46'));
        $this->page->_Email = 'some@user.com';
        $this->page->_BeginTime = '08:00';
        $this->page->_EndTime = '17:00';
        $this->page->_BeginDate = '2016-03-11';
        $this->page->_Timezone = 'America/New_York';

        $userAccount = new FakeUserSession(123);
        $this->guestUserService->_UserSession = $userAccount;
        $this->reservationCreateHandler->_Success = false;
        $this->reservationCreateHandler->_Errors = ['one', 'two'];

        $this->displayEnabledResource(122, 'pub-122');
        $this->page->_ReservationResourcePublicId = 'pub-122';

        $this->presenter->reservationCreateHandler = $this->reservationCreateHandler;

        $this->presenter->Reserve();

        $this->assertEquals(false, $this->page->_ReservationCreatedSuccessfully);
        $this->assertEquals($this->reservationCreateHandler->_Errors, $this->page->_ResultCollector->Errors);
    }

    public function testWhenTheAccountCannotBookNothingIsReserved()
    {
        Date::_SetNow(Date::Parse('2016-03-11 13:46'));
        $this->page->_Email = 'inactive@user.com';
        $this->page->_BeginTime = '08:00';
        $this->page->_EndTime = '17:00';
        $this->page->_BeginDate = '2016-03-11';
        $this->page->_Timezone = 'America/New_York';

        // A display-enabled resource, so the request is refused by the account check, not the
        // resource check.
        $this->displayEnabledResource(122, 'pub-122');
        $this->page->_ReservationResourcePublicId = 'pub-122';

        $this->guestUserService->_UserSession = new NullUserSession();
        $this->presenter->reservationCreateHandler = $this->reservationCreateHandler;

        $this->presenter->Reserve();

        $this->assertFalse($this->page->_ReservationCreatedSuccessfully);
        $this->assertFalse($this->page->_ResultCollector->Succeeded);
        $this->assertNotEmpty($this->page->_ResultCollector->Errors);
        $this->assertNull($this->reservationCreateHandler->_LastSeries, 'no reservation should be attempted');
    }

    public function testReservingAsAnExistingAccountDoesNotLogItInOrChangeItEvenWhenTheBookingFails()
    {
        $email = 'some@user.com';
        $userId = 123;
        $authentication = $this->createMock(IAuthentication::class);
        $authentication->expects($this->never())->method('Login');
        $userRepository = new FakeUserRepository();
        $userRepository->_User = new FakeUser($userId, $email);
        $registration = new FakeRegistration();
        $presenter = $this->reservePresenterWithRealGuestUserService($email, $authentication, $userRepository, $registration);
        $this->reservationCreateHandler->_Success = false;
        $this->reservationCreateHandler->_Errors = ['booking refused'];

        $presenter->ProcessAction();

        $this->assertTrue($this->page->_Validators['guestdenied']->IsValid());
        $this->assertFalse($this->page->_ReservationCreatedSuccessfully);
        $this->assertEquals(['booking refused'], $this->page->_ResultCollector->Errors);
        $this->assertSame($userId, $this->reservationCreateHandler->_LastSeries->UserId(), 'the booking is still attributed to the named user');
        $this->assertFalse($registration->_RegisterCalled);
        $this->assertNull($userRepository->_UpdatedUser);
        $this->assertNull($userRepository->_LoginDataUpdatedUser);
    }

    public function testKioskPassesRestrictedCopyToRealHandlerWithoutChangingBrowserSession(): void
    {
        $source = new FakeUserSession(true);
        $source->IsGroupAdmin = true;
        $source->IsResourceAdmin = true;
        $source->IsScheduleAdmin = true;
        $source->Groups = [42];
        $source->AdminGroups = [42];
        $before = clone $source;
        $this->fakeServer->UserSession = $source;
        $this->guestUserService->_UserSession = $source;
        Date::_SetNow(Date::Parse('2026-10-11 08:00', 'UTC'));
        $this->page->_Username = $source->Email;
        $this->page->_BeginTime = '10:00';
        $this->page->_EndTime = '11:00';
        $this->page->_BeginDate = '2026-10-11';
        $this->page->_Timezone = 'UTC';
        $this->displayEnabledResource(122, 'pub-122');
        $this->page->_ReservationResourcePublicId = 'pub-122';
        $this->fakeConfig->SetKey(ConfigKeys::RESERVATION_START_TIME_CONSTRAINT, ReservationStartTimeConstraint::FUTURE);
        $this->useRealHandlerExpectingRestrictedSession($source);

        $this->presenter->Reserve();

        $this->assertFalse($this->page->_ReservationCreatedSuccessfully);
        $this->assertSame(['NoResourcePermission'], $this->page->_ResultCollector->Errors);
        $this->assertNull($this->reservationRepository->_LastAddedReservation);
        $this->assertSame($source, $this->fakeServer->UserSession);
        $this->assertEquals($before, $source);
    }

    public function testNewGuestProviderSessionIsRestrictedBeforeBooking(): void
    {
        $source = new FakeUserSession(true);
        $source->IsGroupAdmin = true;
        $source->IsResourceAdmin = true;
        $source->IsScheduleAdmin = true;
        $before = clone $source;
        $authentication = $this->createMock(IAuthentication::class);
        $authentication->expects($this->once())->method('Login')->willReturn($source);
        $users = new FakeUserRepository();
        $users->_User = User::Null();
        $registration = new FakeRegistration();
        $presenter = $this->reservePresenterWithRealGuestUserService($source->Email, $authentication, $users, $registration);
        $presenter->reservationCreateHandler = null;
        $this->fakeConfig->SetKey(ConfigKeys::TABLET_VIEW_ALLOW_GUEST_RESERVATIONS, true);
        $this->fakeConfig->SetKey(ConfigKeys::RESERVATION_START_TIME_CONSTRAINT, ReservationStartTimeConstraint::NONE);
        $this->useRealHandlerExpectingRestrictedSession($source);

        $presenter->ProcessAction();

        $this->assertTrue($registration->_RegisterCalled);
        $this->assertFalse($this->page->_ReservationCreatedSuccessfully);
        $this->assertSame(['NoResourcePermission'], $this->page->_ResultCollector->Errors);
        $this->assertNull($this->reservationRepository->_LastAddedReservation);
        $this->assertEquals($before, $source);
    }

    private function useRealHandlerExpectingRestrictedSession(UserSession $source): void
    {
        $factory = $this->createMock(IPreReservationFactory::class);
        $factory->expects($this->once())->method('CreatePreAddService')
            ->willReturnCallback(function (UserSession $session) use ($source) {
                $this->assertNotSame($source, $session);
                $this->assertSame($source->UserId, $session->UserId);
                $this->assertSame($source->Groups, $session->Groups);
                $this->assertSame($source->Email, $session->Email);
                $this->assertSame($source->Timezone, $session->Timezone);
                $this->assertSame($source->LanguageCode, $session->LanguageCode);
                $this->assertFalse($session->IsAdmin);
                $this->assertFalse($session->IsGroupAdmin);
                $this->assertFalse($session->IsResourceAdmin);
                $this->assertFalse($session->IsScheduleAdmin);
                $this->assertFalse($session->AllowAdminPrivileges);
                $this->assertSame([], $session->AdminGroups);
                return (new PreReservationFactory())->CreatePreAddService($session);
            });
        $this->fakePluginManager->preResPlugin = $factory;
        $notifications = $this->createMock(IPostReservationFactory::class);
        $notifications->method('CreatePostAddService')->willReturn(new NullReservationNotificationService());
        $this->fakePluginManager->postResPlugin = $notifications;
    }

    public function testWhenTheRegisteredAccountCheckFailsNothingIsReservedAndNoAccountIsTouched()
    {
        $email = 'inactive@user.com';
        $authentication = $this->createMock(IAuthentication::class);
        $authentication->expects($this->never())->method('Login');
        $user = new FakeUser(123, $email);
        $user->SetStatus(AccountStatus::INACTIVE);
        $userRepository = new FakeUserRepository();
        $userRepository->_User = $user;
        $registration = new FakeRegistration();
        $presenter = $this->reservePresenterWithRealGuestUserService($email, $authentication, $userRepository, $registration);

        $presenter->ProcessAction();

        $this->assertFalse($this->page->_Validators['guestdenied']->IsValid());
        $this->assertNull($this->page->_ReservationCreatedSuccessfully, 'Reserve() must not run when validation fails');
        $this->assertNull($this->reservationCreateHandler->_LastSeries);
        $this->assertFalse($registration->_RegisterCalled);
        $this->assertSame(AccountStatus::INACTIVE, $user->StatusId());
        $this->assertNull($userRepository->_UpdatedUser);
        $this->assertNull($userRepository->_LoginDataUpdatedUser);
    }

    public function testReserveRejectsAnythingNotDisplayEnabled()
    {
        Date::_SetNow(Date::Parse('2016-03-11 13:46'));
        $this->page->_Email = 'some@user.com';
        $this->page->_BeginTime = '08:00';
        $this->page->_EndTime = '17:00';
        $this->page->_BeginDate = '2016-03-11';
        $this->page->_Timezone = 'America/New_York';
        // A session that would book successfully if the resource gate let the request through.
        $this->guestUserService->_UserSession = new FakeUserSession(123);

        // One resource is display-enabled under its public id; another exists but is not.
        $this->displayEnabledResource(122, 'pub-122');
        $this->resourceRepository->_ResourcesByPublicId['not-enabled'] = new FakeBookableResource(133);

        // Missing, unknown, an internal id in place of the public id, and a resource that
        // exists but is not display-enabled are all refused, with no reservation created.
        foreach (['', 'unknown-public-id', '122', 'not-enabled'] as $publicId) {
            $handler = new FakeReservationHandler();
            $handler->_Success = true;
            $this->presenter->reservationCreateHandler = $handler;
            $this->guestUserService->_CreateOrLoadCalled = false;
            $this->page->_ReservationCreatedSuccessfully = null;
            $this->page->_ReservationResourcePublicId = $publicId;

            $this->presenter->Reserve();

            $this->assertFalse($this->page->_ReservationCreatedSuccessfully, "public id [$publicId] must be rejected");
            $this->assertNull($handler->_LastSeries, "public id [$publicId] must create no reservation");
            $this->assertFalse($this->guestUserService->_CreateOrLoadCalled, "public id [$publicId] must not resolve or create an account");
        }
    }

    public function testReserveForANonDisplayResourceCreatesNoGuestAccountAndNoReservation()
    {
        $email = 'new-guest@user.com';
        $authentication = $this->createMock(IAuthentication::class);
        $authentication->expects($this->never())->method('Login');
        $userRepository = new FakeUserRepository();
        $userRepository->_User = User::Null();
        $registration = new FakeRegistration();

        Date::_SetNow(Date::Parse('2016-03-11 13:46'));
        // The test page returns $_Username from GetEmail(), which is what Reserve() reads.
        $this->page->_Username = $email;
        $this->page->_BeginTime = '08:00';
        $this->page->_EndTime = '17:00';
        $this->page->_BeginDate = '2016-03-11';
        $this->page->_Timezone = 'America/New_York';
        // A display-enabled resource exists, but under a different public id; the requested
        // one is unknown, so the repository returns a Null resource.
        $this->displayEnabledResource(122, 'pub-122');
        $this->page->_ReservationResourcePublicId = 'unknown-public-id';

        $presenter = new ResourceDisplayPresenter(
            $this->page,
            $this->resourceRepository,
            $this->reservationService,
            $this->authorizationService,
            $this->authentication,
            $this->scheduleRepository,
            $this->dailyLayoutFactory,
            new GuestUserService(
                authentication: $authentication,
                registration: $registration,
                userRepository: $userRepository,
                userSessionBuilder: new UserSessionBuilder(roleService: $this->authorizationService)
            ),
            $this->attributeService,
            $this->reservationRepository,
            $this->termsOfServiceRepository,
            new ReservationAttributeAccess(userRepository: new FakeUserRepository())
        );
        $presenter->reservationCreateHandler = $this->reservationCreateHandler;

        $presenter->Reserve();

        $this->assertFalse($this->page->_ReservationCreatedSuccessfully);
        $this->assertNull($this->reservationCreateHandler->_LastSeries);
        $this->assertFalse($registration->_RegisterCalled, 'no guest account may be created for a non-display resource');
    }

    public function testActivateStillUsesTheInternalResourceIdAndEnablesDisplay()
    {
        $resource = new FakeBookableResource(55);
        $this->resourceRepository->_Resource = $resource;
        $this->page->_ResourceId = 55;
        $this->authorizationService->_CanEditForResource = true;

        $this->presenter->Activate();

        $this->assertTrue($resource->GetIsDisplayEnabled(), 'the setup flow still enables display by internal id');
        $this->assertEquals($resource, $this->resourceRepository->_UpdatedResource);
        $this->assertEquals($resource->GetPublicId(), $this->page->_ActivatedResourceId);
    }

    /**
     * Builds a resource that is enabled for display (has a public id and allows calendar
     * subscription) and registers it with the repository fake under that public id.
     */
    private function displayEnabledResource($resourceId, $publicId): FakeBookableResource
    {
        $resource = new FakeBookableResource($resourceId);
        $resource->WithPublicId($publicId);
        $resource->EnableSubscription();
        $this->resourceRepository->_ResourcesByPublicId[$publicId] = $resource;

        return $resource;
    }

    /**
     * A presenter for the 'reserve' action that uses the real GuestUserService, with guest
     * reservations disabled so the registered-account validator runs, and a page that runs
     * its validators before the action as the real page does.
     */
    private function reservePresenterWithRealGuestUserService(
        string $email,
        IAuthentication $authentication,
        FakeUserRepository $userRepository,
        FakeRegistration $registration
    ): ResourceDisplayPresenter {
        Date::_SetNow(Date::Parse('2016-03-11 13:46'));
        $this->page->_Action = 'reserve';
        $this->page->_RunValidators = true;
        // The test page returns $_Username from GetEmail().
        $this->page->_Username = $email;
        $this->page->_BeginTime = '08:00';
        $this->page->_EndTime = '17:00';
        $this->page->_BeginDate = '2016-03-11';
        $this->page->_Timezone = 'America/New_York';
        $this->fakeConfig->SetKey(ConfigKeys::TABLET_VIEW_ALLOW_GUEST_RESERVATIONS, 'false');
        $this->displayEnabledResource(122, 'pub-122');
        $this->page->_ReservationResourcePublicId = 'pub-122';

        $presenter = new ResourceDisplayPresenter(
            $this->page,
            $this->resourceRepository,
            $this->reservationService,
            $this->authorizationService,
            $this->authentication,
            $this->scheduleRepository,
            $this->dailyLayoutFactory,
            new GuestUserService(
                authentication: $authentication,
                registration: $registration,
                userRepository: $userRepository,
                userSessionBuilder: new UserSessionBuilder(roleService: $this->authorizationService)
            ),
            $this->attributeService,
            $this->reservationRepository,
            $this->termsOfServiceRepository,
            new ReservationAttributeAccess(userRepository: new FakeUserRepository())
        );
        $presenter->reservationCreateHandler = $this->reservationCreateHandler;

        return $presenter;
    }

    private function setupStandardExpectations($requiresCheckin = false, $checkinMin = 0)
    {
        $timezone = 'America/Chicago';
        $scheduleId = 10;
        $resource = new FakeBookableResource(1);
        $resource->EnableSubscription();
        $resource->SetCheckin($requiresCheckin, $checkinMin);
        $resource->SetScheduleId($scheduleId);
        $this->resourceRepository->_Resource = $resource;
        $schedule = new FakeSchedule($scheduleId);
        $schedule->SetTimezone($timezone);
        $this->scheduleRepository->_Schedule = $schedule;
        $this->scheduleRepository->_Layout = new ScheduleLayout($timezone);
        $this->scheduleRepository->_Layout->AppendPeriod(Time::Parse('22:00', $timezone), Time::Parse('22:30', $timezone));
        $this->attributeService->_ReservationAttributes = [];
    }

    public function testChecksInAnonymously()
    {
        $this->page->_CheckinReferenceNumber = '123';
        $series = new TestHelperExistingReservationSeries();
        $this->reservationRepository->_Series = $series;
        $this->reservationCheckinHandler = new FakeReservationHandler();
        $this->reservationCheckinHandler->_Success = true;
        $this->presenter->reservationCheckinHandler = $this->reservationCheckinHandler;

        $this->presenter->Checkin();

        $this->assertEquals($series, $this->reservationCheckinHandler->_LastSeries);
        $this->assertTrue($series->_WasCheckedIn);
        $this->assertEquals(new NullUserSession(), $series->_CheckedInBy);
        $this->assertEquals($this->reservationCheckinHandler->_Success, $this->page->_ReservationCheckedInSuccessfully);
    }
}

class TestResourceDisplayPage extends FakePageBase implements IResourceDisplayPage
{
    public $_DisplayLoginCalled = false;
    public $_Username;
    public $_Password;
    public $_BoundInvalidLogin = false;
    public $_BoundResourceList = [];
    public $_ResourceId;
    public $_ActivatedResourceId;
    public $_PublicResourceId;
    public $_ReservationResourcePublicId;
    public $_DailyLayout;
    public $_BoundResource;
    public $_AvailableNow = false;
    public $_DisplayNotEnabledMessage = false;
    public $_Email;
    public $_BeginTime;
    public $_BeginDate;
    public $_EndTime;
    public $_Timezone;
    public $_ReservationCreatedSuccessfully;
    public $_ReservationCheckedInSuccessfully;
    public $_Today;

    /**
     * @var ReservationResultCollector
     */
    public $_ResultCollector;

    public $_Attributes;

    /**
     * @var array<int, string>
     */
    public $_AttributeValues = [];
    public $_UpcomingReservations = [];

    /**
     * @var ReservationListItem
     */
    public $_NextReservation;

    /**
     * @var ReservationListItem
     */
    public $_CurrentReservation;
    public $_RequiresCheckIn = false;
    public $_CheckinReferenceNumber;
    public $_TermsOfService;
    public $_Action;
    public $_RunValidators = false;

    /**
     * Runs the registered validators, as the real page does, when $_RunValidators is set.
     */
    public function IsValid()
    {
        if (!$this->_RunValidators) {
            return parent::IsValid();
        }

        $isValid = true;
        foreach ($this->_Validators as $validator) {
            $validator->Validate();
            $isValid = $isValid && $validator->IsValid();
        }

        return $isValid;
    }

    public function TakingAction()
    {
        // TODO: Implement TakingAction() method.
    }

    public function GetAction()
    {
        return $this->_Action;
    }

    public function RequestingData()
    {
        // TODO: Implement RequestingData() method.
    }

    public function GetDataRequest()
    {
        // TODO: Implement GetDataRequest() method.
    }

    public function GetResourceId(): ?int
    {
        return $this->_ResourceId;
    }

    public function DisplayLogin()
    {
        $this->_DisplayLoginCalled = true;
    }

    public function DisplayResourceList()
    {
        // TODO: Implement DisplayResourceList() method.
    }

    public function DisplayResourceAvailability()
    {
        // TODO: Implement DisplayResourceAvailability() method.
    }

    public function GetEmail()
    {
        return $this->_Username;
    }

    public function GetPassword()
    {
        return $this->_Password;
    }

    public function BindInvalidLogin()
    {
        $this->_BoundInvalidLogin = true;
    }

    public function BindResourceList($resourceList)
    {
        $this->_BoundResourceList = $resourceList;
    }

    public function SetActivatedResourceId($publicId)
    {
        $this->_ActivatedResourceId = $publicId;
    }

    public function GetPublicResourceId()
    {
        return $this->_PublicResourceId;
    }

    public function GetReservationResourcePublicId()
    {
        return $this->_ReservationResourcePublicId;
    }

    public function DisplayAvailability(IDailyLayout $dailyLayout, Date $today, Date $reservationDate, $current, $next, $upcoming, $requiresCheckin, $checkinReferenceNumber)
    {
        $this->_DailyLayout = $dailyLayout;
        $this->_CurrentReservation = $current;
        $this->_NextReservation = $next;
        $this->_UpcomingReservations = $upcoming;
        $this->_RequiresCheckIn = $requiresCheckin;
        $this->_CheckinReferenceNumber = $checkinReferenceNumber;
        $this->_Today = $today;
    }

    public function BindResource(BookableResource $resource)
    {
        $this->_BoundResource = $resource;
    }

    public function SetIsAvailableNow($availableNow)
    {
        $this->_AvailableNow = $availableNow;
    }

    public function DisplayNotEnabled()
    {
        $this->_DisplayNotEnabledMessage = true;
    }

    public function DisplayResourceShell()
    {
        // TODO: Implement DisplayResourceShell() method.
    }

    public function GetTimezone()
    {
        return $this->_Timezone;
    }

    public function GetBeginTime()
    {
        return $this->_BeginTime;
    }

    public function GetBeginDate()
    {
        return $this->_BeginDate;
    }

    public function GetEndTime()
    {
        return $this->_EndTime;
    }

    public function SetReservationSaveResults($success, $resultCollector)
    {
        $this->_ReservationCreatedSuccessfully = $success;
        $this->_ResultCollector = $resultCollector;
    }

    public function SetReservationCheckinResults($success, $resultCollector)
    {
        $this->_ReservationCheckedInSuccessfully = $success;
        $this->_ResultCollector = $resultCollector;
    }

    public function BindSchedule(Schedule $schedule)
    {
        // TODO: Implement BindSchedule() method.
    }

    public function BindAttributes($attributes)
    {
        $this->_Attributes = $attributes;
    }

    public function GetAttributeValues(): SubmittedAttributeValues
    {
        return SubmittedAttributeValues::fromArray(values: $this->_AttributeValues);
    }

    public function GetReferenceNumber()
    {
        return $this->_CheckinReferenceNumber;
    }

    public function SetTerms($termsOfService)
    {
        $this->_TermsOfService = $termsOfService;
    }

    /**
     * @return bool
     */
    public function GetTermsOfServiceAcknowledgement()
    {
        return false;
    }

    public function DisplayInstructions()
    {
        // TODO: Implement DisplayInstructions() method.
    }

    public function GetStartDate()
    {
        throw new LogicException('GetStartDate() method not implemented in TestResourceDisplayPage');
    }
}
