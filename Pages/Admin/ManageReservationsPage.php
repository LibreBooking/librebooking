<?php

require_once(ROOT_DIR . 'Pages/IPageable.php');
require_once(ROOT_DIR . 'Pages/Admin/AdminPage.php');
require_once(ROOT_DIR . 'Pages/Ajax/AutoCompletePage.php');
require_once(ROOT_DIR . 'Presenters/Admin/ManageReservationsPresenter.php');

interface IManageReservationsPage extends IPageable, IActionPage
{
    /**
     * @param array|ReservationItemView[] $reservations
     */
    public function BindReservations($reservations);

    /**
     * @param array<array-key, array<int, array{definition: CustomAttribute, value: ?string}>> $attributes
     *        the values each listed row shows the viewer, by the row's key in
     *        the bound reservations, then attribute id
     */
    public function BindAttributesByReservation(array $attributes): void;

    /**
     * @return bool
     */
    public function FilterButtonPressed();

    /**
     * @return string|null
     */
    public function GetStartDate();

    /**
     * @return string|null
     */
    public function GetEndDate();

    public function GetUserId(): ?int;

    /**
     * @return string|null
     */
    public function GetUserName();

    public function GetScheduleId(): ?int;

    public function GetResourceId(): ?int;

    /**
     * @return string|array|null
     */
    public function GetReferenceNumber();

    /**
     * @param Date $date |null
     */
    public function SetStartDate($date);

    /**
     * @param Date $date |null
     * @return void
     */
    public function SetEndDate($date);

    /**
     * @param int $userId
     */
    public function SetUserId($userId);

    /**
     * @param string $userName
     */
    public function SetUserName($userName);

    /**
     * @param int $scheduleId
     */
    public function SetScheduleId($scheduleId);

    /**
     * @param int $resourceId
     */
    public function SetResourceId($resourceId);

    /**
     * @param string $referenceNumber
     */
    public function SetReferenceNumber($referenceNumber);

    /**
     * @param int $statusId
     */
    public function SetResourceStatusFilterId($statusId);

    /**
     * @param int $reasonId
     */
    public function SetResourceStatusReasonFilterId($reasonId);

    /**
     * @param array|Schedule[] $schedules
     */
    public function BindSchedules($schedules);

    /**
     * @param array|BookableResource[] $resources
     */
    public function BindResources($resources);

    /**
     * @return string|null
     */
    public function GetDeleteReferenceNumber();

    /**
     * @return string|null
     */
    public function GetDeleteScope();

    public function GetReservationStatusId(): ?int;

    public function GetResourceStatusFilterId(): ?int;

    public function GetResourceStatusReasonFilterId(): ?int;

    /**
     * @return string|null
     */
    public function GetResourceFilterTitle();

    /**
     * @return string|null
     */
    public function GetResourceFilterDescription();

    /**
     * @param $reservationStatusId int
     */
    public function SetReservationStatusId($reservationStatusId);

    /**
     * @return string|null
     */
    public function GetApproveReferenceNumber();

    public function ShowPage();

    public function ShowCsv();

    /**
     * @return string|null
     */
    public function GetFormat();

    /**
     * @param $attributeList IEntityAttributeList
     */
    public function SetAttributes($attributeList);

    /**
     * @param $statusReasons ResourceStatusReason[]
     */
    public function BindResourceStatuses($statusReasons);

    public function GetResourceStatus(): ?int;

    public function GetResourceStatusReason(): ?int;

    /**
     * @return string|null
     */
    public function GetResourceStatusReferenceNumber();

    /**
     * @return string|null
     */
    public function GetUpdateScope();

    public function GetUpdateResourceId(): ?int;

    public function CanUpdateResourceStatuses(): bool;

    /**
     * @return array<int, string> attribute id => filter value
     */
    public function GetAttributeFilters();

    /**
     * @param list<array{definition: CustomAttribute, value: ?string}> $filters the attributes offered, with the filter values
     */
    public function SetAttributeFilters($filters);

    /**
     * @param CustomAttribute[] $reservationAttributes
     */
    public function SetReservationAttributes($reservationAttributes);

    /**
     * @param ReservationView $reservation
     */
    public function SetReservationJson($reservation);

    public function GetAttributeId(): ?int;

