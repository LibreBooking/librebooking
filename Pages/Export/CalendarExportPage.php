<?php

require_once(ROOT_DIR . 'Pages/SecurePage.php');
require_once(ROOT_DIR . 'Pages/Export/CalendarExportDisplay.php');
require_once(ROOT_DIR . 'Presenters/CalendarExportPresenter.php');

interface ICalendarExportPage
{
    /**
     * @return string
     */
    public function GetReferenceNumber();

    /**
     * @param array|iCalendarReservationView[] $reservations
     */
    public function SetReservations($reservations);

    /**
     * @return int
     */
    public function GetScheduleId();

    /**
     * @return int
     */
    public function GetResourceId();

    public function GetAccessoryName(): string;
}

class CalendarExportPage extends Page implements ICalendarExportPage
{
    /**
     * @var \CalendarExportPresenter
     */
    private $presenter;

    /**
     * @var array|iCalendarReservationView[]
     */
    private $reservations = [];

    public function __construct()
    {
        $authorization = new ReservationAuthorization(PluginManager::Instance()->LoadAuthorization());
        $this->presenter = new CalendarExportPresenter(
            page: $this,
            reservationViewRepository: new ReservationViewRepository(),
            validator: new NullCalendarExportValidator(),
            privacyFilter: new PrivacyFilter(reservationAuthorization: $authorization),
            reservationVisibility: new ReservationVisibility(reservationAuthorization: $authorization)
        );
        parent::__construct('', 1);
    }

    public function PageLoad()
    {
        $this->presenter->PageLoad(ServiceLocator::GetServer()->GetUserSession());

        header('Content-Type: text/Calendar');
        header('Content-Disposition: inline; filename=calendar.ics');

        $display = new CalendarExportDisplay();
        echo $display->Render($this->reservations);
    }

    public function GetReferenceNumber()
    {
        return $this->GetQuerystring(QueryStringKeys::REFERENCE_NUMBER);
    }

    public function SetReservations($reservations)
    {
        $this->reservations = $reservations;
    }

    public function GetScheduleId()
    {
        return intval($this->GetQuerystring(QueryStringKeys::SCHEDULE_ID));
    }

    public function GetResourceId()
    {
        return intval($this->GetQuerystring(QueryStringKeys::RESOURCE_ID));
    }

    public function GetAccessoryName(): string
    {
        return strval($this->GetQuerystring(QueryStringKeys::ACCESSORY_NAME));
    }
}

class NullCalendarExportValidator implements ICalendarExportValidator
{
    public function IsValid()
    {
        return true;
    }
}
