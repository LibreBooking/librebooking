<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/Reservation/GuestReservationPresenter.php');

class GuestReservationPresenterTest extends TestBase
{
    /**
     * @var FakeGuestReservationPage
     */
    private $page;

    private IReservationInitializerFactory&\PHPUnit\Framework\MockObject\Stub $factory;

    private INewReservationPreconditionService&\PHPUnit\Framework\MockObject\Stub $preconditionService;
    /**
     * @var FakeRegistration
     */
    private $registration;
    private IReservationInitializer&\PHPUnit\Framework\MockObject\Stub $initializer;
    /**
     * @var FakeWebAuthentication
     */
    private $authentication;

    public function setUp(): void
    {
        $this->page = new FakeGuestReservationPage();
        $this->registration = new FakeRegistration();
        $this->factory = $this->createStub('IReservationInitializerFactory');
        $this->preconditionService = $this->createStub('INewReservationPreconditionService');
        $this->initializer = $this->createStub(IReservationInitializer::class);
        $this->authentication = new FakeWebAuthentication();

        $this->factory
            ->method('GetNewInitializer')
            ->willReturn($this->initializer);

        parent::setup();
    }

    private function CreatePresenter(?IReservationInitializerFactory $factory = null): GuestReservationPresenter
    {
        return new GuestReservationPresenter(
            page: $this->page,
            registration: $this->registration,
            authentication: $this->authentication,
            initializationFactory: $factory ?? $this->factory,
            preconditionService: $this->preconditionService,
        );
    }

    public function testRegistersAGuestAccount()
    {
        $this->page->_GuestInformationCollected = false;
        $this->page->_Email = 'email@address.com';
        $this->page->_CreatingAccount = true;

        $initializer = $this->createMock(IReservationInitializer::class);
        $initializer->expects($this->once())
            ->method('Initialize');
        $factory = $this->createStub(IReservationInitializerFactory::class);
        $factory
            ->method('GetNewInitializer')
            ->willReturn($initializer);

        $this->CreatePresenter(factory: $factory)->PageLoad();

        $this->assertEquals($this->page->_Email, $this->registration->_Email);
        $this->assertTrue($this->registration->_RegisterCalled);
        $this->assertEquals($this->authentication->_LastLogin, $this->page->_Email);
    }

    public function testPermissionStrategyAddsPermissionForAllScheduleResources()
    {
        $this->page->_ScheduleId = 455;
        $strategy = new GuestReservationPermissionStrategy($this->page);

        $user = new FakeUser(123);

        $strategy->AddAccount($user);

        $this->assertTrue($this->db->ContainsCommand(new AutoAssignGuestPermissionsCommand($user->Id(), $this->page->_ScheduleId)));
    }
}

class FakeGuestReservationPage implements IGuestReservationPage
{
    public $_GuestInformationCollected = false;
    public $_Email;
    public $_CreatingAccount = false;
    public $_ScheduleId;

    public function GuestInformationCollected()
    {
        return $this->_GuestInformationCollected;
    }

    public function GetEmail()
    {
        return $this->_Email;
    }

    public function IsCreatingAccount()
    {
        return $this->_CreatingAccount;
    }

    public function PageLoad()
    {
    }

    public function Redirect($url)
    {
    }

    public function RedirectToError($errorMessageId = ErrorMessages::UNKNOWN_ERROR, $lastPage = '')
    {
    }

    public function IsPostBack()
    {
        return true;
    }

    public function IsValid()
    {
        return true;
    }

    public function GetLastPage($defaultPage = '')
    {
    }

    public function RegisterValidator($validatorId, $validator)
    {
    }

    public function EnforceCSRFCheck()
    {
    }

    public function GetRequestedResourceId()
    {
    }

    public function GetRequestedScheduleId()
    {
        return $this->_ScheduleId;
    }

    public function GetReservationDate()
    {
        return Date::Now();
    }

    public function GetStartDate()
    {
        return Date::Now();
    }

    public function GetEndDate()
    {
        return Date::Now();
    }

    public function BindPeriods($startPeriods, $endPeriods, $lockPeriods)
    {
    }

    public function BindAvailableResources($resources)
    {
    }

    public function BindAvailableAccessories($accessories)
    {
    }

    public function BindResourceGroups($groups)
    {
    }

    public function SetSelectedStart(SchedulePeriod $selectedStart, Date $startDate)
    {
    }

    public function SetSelectedEnd(SchedulePeriod $selectedEnd, Date $endDate)
    {
    }

    public function SetRepeatTerminationDate($repeatTerminationDate)
    {
    }

    public function SetReservationUser(UserDto $user)
    {
    }

    public function SetReservationResource($resource)
    {
    }

    public function SetScheduleId($scheduleId)
    {
    }

    public function SetParticipants($participants)
    {
    }

    public function SetInvitees($invitees)
    {
    }

    public function SetAccessories($accessories)
    {
    }

    public function SetAttachments($attachments)
    {
    }

    public function SetCanChangeUser($canChangeUser)
    {
    }

    public function ShowAdditionalResources($canShowAdditionalResources)
    {
    }

    public function ShowUserDetails($canShowUserDetails)
    {
    }

    public function SetShowParticipation($shouldShow)
    {
    }

    public function ShowReservationDetails($showReservationDetails)
    {
    }

    public function HideRecurrence($isHidden)
    {
    }

    public function SetAllowParticipantsToJoin($allowParticipation)
    {
    }

    public function GetSortField()
    {
    }

    public function GetSortDirection()
    {
    }

    public function SetStartReminder($reminderValue, $reminderInterval)
    {
    }

    public function SetEndReminder($reminderValue, $reminderInterval)
    {
    }

    public function SetTerms($termsOfService)
    {
    }

    public function SetAvailability(DateRange $availability)
    {
    }

    public function SetFirstWeekday($weekday)
    {
    }

    public function MakeUnavailable()
    {
        // TODO: Implement MakeUnavailable() method.
    }

    public function IsUnavailable()
    {
        return false;
    }

    public function SetTermsAccepted($accepted)
    {
        // TODO: Implement SetTermsAccepted() method.
    }

    public function GetTermsOfServiceAcknowledgement()
    {
        return true;
    }

    public function SetMaximumResources($maximum)
    {
        // TODO: Implement SetMaximumResources() method.
    }
}