    /**
     * @return string|null
     */
    public function GetAttributeValue();

    /**
     * @param string[] $errors
     */
    public function BindAttributeUpdateErrors($errors);

    /**
     * @return string|array|null
     */
    public function GetValue();

    /**
     * @return string|null
     */
    public function GetName();

    /**
     * @param CustomAttribute[] $attributes
     */
    public function ShowTemplateCSV($attributes);

    /**
     * @return UploadedFile
     */
    public function GetImportFile();

    public function SetImportResult($importResult);

    /**
     * @return int[]
     */
    public function GetDeletedReservationIds(): array;

    /**
     * @return string|null
     */
    public function GetTermsText();

    /**
     * @return string|null
     */
    public function GetTermsUrl();

    /**
     * @return UploadedFile
     */
    public function GetTermsUpload();

    /**
     * @return string|null
     */
    public function GetTermsApplicability();

    /**
     * @return string|null
     */
    public function GetTermsSource();

    /**
     * @param array{text: string, url: string, filename: string, applicability: string}|null $terms null when no terms of service are set
     */
    public function BindTerms($terms);

    /**
     * @param string $title
     */
    public function SetReservationTitle($title);

    /**
     * @param string $description
     */
    public function SetReservationDescription($description);

    /**
     * @return bool
     */
    public function GetMissedCheckin();

    /**
     * @return bool
     */
    public function GetMissedCheckout();

    /**
     * @param bool $missedCheckin
     */
    public function SetMissedCheckin($missedCheckin);

    /**
     * @param bool $missedCheckout
     */
    public function SetMissedCheckout($missedCheckout);
}

class ManageReservationsPage extends ActionPage implements IManageReservationsPage
{
    /**
     * @var ManageReservationsPresenter
     */
    protected $presenter;

    /**
     * @var PageablePage
     * @todo(jlvillal): 2025-07-15: Convert this to `Page` for LibreBooking v4.0.0
     */
    protected $pageablePage;

    public function __construct()
    {
        parent::__construct('ManageReservations', 1);

        $this->presenter = new ManageReservationsPresenter(
            $this,
            new ManageReservationsService(new ReservationViewRepository()),
            new ScheduleRepository(),
            new ResourceRepository(),
            new AttributeService(new AttributeRepository()),
            new UserRepository(),
            new TermsOfServiceRepository()
        );

        /**
         *  @todo(jlvillal): 2025-07-15: Convert this to `Page` for LibreBooking v4.0.0
         */
        $this->pageablePage = new PageablePage($this);

        $this->Set('CreditsEnabled', Configuration::Instance()->GetKey(ConfigKeys::CREDITS_ENABLED, new BooleanConverter()));
        $this->SetCanUpdateResourceStatus(true);
    }

    public function ProcessAction()
    {
        $this->presenter->ProcessAction();
    }

    public function ProcessPageLoad()
    {
        $userTimezone = $this->server->GetUserSession()->Timezone;

        $this->Set('Timezone', $userTimezone);
        $this->Set('CsvExportUrl', ServiceLocator::GetServer()->GetUrl() . '&' . QueryStringKeys::FORMAT . '=csv');
        $this->presenter->PageLoad($userTimezone);
    }

    public function ProcessDataRequest($dataRequest)
    {
        $this->presenter->ProcessDataRequest($dataRequest);
    }

    public function ShowPage()
    {
        $this->Display('Admin/Reservations/manage_reservations.tpl');
    }

    public function ShowCsv()
    {
        $this->DisplayCsv('Admin/Reservations/reservations_csv.tpl', 'reservations.csv');
    }

    public function BindReservations($reservations)
    {
        $this->Set('reservations', $reservations);
    }

    public function BindAttributesByReservation(array $attributes): void
    {
        $this->Set('AttributesByReservation', $attributes);
    }

    public function FilterButtonPressed()
    {
        return count($_GET) > 0;
    }

    public function GetStartDate(): ?string
    {
        return $this->GetQuerystringString(key: QueryStringKeys::START_DATE);
    }

    public function GetEndDate(): ?string
    {
        return $this->GetQuerystringString(key: QueryStringKeys::END_DATE);
    }

    public function SetStartDate($date)
    {
        $this->Set('StartDate', $date);
    }

