<?php

declare(strict_types=1);

namespace LibreBooking\Application\SearchAvailability;

use AvailableOpeningView;

/**
 * Groups the openings found by an availability search by resource, then by day,
 * so the results template only has to print them.
 *
 * Depends on the legacy global AvailableOpeningView class; callers must have
 * loaded it through the legacy include chain.
 */
final class AvailableOpeningsGrouper
{
    private const DAY_KEY_FORMAT = 'Y-m-d';

    /**
     * Resources keep the order in which their first opening was found, days and
     * openings keep search order. An opening belongs to the day it starts on in
     * the given timezone, the one the user sees the results in.
     *
     * @param AvailableOpeningView[] $openings
     * @return ResourceOpenings[]
     */
    public static function byResourceAndDay(array $openings, string $timezone): array
    {
        $resources = [];
        $openingsByDay = [];

        foreach ($openings as $opening) {
            $resource = $opening->Resource();
            $resourceId = $resource->GetResourceId();
            $day = $opening->Start()->ToTimezone(timezone: $timezone)->Format(format: self::DAY_KEY_FORMAT);

            $resources[$resourceId] ??= $resource;
            $openingsByDay[$resourceId][$day][] = $opening;
        }

        $grouped = [];
        foreach ($resources as $resourceId => $resource) {
            $days = [];
            foreach ($openingsByDay[$resourceId] as $dayOpenings) {
                $days[] = new DayOpenings(
                    date: $dayOpenings[0]->Start()->ToTimezone(timezone: $timezone),
                    openings: $dayOpenings
                );
            }

            $grouped[] = new ResourceOpenings(resource: $resource, days: $days);
        }

        return $grouped;
    }
}
