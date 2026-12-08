<?php

declare(strict_types=1);

namespace LibreBooking\Database;

/**
 * What a read of the recorded schema version found.
 */
enum SchemaVersionState
{
    /** The server or the database could not be reached or queried. */
    case Unreadable;

    /** The database does not exist or has no tables. */
    case NoTables;

    /** The database has tables, but no dbversion table. */
    case VersionTableMissing;

    /** The dbversion table has no rows. */
    case VersionTableEmpty;

    /** The dbversion table holds at least one version. */
    case Recorded;
}