    public function SetEndDate($date)
    {
        $this->Set('EndDate', $date);
    }

    public function GetUserId(): ?int
    {
        return $this->GetQuerystringInt(key: QueryStringKeys::USER_ID);
    }

    public function GetUserName(): ?string
    {
        return $this->GetQuerystringString(key: QueryStringKeys::USER_NAME);
    }

    public function GetScheduleId(): ?int
    {
        return $this->GetQuerystringInt(key: QueryStringKeys::SCHEDULE_ID);
    }

    public function GetResourceId(): ?int
    {
        return $this->GetQuerystringInt(key: QueryStringKeys::RESOURCE_ID);
    }

    public function SetUserId($userId)
    {
        $this->Set('UserIdFilter', $userId);
    }

    public function SetUserName($userName)
    {
        $this->Set('UserNameFilter', $userName);
    }

    public function SetScheduleId($scheduleId)
    {
        $this->Set('ScheduleId', $scheduleId);
    }

    public function SetResourceId($resourceId)
    {
        $this->Set('ResourceId', $resourceId);
    }

    public function BindSchedules($schedules)
    {
        $this->Set('Schedules', $schedules);
    }

    public function BindResources($resources)
    {
        $this->Set('Resources', $resources);
    }

    public function GetReferenceNumber()
    {
        $rn = $this->GetQuerystring(QueryStringKeys::REFERENCE_NUMBER);

        if (empty($rn)) {
            $rn = $this->GetForm(FormKeys::PK);
        }

        return $rn;
    }

    public function SetReferenceNumber($referenceNumber)
    {
        $this->Set('ReferenceNumber', $referenceNumber);
    }

    public function GetPageNumber()
    {
        return $this->pageablePage->GetPageNumber();
    }

    public function GetPageSize()
    {
        return $this->pageablePage->GetPageSize();
    }

    public function BindPageInfo(PageInfo $pageInfo)
    {
        $this->pageablePage->BindPageInfo($pageInfo);
    }

    public function GetDeleteReferenceNumber(): ?string
    {
        return $this->GetQuerystringString(key: QueryStringKeys::REFERENCE_NUMBER);
    }

    public function GetDeleteScope(): ?string
    {
        return $this->GetFormString(key: FormKeys::SERIES_UPDATE_SCOPE);
    }

    public function GetReservationStatusId(): ?int
    {
        return $this->GetQuerystringInt(key: QueryStringKeys::RESERVATION_STATUS_ID);
    }

    public function SetReservationStatusId($reservationStatusId)
    {
        $this->Set('ReservationStatusId', $reservationStatusId);
    }

    public function GetApproveReferenceNumber(): ?string
    {
        return $this->GetQuerystringString(key: QueryStringKeys::REFERENCE_NUMBER);
    }

    public function GetFormat(): ?string
    {
        return $this->GetQuerystringString(key: QueryStringKeys::FORMAT);
    }

    public function SetAttributes($attributeList)
    {
        $this->Set('AttributeList', $attributeList);
    }

    public function BindResourceStatuses($statusReasons)
    {
        $this->Set('StatusReasons', $statusReasons);
    }

    public function GetResourceStatus(): ?int
    {
        return $this->GetFormInt(key: FormKeys::RESOURCE_STATUS_ID);
    }

    public function GetResourceStatusReason(): ?int
    {
        return $this->GetFormInt(key: FormKeys::RESOURCE_STATUS_REASON_ID);
    }

    public function GetResourceStatusReferenceNumber(): ?string
    {
        return $this->GetFormString(key: FormKeys::REFERENCE_NUMBER);
    }

    public function GetUpdateScope(): ?string
    {
        return $this->GetFormString(key: FormKeys::RESOURCE_STATUS_UPDATE_SCOPE);
    }

    public function GetUpdateResourceId(): ?int
    {
        return $this->GetFormInt(key: FormKeys::RESOURCE_ID);
    }

    public function SetResourceStatusFilterId($statusId)
    {
        $this->Set('ResourceStatusFilterId', $statusId != '' ? intval($statusId) : '');
    }

    public function SetResourceStatusReasonFilterId($reasonId)
    {
        $this->Set('ResourceStatusReasonFilterId', $reasonId != '' ? intval($reasonId) : '');
    }

