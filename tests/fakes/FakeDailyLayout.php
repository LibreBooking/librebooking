<?php

declare(strict_types=1);

class FakeDailyLayout implements IDailyLayout
{
    public $_Timezone;
    private $_Layouts = [];

    /**
     * @param int $resourceId
     * @return array|IReservationSlot[]
     */
    public function GetLayout(Date $date, $resourceId)
    {
        return $this->_Layouts[$date->GetDate()->Timestamp() . $resourceId];
    }

    /**
     * @return bool
     */
    public function IsDateReservable(Date $date)
    {
        return true;
    }

    /**
     * @return string[]
     */
    public function GetLabels(Date $displayDate)
    {
        return [];
    }

    /**
     * @return mixed
     */
    public function GetPeriods(Date $displayDate)
    {
        // TODO: Implement GetPeriods() method.
    }

    /**
     * @param int $resourceId
     * @return DailyReservationSummary
     */
    public function GetSummary(Date $date, $resourceId)
    {
        throw new LogicException('GetSummary() not implemented in FakeDailyLayout');
    }

    /**
     * @param int $resourceId
     * @param IReservationSlot[] $reservationSlots
     */
    public function _SetLayout(Date $date, $resourceId, $reservationSlots)
    {
        $this->_Layouts[$date->GetDate()->Timestamp() . $resourceId] = $reservationSlots;
    }

    public function Timezone()
    {
        return $this->_Timezone;
    }
}
