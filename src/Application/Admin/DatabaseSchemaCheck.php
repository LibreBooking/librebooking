<?php

declare(strict_types=1);

namespace LibreBooking\Application\Admin;

use ColumnNames;
use Exception;
use GetVersionCommand;
use Database;
use LibreBooking\Database\SchemaVersion;

/**
 * Finds a database that has not been upgraded to the schema this release
 * needs, for example after the files of a new release were copied without
 * running the upgrade.
 */
class DatabaseSchemaCheck implements AdminCheck
{
    public function __construct(private readonly Database $database)
    {
    }

    public function warnings(): array
    {
        try {
            $reader = $this->database->Query(new GetVersionCommand());
            $row = $reader->GetRow();
            $reader->Free();
        } catch (Exception) {
            // A missing dbversion table: the installer page explains what to do.
            return [];
        }

        // An empty dbversion table records no version, so it is not current either.
        if ($row && SchemaVersion::isCurrent(recorded: (float)$row[ColumnNames::VERSION_NUMBER])) {
            return [];
        }

        return [new AdminWarning(messageKey: 'DatabaseUpgradePendingWarning', linkPath: 'install/', linkKey: 'DatabaseUpgradeLink')];
    }
}