    public function GetResourceStatusFilterId(): ?int
    {
        return $this->GetQuerystringInt(key: QueryStringKeys::RESERVATION_RESOURCE_STATUS_ID);
    }

    public function GetResourceStatusReasonFilterId(): ?int
    {
        return $this->GetQuerystringInt(key: QueryStringKeys::RESERVATION_RESOURCE_REASON_ID);
    }

    public function GetResourceFilterTitle(): ?string
    {
        return $this->GetQuerystringString(key: QueryStringKeys::RESERVATION_TITLE);
    }

    public function GetResourceFilterDescription(): ?string
    {
        return $this->GetQuerystringString(key: QueryStringKeys::RESERVATION_DESCRIPTION);
    }

    public function SetCanUpdateResourceStatus($canUpdate)
    {
        $this->Set('CanUpdateResourceStatus', $canUpdate);
    }

    public function CanUpdateResourceStatuses(): bool
    {
        return (bool)$this->GetVar('CanUpdateResourceStatus');
    }

    public function GetAttributeFilters()
    {
        return iterator_to_array(iterator: AttributeFormParser::GetAttributeValues(posted: $this->GetQuerystring(FormKeys::ATTRIBUTE_PREFIX)));
    }

    public function SetAttributeFilters($filters)
    {
        $this->Set('AttributeFilters', $filters);
    }

    public function SetReservationAttributes($reservationAttributes)
    {
        $this->Set('ReservationAttributes', $reservationAttributes);
    }

    public function SetReservationJson($reservation)
    {
        $this->SetJson($reservation);
    }

    public function GetAttributeId(): ?int
    {
        return $this->GetFormInt(key: FormKeys::ATTRIBUTE_ID);
    }

    public function GetAttributeValue(): ?string
    {
        return $this->GetFormString(key: FormKeys::ATTRIBUTE_VALUE);
    }

    public function BindAttributeUpdateErrors($errors)
    {
        $this->SetJson(null, $errors);
    }

    public function GetName(): ?string
    {
        return $this->GetFormString(key: FormKeys::NAME);
    }

    public function GetValue()
    {
        return $this->GetForm(FormKeys::VALUE);
    }

    public function ShowTemplateCSV($attributes)
    {
        $this->Set('Attributes', $attributes);
        $this->DisplayCsv('Admin/Reservations/import_reservations_template_csv.tpl', 'reservations.csv');
    }

    public function GetImportFile()
    {
        return $this->server->GetFile(FormKeys::RESERVATION_IMPORT_FILE);
    }

    public function SetImportResult($importResult)
    {
        parent::SetJson($importResult);
    }

    public function GetDeletedReservationIds(): array
    {
        return $this->GetFormIntList(key: FormKeys::RESERVATION_ID);
    }

    public function GetTermsText(): ?string
    {
        return $this->GetFormString(key: FormKeys::TOS_TEXT);
    }

    public function GetTermsUrl(): ?string
    {
        return $this->GetFormString(key: FormKeys::TOS_URL);
    }

    public function GetTermsUpload()
    {
        return $this->GetFile(FormKeys::TOS_UPLOAD);
    }

    public function GetTermsApplicability(): ?string
    {
        return $this->GetFormString(key: FormKeys::TOS_APPLICABILITY);
    }

    public function GetTermsSource(): ?string
    {
        return $this->GetFormString(key: FormKeys::TOS_METHOD);
    }

    public function BindTerms($terms)
    {
        $this->SetJson($terms);
    }

    public function SetReservationTitle($title)
    {
        $this->Set('ReservationTitle', $title);
    }

    public function SetReservationDescription($description)
    {
        $this->Set('ReservationDescription', $description);
    }

    public function GetMissedCheckin()
    {
        return (bool)$this->GetQuerystring(QueryStringKeys::MISSED_CHECKIN);
    }

    public function GetMissedCheckout()
    {
        return (bool)$this->GetQuerystring(QueryStringKeys::MISSED_CHECKOUT);
    }

    public function SetMissedCheckin($missedCheckin)
    {
        $this->Set('MissedCheckin', (bool)$missedCheckin);
    }

    public function SetMissedCheckout($missedCheckout)
    {
        $this->Set('MissedCheckout', (bool)$missedCheckout);
    }
}
