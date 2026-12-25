<?php

require_once(ROOT_DIR . 'Presenters/ActionPresenter.php');
require_once(ROOT_DIR . 'lib/Application/Authorization/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Authentication/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Schedule/namespace.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'Pages/Ajax/IReservationSaveResultsView.php');

use LibreBooking\Application\Attribute\ReservationAttributeAccess;
use LibreBooking\Application\Attribute\AttributeViewerAccess;
use LibreBooking\Domain\Attribute\AttributeSubject;
use LibreBooking\Domain\Attribute\ScopeDimension;
use LibreBooking\Domain\Attribute\AttributeCategory;

class ResourceDisplayPresenter extends ActionPresenter
{
    /**
     * @var IResourceDisplayPage
     */
    private $page;

    /**
     * @var IResourceRepository
     */
    private $resourceRepository;
    /**
     * @var IReservationService
     */
    private $reservationService;
    /**
     * @var IAuthorizationService
     */
    private $authorizationService;
    /**
     * @var IWebAuthentication
     */
    private $authentication;
    /**
     * @var IScheduleRepository
     */
    private $scheduleRepository;
    /**
     * @var IDailyLayoutFactory
     */
    private $dailyLayoutFactory;

    /**
     * @var IGuestUserService
     */
    private $guestUserService;

    /**
     * @var IReservationHandler|null
     */
    public $reservationCreateHandler;

    /**
     * @var IReservationHandler
     */
    public $reservationCheckinHandler;

    /**
     * @var IAttributeService
     */
    private $attributeService;

    /**
     * @var IReservationRepository
     */
    private $reservationRepository;

    /**
     * @var ITermsOfServiceRepository
     */
    private $termsOfServiceRepository;

    public function __construct(
        IResourceDisplayPage $page,
        IResourceRepository $resourceRepository,
        IReservationService $reservationService,
        IAuthorizationService $authorizationService,
        IWebAuthentication $authentication,
        IScheduleRepository $scheduleRepository,
        IDailyLayoutFactory $dailyLayoutFactory,
        IGuestUserService $guestUserService,
        IAttributeService $attributeService,
        IReservationRepository $reservationRepository,
        ITermsOfServiceRepository $termsOfServiceRepository,
        private readonly ReservationAttributeAccess $attributeAccess,
    ) {
        parent::__construct($page);
        $this->page = $page;
        $this->resourceRepository = $resourceRepository;
        $this->reservationService = $reservationService;
        $this->authorizationService = $authorizationService;
        $this->authentication = $authentication;
        $this->scheduleRepository = $scheduleRepository;
        $this->dailyLayoutFactory = $dailyLayoutFactory;
        $this->guestUserService = $guestUserService;
        $this->attributeService = $attributeService;
        $this->reservationRepository = $reservationRepository;
        $this->termsOfServiceRepository = $termsOfServiceRepository;

        parent::AddAction('login', 'Login');
        parent::AddAction('activate', 'Activate');
        parent::AddAction('reserve', 'Reserve');
        parent::AddAction('checkin', 'Checkin');
    }

    public function PageLoad()
    {
        $resourceId = $this->page->GetPublicResourceId();
        if (!empty($resourceId)) {
            $this->page->DisplayResourceShell();
        } else {
            $this->page->DisplayInstructions();
        }
    }

    public function Login()
    {
        $username = $this->page->GetEmail();
        $password = $this->page->GetPassword();

        $isValid = $this->authentication->Validate($username, $password);

        if ($isValid) {
            $this->authentication->Login($username, new WebLoginContext(new LoginData()));
            $user = ServiceLocator::GetServer()->GetUserSession();
            $resourceList = [];
            $resources = $this->resourceRepository->GetResourceList();
            foreach ($resources as $resource) {
                if ($this->authorizationService->CanEditForResource($user, $resource)) {
                    $resourceList[] = $resource;
                }
            }

            $this->page->BindResourceList($resourceList);
        } else {
            $this->page->BindInvalidLogin();
        }
    }

    public function Activate()
    {
        $resource = $this->resourceRepository->LoadById($this->page->GetResourceId());
        if ($this->authorizationService->CanEditForResource(ServiceLocator::GetServer()->GetUserSession(), $resource)) {
            $resource->EnableDisplay();
            $this->resourceRepository->Update($resource);
            $this->page->SetActivatedResourceId($resource->GetPublicId());
        }
    }

    public function DisplayResource($resourcePublicId, $startDate)
    {
        $resource = $this->resourceRepository->LoadByPublicId($resourcePublicId);

        if (!$resource->GetIsCalendarSubscriptionAllowed()) {
            $this->page->DisplayNotEnabled();
            return;
        }

        $scheduleId = $resource->GetScheduleId();

        $schedule = $this->scheduleRepository->LoadById($scheduleId);
        $timezone = $schedule->GetTimezone();

        $now = Date::Now()->ToTimezone($timezone);

        $layout = $this->scheduleRepository->GetLayout($scheduleId, new ScheduleLayoutFactory($timezone));
        $slots = $layout->GetLayout($now, true);
        if (!empty($startDate)) {
            $reservationDate = $startDate;
        } else {
            $reservationDate = $now;
            if ($slots[count($slots) - 1]->EndDate()->LessThanOrEqual($now)) {
                $now = $now->AddDays(1)->GetDate();
            }
        }

        $reservationSearchRange = new DateRange($reservationDate->GetDate()->ToUtc(), $reservationDate->AddDays(1)->GetDate()->ToUtc());
        $reservations = $this->reservationService->GetReservations($reservationSearchRange, null, $timezone, $resource->GetResourceId());

        // The walk-up booker books for themselves: the form asks for the
        // required values they may store (see Reserve), whoever is signed in
        // on the device. The owner is not known yet, so a rule on the user
        // or group may hold and the form asks; the save ignores the value
        // where it does not.
        $access = AttributeViewerAccess::forOwner();
        $subject = AttributeSubject::forReservation(
            ownerId: null,
            resourceIds: [(int) $resource->GetResourceId()],
            resourceTypeIds: empty($resource->GetResourceTypeId()) ? [] : [(int) $resource->GetResourceTypeId()],
            scheduleIds: [(int) $resource->GetScheduleId()],
        );
        $requiredAttributes = [];
        foreach ($this->attributeService->GetByCategory(AttributeCategory::Reservation->value) as $attribute) {
            $definition = $attribute->Definition();
            if ($definition->required && $definition->scope->appliesTo(subject: $subject, unknown: [ScopeDimension::User, ScopeDimension::Group]) && $definition->access->canEdit(context: $access)) {
                $requiredAttributes[] = $attribute;
            }
        }
        $this->page->BindResource($resource);
        $this->page->BindSchedule($schedule);
        $this->page->BindAttributes($requiredAttributes);

        $dailyLayout = $this->dailyLayoutFactory->Create($reservations, $layout);

        $reservationList = $reservations->OnDateForResource($reservationDate, $resource->GetId());

        /** @var ReservationListItem|null $next */
        $next = null;

        /** @var ReservationListItem[] $upcoming */
        $upcoming = [];

        $current = null;
        $requiresCheckin = false;
        $checkinReferenceNumber = '';

        /** @var ReservationListItem $r */
        foreach ($reservationList as $r) {
            if (($next == null || $r->StartDate()->LessThan($next->StartDate())) && $r->StartDate()->GreaterThan($now)) {
                $next = $r;
            }

            if ($r->RequiresCheckin()) {
                $requiresCheckin = true;
                $checkinReferenceNumber = $r->ReferenceNumber();
            }

            if ($r->CollidesWith($now)) {
                $current = $r;
            }

            if ($r->StartDate()->GreaterThan($now)) {
                $upcoming[] = $r;
            }
        }

        $this->SetTermsOfService();
        $this->page->SetIsAvailableNow($current == null);
        $this->page->DisplayAvailability($dailyLayout, $now, $reservationDate->GetDate(), $current, $next, $upcoming, $requiresCheckin, $checkinReferenceNumber);
    }

    public function Reserve()
    {
        if (!Configuration::Instance()->GetKey(ConfigKeys::TABLET_VIEW_ALLOW_RESERVATIONS, new BooleanConverter())) {
            $resultCollector = new ReservationResultCollector();
            $resultCollector->SetSaveSuccessfulMessage(false);
            $resultCollector->SetErrors(['Reservations are disabled in tablet view']);

            $this->page->SetReservationSaveResults(false, $resultCollector);
            return;
        }

        $resultCollector = new ReservationResultCollector();

        // The resource is identified by its public id and must be enabled for display, the
        // same requirement as viewing it here. This is checked before any guest account or
        // reservation is created, so a request for any other resource has no effect. An
        // internal resource id from the request is never used.
        $resource = $this->LoadDisplayEnabledResource($this->page->GetReservationResourcePublicId());
        if ($resource == null) {
            $resultCollector->SetSaveSuccessfulMessage(false);
            $resultCollector->SetErrors(['Unauthorized']);
            $this->page->SetReservationSaveResults(false, $resultCollector);
            return;
        }

        $timezone = $this->page->GetTimezone();
        $email = $this->page->GetEmail();

        $reservationDate = Date::Parse($this->page->GetBeginDate(), $timezone)->Format('Y-m-d ');
        $date = DateRange::Create($reservationDate . $this->page->GetBeginTime(), $reservationDate . $this->page->GetEndTime(), $timezone);

        $maxFutureDays = Configuration::Instance()->GetKey(ConfigKeys::PRIVACY_PUBLIC_FUTURE_DAYS, new IntConverter());
        if ($maxFutureDays == 0) {
            $maxFutureDays = 1;
        }
        $maxDate = Date::Now()->ToTimezone($timezone)->AddDays($maxFutureDays + 1)->GetDate();

        if ($date->GetBegin()->GreaterThan($maxDate)) {
            $resultCollector->SetSaveSuccessfulMessage(false);
            $resultCollector->SetErrors(['Unauthorized']);
            $this->page->SetReservationSaveResults(false, $resultCollector);
            return;
        }

        $userSession = $this->guestUserService->CreateOrLoad($email);

        if (!$userSession->IsLoggedIn()) {
            $resultCollector->SetSaveSuccessfulMessage(false);
            $resultCollector->SetErrors([Resources::GetInstance()->GetString('RegisteredAccountRequired')]);
            $this->page->SetReservationSaveResults(false, $resultCollector);
            return;
        }

        // An email identifies the owner; it does not authenticate their admin privileges.
        // Restrict both existing accounts and sessions returned after guest registration.
        $userSession = $userSession->WithoutAdminPrivileges();

        $series = ReservationSeries::Create($userSession->UserId, $resource, Resources::GetInstance()->GetString('AdHocMeeting'), Resources::GetInstance()->GetString('AdHocMeeting'), $date, new RepeatNone(), $userSession);

        $series->AcceptTerms($this->page->GetTermsOfServiceAcknowledgement());

        $series->ChangeAttributeValues(values: $this->attributeService->ApplyEdit(
            category: AttributeCategory::Reservation->value,
            subject: $this->attributeAccess->subject(series: $series),
            access: AttributeViewerAccess::forOwner(),
            stored: $series->AttributeValues(),
            submitted: $this->page->GetAttributeValues(),
        ));

        $success = $this->GetHandler($userSession)->Handle($series, $resultCollector);
        $this->page->SetReservationSaveResults($success, $resultCollector);
    }

    /**
     * Loads the resource to book from the tablet view by its public id. Returns null when the
     * public id is missing or unknown, or the resource is not enabled for display. Enablement
     * is the same test DisplayResource() applies, so only a resource the tablet can show can
     * be booked from it; an internal resource id is never accepted.
     *
     * @param string|null $publicResourceId
     * @return BookableResource|null
     */
    private function LoadDisplayEnabledResource($publicResourceId)
    {
        if (empty($publicResourceId)) {
            return null;
        }

        $resource = $this->resourceRepository->LoadByPublicId($publicResourceId);

        if (empty($resource->GetId()) || !$resource->GetIsCalendarSubscriptionAllowed()) {
            return null;
        }

        return $resource;
    }

    public function Checkin()
    {
        $resultCollector = new ReservationResultCollector();
        $series = $this->reservationRepository->LoadByReferenceNumber($this->page->GetReferenceNumber());

        $userSession = new NullUserSession();
        $handler = $this->GetCheckinHandler($userSession);

        $series->Checkin($userSession);
        $success = $handler->Handle($series, $resultCollector);

        $this->page->SetReservationCheckinResults($success, $resultCollector);
    }

    public function ProcessDataRequest($dataRequest)
    {
        if ($dataRequest == 'display') {
            $resourceId = $this->page->GetPublicResourceId();
            $startDate = $this->page->GetStartDate();
            $this->DisplayResource($resourceId, $startDate);
        }
    }

    protected function LoadValidators($action)
    {
        if ($action == 'reserve') {
            $this->page->RegisterValidator('emailformat', new EmailValidator($this->page->GetEmail()));
            if (!Configuration::Instance()->GetKey(ConfigKeys::TABLET_VIEW_ALLOW_GUEST_RESERVATIONS, new BooleanConverter())) {
                $this->page->RegisterValidator('guestdenied', new RestrictedGuestValidator($this->page->GetEmail(), $this->guestUserService));
            }
        }
    }

    private function GetHandler($userSession)
    {
        if ($this->reservationCreateHandler == null) {
            return ReservationHandler::Create(
                ReservationAction::Create,
                new AddReservationPersistenceService($this->reservationRepository),
                $userSession
            );
        }

        return $this->reservationCreateHandler;
    }

    private function GetCheckinHandler($userSession)
    {
        if ($this->reservationCheckinHandler == null) {
            return ReservationHandler::Create(ReservationAction::Checkin, new UpdateReservationPersistenceService($this->reservationRepository), $userSession);
        }

        return $this->reservationCheckinHandler;
    }

    private function SetTermsOfService()
    {
        $termsOfService = $this->termsOfServiceRepository->Load();
        if ($termsOfService != null && $termsOfService->AppliesToReservation()) {
            $this->page->SetTerms($termsOfService);
        }
    }
}

class ReservationResultCollector implements IReservationSaveResultsView
{
    /**
     * @var string[]
     */
    public $Warnings;

    /**
     * @var bool
     */
    public $Succeeded;

    /**
     * @var string[]
     */
    public $Errors;

    /**
     * @param bool $succeeded
     */
    public function SetSaveSuccessfulMessage($succeeded)
    {
        $this->Succeeded = $succeeded;
    }

    /**
     * @param array|string[] $errors
     */
    public function SetErrors($errors)
    {
        $this->Errors = $errors;
    }

    /**
     * @param array|string[] $warnings
     */
    public function SetWarnings($warnings)
    {
        $this->Warnings = $warnings;
    }

    /**
     * @param array|string[] $messages
     */
    public function SetRetryMessages($messages)
    {
    }

    /**
     * @param bool $canBeRetried
     */
    public function SetCanBeRetried($canBeRetried)
    {
    }

    /**
     * @param ReservationRetryParameter[] $retryParameters
     */
    public function SetRetryParameters($retryParameters)
    {
    }

    /**
     * @return ReservationRetryParameter[]
     */
    public function GetRetryParameters()
    {
        return [];
    }

    /**
     * @param bool $canJoinWaitlist
     */
    public function SetCanJoinWaitList($canJoinWaitlist)
    {
        // no-op
    }
}
