<?php

declare(strict_types=1);

namespace LibreBooking\Database;

/**
 * The database schema versions this release works with. Schema versions are
 * the directory names under database_schema/upgrades/ and are independent of
 * the application version.
 *
 * lib/preflight.php runs without the autoloader, so this class must not
 * depend on any other.
 */
final class SchemaVersion
{
    /**
     * The oldest schema version the installer upgrades from. It is the
     * schema of Booked Scheduler 2.8.2 and later, and what every LibreBooking
     * release uses or builds on. An older database is upgraded with
     * LibreBooking 8.0 first.
     */
    public const float MINIMUM_UPGRADABLE = 2.8;
}
