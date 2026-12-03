<?php

require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Schedule/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/namespace.php');

class CalendarExportPresenter
{
    /**
     * @var ICalendarExportPage
     */
    private $page;

    /**
     * @var IReservationViewRepository
     */
    private $reservationViewRepository;

    /**
     * @var ICalendarExportValidator
     */
    private $validator;

    private IPrivacyFilter $privacyFilter;

    private IReservationVisibility $reservationVisibility;

    public function __construct(
        ICalendarExportPage $page,
        IReservationViewRepository $reservationViewRepository,
        ICalendarExportValidator $validator,
        IPrivacyFilter $privacyFilter,
        IReservationVisibility $reservationVisibility
    ) {
        $this->page = $page;
        $this->reservationViewRepository = $reservationViewRepository;
        $this->validator = $validator;
        $this->privacyFilter = $privacyFilter;
        $this->reservationVisibility = $reservationVisibility;
    }

    public function PageLoad(UserSession $currentUser)
    {
        if (!$this->validator->IsValid()) {
            return;
        }

        $referenceNumber = $this->page->GetReferenceNumber();

        $reservations = [];
        $res = empty($referenceNumber)
            ? null
            : $this->reservationViewRepository->GetReservationForEditing($referenceNumber);
        // an unknown reference number gives a calendar without an event
        if ($res !== null && !empty($res->ReferenceNumber)) {
            // A user who may not view the reservation gets the time and the
            // resource, as on the reservation page, and nothing else.
            $canView = $this->reservationVisibility->CanView(reservation: $res, user: $currentUser);
            $reservations = [
                new iCalendarReservationView(
                    res: $canView ? ReservationItemView::FromReservationView(r: $res) : $this->PublicItem(reservation: $res),
                    currentUser: $currentUser,
                    privacyFilter: $canView ? $this->privacyFilter : new DenyAllPrivacyFilter()
                ),
            ];
        }

        $this->page->SetReservations($reservations);
    }

    /**
     * Only what the schedule shows to everyone. The event is built from this
     * item, so reminders, people, attributes and whatever an export plugin
     * derives from the reservation cannot reach a user who may not view it.
     */
    private function PublicItem(ReservationView $reservation): ReservationItemView
    {
        $item = new ReservationItemView(
            referenceNumber: $reservation->ReferenceNumber,
            startDate: $reservation->StartDate,
            endDate: $reservation->EndDate,
            resourceName: $reservation->ResourceName,
            resourceId: $reservation->ResourceId,
            scheduleId: $reservation->ScheduleId
        );
        $item->CreatedDate = $reservation->DateCreated;
        $item->DateCreated = $reservation->DateCreated;
        $item->ModifiedDate = $reservation->DateModified;

        return $item;
    }
}
