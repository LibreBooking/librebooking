<?php

declare(strict_types=1);

namespace LibreBooking\Application\SearchAvailability;

use AvailableOpeningView;
use Date;

/**
 * The available openings of one resource on one day, in search order.
 *
 * Depends on legacy global classes (AvailableOpeningView, Date); callers must
 * have loaded them through the legacy include chain.
 */
final class DayOpenings
{
    /**
     * @param AvailableOpeningView[] $openings
     */
    public function __construct(
        private readonly Date $date,
        private readonly array $openings,
    ) {
    }

    /**
     * The start of the day's first opening, in the timezone the openings were grouped in; format it to show the day.
     */
    public function date(): Date
    {
        return $this->date;
    }

    /**
     * @return AvailableOpeningView[]
     */
    public function openings(): array
    {
        return $this->openings;
    }
}
