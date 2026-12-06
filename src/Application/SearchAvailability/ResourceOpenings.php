<?php

declare(strict_types=1);

namespace LibreBooking\Application\SearchAvailability;

use ResourceDto;

/**
 * The available openings of one resource, grouped by day.
 *
 * Depends on the legacy global ResourceDto class; callers must have loaded it
 * through the legacy include chain.
 */
final class ResourceOpenings
{
    /**
     * @param DayOpenings[] $days
     */
    public function __construct(
        private readonly ResourceDto $resource,
        private readonly array $days,
    ) {
    }

    public function resource(): ResourceDto
    {
        return $this->resource;
    }

    /**
     * @return DayOpenings[]
     */
    public function days(): array
    {
        return $this->days;
    }
}
