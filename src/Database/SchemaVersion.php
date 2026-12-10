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
     * The oldest schema version the installer upgrades from, and the one a
     * new installation starts from (database_schema/create-schema.sql). It
     * is the schema of Booked Scheduler 2.8.2 and later, and what every
     * LibreBooking release uses or builds on. An older database is upgraded
     * with LibreBooking 8.0 first.
     */
    public const float MINIMUM_UPGRADABLE = 2.8;

    /**
     * The schema version this release needs: the newest directory under
     * database_schema/upgrades/. Change it when adding an upgrade.
     */
    public const float REQUIRED = 4.1;

    /**
     * Whether a database has every schema change this release needs.
     *
     * The comparison is numeric because the dbversion table stores the
     * version as a DOUBLE, where 4.10 is the same number as 4.1.
     *
     * @param float|null $recorded the highest version in the dbversion table, or null when there is none
     */
    public static function isCurrent(?float $recorded): bool
    {
        return $recorded !== null && $recorded >= self::REQUIRED;
    }

    /**
     * The version as the upgrade directories name it: 4.0, not 4.
     */
    public static function label(float $version): string
    {
        $text = (string)$version;

        return str_contains(haystack: $text, needle: '.') ? $text : $text . '.0';
    }
}
