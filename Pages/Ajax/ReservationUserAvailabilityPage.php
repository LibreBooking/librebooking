<?php

require_once(ROOT_DIR . 'Presenters/Reservation/ReservationUserAvailabilityPresenter.php');

interface IReservationUserAvailabilityPage
{
    /**
     * @return int[]
     */
    public function GetResourceIds();

    /**
     * @return int[]
     */
    public function GetInviteeIds();

    /**
     * @return int[]
     */
    public function GetParticipantIds();

    /**
     * @return int
     */
    public function GetScheduleId();

    /**
     * @param DailyLayout $dailyLayout
     * @param BookableResource[] $resources
     * @param UserDto $user
     * @param UserDto[] $participants
     * @param UserDto[] $invitees
     * @param DateRange $dateRange
     */
    public function Bind($dailyLayout, $resources, $user, $participants, $invitees, $dateRange);

    /**
     * @return string
     */
    public function GetStartDate();

    /**
     * @return string
     */
    public function GetStartTime();
    /**
     * @return string
     */
    public function GetEndDate();
    /**
     * @return string
     */
    public function GetEndTime();
}

class ReservationUserAvailabilityPage extends Page implements IReservationUserAvailabilityPage
{
    /**
     * @var ReservationUserAvailabilityPresenter
     */
    private $presenter;

    public function __construct()
    {
        parent::__construct('', 1);
        $this->presenter = new ReservationUserAvailabilityPresenter(
            $this,
            new ReservationViewRepository(),
            new ScheduleRepository(),
            new UserRepository(),
            new ResourceRepository(),
            PluginManager::Instance()->LoadPermission()
        );
    }

    public function PageLoad()
    {
        $this->Set('DisplaySlotFactory', new StaticDisplaySlotFactory());
        $this->presenter->PageLoad($this->server->GetUserSession());
    }

    public function GetResourceIds()
    {
        return $this->GetQuerystringIdList(key: QueryStringKeys::RESOURCE_ID);
    }

    public function GetInviteeIds()
    {
        return $this->GetQuerystringIdList(key: QueryStringKeys::INVITEE_ID);
    }

    public function GetParticipantIds()
    {
        return $this->GetQuerystringIdList(key: QueryStringKeys::PARTICIPANT_ID);
    }

    /**
     * Reads a list of ids from the query string. Values that are not
     * positive integers are dropped: a nested list is not an id, and the
     * repositories treat an id of zero as all users or all resources.
     *
     * @return int[]
     */
    private function GetQuerystringIdList(string $key): array
    {
        return array_values(array_filter(
            array: $this->GetQuerystringIntList(key: $key),
            callback: static fn (int $id): bool => $id > 0
        ));
    }

    public function GetScheduleId()
    {
        return (int)$this->GetQuerystring(QueryStringKeys::SCHEDULE_ID);
    }

    public function Bind($dailyLayout, $resources, $user, $participants, $invitees, $dateRange)
    {
        $this->Set('DailyLayout', $dailyLayout);
        $this->Set('BoundDates', $dateRange->Dates());
        $this->Set('Resources', $resources);
        $this->Set('User', $user);
        $this->Set('Participants', $participants);
        $this->Set('Invitees', $invitees);
        $this->Display('Reservation/availability.tpl');
    }

    public function GetStartDate()
    {
        return $this->GetQuerystring(QueryStringKeys::START_DATE);
    }

    public function GetStartTime()
    {
        return $this->GetQuerystring(QueryStringKeys::START_TIME);
    }

    public function GetEndDate()
    {
        return $this->GetQuerystring(QueryStringKeys::END_DATE);
    }

    public function GetEndTime()
    {
        return $this->GetQuerystring(QueryStringKeys::END_TIME);
    }
}
