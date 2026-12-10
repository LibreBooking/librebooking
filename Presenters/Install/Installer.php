<?php

use LibreBooking\Database\SchemaVersionReading;
use LibreBooking\Database\SchemaVersionState;
use LibreBooking\Database\SchemaVersion;

class Installer
{
    private const LOCK_NAME_PREFIX = 'lb_install_';
    private const LOCK_WAIT_SECONDS = 0;
    private const LOCK_ACQUIRED = 1;
    private const HOST_PORT_SEPARATOR = ':';
    private const HOST_SPEC_PARTS = 2;
    private const ALREADY_RUNNING = 'Another installation or upgrade is already running for this database. Nothing was changed.';

    /**
     * A database with tables and no recorded schema version is either an
     * installation that failed or one whose version history was lost. The
     * installer cannot tell which, so the administrator decides.
     */
    private const WITHOUT_A_RECORDED_VERSION = 'The installer cannot tell which of two cases this is. '
        . 'If the tables are left over from a new installation that failed, remove them and run the installation again. '
        . 'If this is an existing installation, keep the database and do not upgrade it with an older release. '
        . 'Check its tables first, then restore the dbversion table from a backup or enter its rows again, and run the upgrade.';

    private string $user;

    private string $password;

    private string $schemaDir;

    /**
     * @param string $user
     * @param string $password
     * @param string|null $schemaDir directory holding the SQL scripts, defaults to database_schema
     */
    public function __construct($user, $password, ?string $schemaDir = null)
    {
        $this->user = (string)$user;
        $this->password = (string)$password;
        $this->schemaDir = $schemaDir ?? ROOT_DIR . 'database_schema';
    }

    /**
     * The name of the server-wide lock that serialises installer runs for a
     * database. MySQL 8.0 rejects lock names longer than 64 characters and a
     * database name alone can be that long, so the name is hashed. Database
     * names can be case-insensitive on the server, so spellings that differ
     * only in case share one lock.
     */
    public static function LockName(string $databaseName): string
    {
        return self::LOCK_NAME_PREFIX . sha1(string: mb_strtolower(string: $databaseName));
    }

    /**
     * Installs into a database that does not exist yet or has no tables.
     * Nothing is changed when the database already contains tables.
     *
     * @return array|InstallationResult[]
     */
    public function InstallFresh(
        bool $should_create_db,
        bool $should_create_user,
        bool $should_create_sample_data,
        bool $should_create_large_sample_data = false,
    ) {
        $config = Configuration::Instance();
        $hostname = (string)$config->GetKey(ConfigKeys::DATABASE_HOSTSPEC);
        $database_name = (string)$config->GetKey(ConfigKeys::DATABASE_NAME);

        // The lock belongs to this connection, so it stays open for the whole run.
        $link = $this->Connect(hostSpec: $hostname, user: $this->user, password: $this->password);
        if ($link === null) {
            $result = new InstallationResult(taskName: "Connecting to $hostname");
            $result->SetConnectionError();
            return [$result];
        }

        try {
            if (!$this->AcquireLock(link: $link, databaseName: $database_name)) {
                return [
                    $this->Failure(
                        taskName: "Starting the installation of $database_name",
                        message: self::ALREADY_RUNNING,
                    ),
                ];
            }

            try {
                return $this->InstallFreshLocked(
                    link: $link,
                    should_create_db: $should_create_db,
                    should_create_user: $should_create_user,
                    should_create_sample_data: $should_create_sample_data,
                    should_create_large_sample_data: $should_create_large_sample_data,
                );
            } finally {
                $this->ReleaseLock(link: $link, databaseName: $database_name);
            }
        } finally {
            mysqli_close(mysql: $link);
        }
    }

    /**
     * @return array|InstallationResult[]
     */
    private function InstallFreshLocked(
        mysqli $link,
        bool $should_create_db,
        bool $should_create_user,
        bool $should_create_sample_data,
        bool $should_create_large_sample_data,
    ) {
        $results = [];
        $config = Configuration::Instance();

        $hostname = (string)$config->GetKey(ConfigKeys::DATABASE_HOSTSPEC);
        $database_name = (string)$config->GetKey(ConfigKeys::DATABASE_NAME);
        $database_user = (string)$config->GetKey(ConfigKeys::DATABASE_USER);
        $database_password = (string)$config->GetKey(ConfigKeys::DATABASE_PASSWORD);
        $timezone = $config->GetKey(ConfigKeys::DEFAULT_TIMEZONE);

        $create_user = new MySqlScript(path: $this->schemaDir . '/create-user.sql');
        $create_user->Replace('librebooking', $database_name);
        $create_user->Replace('lb_user', $database_user);
        $create_user->Replace('localhost', $hostname);
        $create_user->Replace('password', $database_password);

        $populate_sample_data = new MySqlScript(path: $this->schemaDir . '/sample-data-utf8.sql');
        $populate_sample_data->Replace('librebooking', $database_name);

        $populate_large_sample_data = new MySqlScript(path: $this->schemaDir . '/sample-data-large-utf8.sql');
        $populate_large_sample_data->Replace('librebooking', $database_name);

        $create_schema = new MySqlScript(path: $this->schemaDir . '/create-schema.sql');
        $populate_data = new MySqlScript(path: $this->schemaDir . '/create-data.sql');
        $populate_data->Replace('America/New_York', $timezone);

        $databaseResult = $this->PrepareEmptyDatabase(
            link: $link,
            databaseName: $database_name,
            shouldCreate: $should_create_db,
        );
        $results[] = $databaseResult;
        if (!$databaseResult->WasSuccessful()) {
            return $results;
        }

        if ($should_create_user) {
            $userResult = $this->ExecuteScript(
                hostname: $hostname,
                database_name: $database_name,
                db_user: $this->user,
                db_password: $this->password,
                script: $create_user,
            );
            $results[] = $userResult;
            if (!$userResult->WasSuccessful()) {
                return $results;
            }
        }

        // The application account is checked while the database is still
        // empty, so a mistake in config.php can be corrected and the
        // installation simply run again.
        $accountResult = $this->VerifyApplicationAccount(
            hostSpec: $hostname,
            databaseName: $database_name,
            user: $database_user,
            password: $database_password,
        );
        $results[] = $accountResult;
        if (!$accountResult->WasSuccessful()) {
            return $results;
        }

        $schemaResult = $this->ExecuteScript(
            hostname: $hostname,
            database_name: $database_name,
            db_user: $this->user,
            db_password: $this->password,
            script: $create_schema,
        );
        $results[] = $schemaResult;
        if (!$schemaResult->WasSuccessful()) {
            // Nothing else may run against a partly created schema.
            $results[] = $this->InstallationStopped(databaseName: $database_name, cause: 'the tables could not be created');
            return $results;
        }

        // In a transaction, and its last statement records the schema version
        // of the baseline: no version is recorded unless all of it was loaded.
        $dataResult = $this->ExecuteScript(
            hostname: $hostname,
            database_name: $database_name,
            db_user: $this->user,
            db_password: $this->password,
            script: $populate_data,
            inTransaction: true,
        );
        $results[] = $dataResult;
        $sampleDataRequested = $should_create_sample_data || $should_create_large_sample_data;
        if (!$dataResult->WasSuccessful()) {
            // A commit that the server did not confirm may have been kept.
            $baselineRecorded = $this->ReadSchemaVersionOn(link: $link, databaseName: $database_name)->version !== null;
            $results[] = $baselineRecorded
                ? $this->InstallationStoppedAtARecordedVersion(
                    databaseName: $database_name,
                    reason: 'The installation stopped after the initial data: its script reported a failure, but the data was kept.',
                    sampleDataRequested: $sampleDataRequested,
                    problemToCorrect: false,
                )
                : $this->InstallationStopped(databaseName: $database_name, cause: 'the initial data could not be loaded');
            return $results;
        }

        $upgradeResults = $this->UpgradeTheBaseline(
            link: $link,
            databaseName: $database_name,
            sampleDataRequested: $sampleDataRequested,
        );
        $results = array_merge($results, $upgradeResults);
        if (!$this->AllSuccessful(results: $upgradeResults)) {
            return $results;
        }

        // The application is installed at this point. Sample data is an
        // extra: a failure there is reported, but does not fail the install.
        if ($should_create_sample_data || $should_create_large_sample_data) {
            $sampleResult = $this->ExecuteScript(
                hostname: $hostname,
                database_name: $database_name,
                db_user: $this->user,
                db_password: $this->password,
                script: $populate_sample_data,
            );
            $sampleResult->MarkOptional();
            $results[] = $sampleResult;

            if ($should_create_large_sample_data) {
                $results[] = $this->LargeSampleData(
                    hostname: $hostname,
                    databaseName: $database_name,
                    script: $populate_large_sample_data,
                    sampleDataLoaded: $sampleResult->WasSuccessful(),
                );
            }
        }

        return $results;
    }

    /**
     * Applies every upgrade to the baseline that a fresh installation has
     * just created. The initial data recorded the schema version of the
     * baseline and each upgrade records its own, so the newest version is
     * the last thing an installation writes. One that stops here is a
     * database at an older schema version, which the upgrade completes.
     *
     * @return InstallationResult[] ends with the reason when a step failed
     */
    private function UpgradeTheBaseline(mysqli $link, string $databaseName, bool $sampleDataRequested): array
    {
        // Read on the installer's own connection: the credentials in
        // config.php must never decide which upgrade scripts run.
        $baseline = $this->ReadSchemaVersionOn(link: $link, databaseName: $databaseName);
        $baselineVersion = $baseline->upgradableVersion();
        if ($baselineVersion === null) {
            return [
                $baseline->state === SchemaVersionState::Unreadable
                    ? $this->InstallationStoppedAtAnUnreadVersion(
                        databaseName: $databaseName,
                        sampleDataRequested: $sampleDataRequested,
                    )
                    // The upgrade refuses this database, so it is not offered as a way to go on.
                    : $this->InstallationStopped(
                        databaseName: $databaseName,
                        cause: 'the initial data did not record a schema version that this release upgrades from',
                    ),
            ];
        }

        $results = $this->ApplyUpgrades(currentVersion: $baselineVersion);
        if (!$this->AllSuccessful(results: $results)) {
            $results[] = $this->InstallationStoppedAtARecordedVersion(
                databaseName: $databaseName,
                reason: 'The installation stopped at the upgrade script that failed, and nothing was run after it.',
                sampleDataRequested: $sampleDataRequested,
                problemToCorrect: true,
            );
        }

        return $results;
    }

    /**
     * The explanation for an installation that loaded the initial data and
     * then could not read the schema version it records. The upgrade reads
     * the version itself and refuses a database without one, so this makes
     * no claim about what is recorded.
     */
    private function InstallationStoppedAtAnUnreadVersion(string $databaseName, bool $sampleDataRequested): InstallationResult
    {
        return $this->Failure(
            taskName: "Installing into database $databaseName",
            message: 'The installation stopped because the schema version that the initial data records could not be read. '
                . 'No upgrade script was run. The tables and the initial data are in place.'
                . ' Either run the upgrade, which finishes the installation when it can read the schema version,'
                . " or remove the tables in database $databaseName and run the installation again."
                . ($sampleDataRequested ? ' The sample data was not loaded.' : ''),
        );
    }

    /**
     * The explanation for an installation that stopped after the initial
     * data recorded the schema version of the baseline. The database was
     * empty before this installation, so there are two ways to go on:
     * finishing it with the upgrade, or starting again.
     *
     * @param bool $problemToCorrect whether a script failed for a reason that
     *     the upgrade would meet again
     */
    private function InstallationStoppedAtARecordedVersion(
        string $databaseName,
        string $reason,
        bool $sampleDataRequested,
        bool $problemToCorrect,
    ): InstallationResult {
        return $this->Failure(
            taskName: "Installing into database $databaseName",
            message: $reason
                . ' The tables and the initial data are in place, at the schema version that is recorded in the database.'
                . ($problemToCorrect ? ' Either correct the problem and run the upgrade,' : ' Either run the upgrade,')
                . ' which finishes the installation,'
                . " or remove the tables in database $databaseName and run the installation again."
                . ($sampleDataRequested ? ' The sample data was not loaded.' : ''),
        );
    }

    /**
     * The large sample data adds to the sample data, so it only runs when
     * that was loaded.
     */
    private function LargeSampleData(
        string $hostname,
        string $databaseName,
        MySqlScript $script,
        bool $sampleDataLoaded,
    ): InstallationResult {
        if ($sampleDataLoaded) {
            $result = $this->ExecuteScript(
                hostname: $hostname,
                database_name: $databaseName,
                db_user: $this->user,
                db_password: $this->password,
                script: $script,
            );
        } else {
            $result = $this->Failure(
                taskName: $script->Name(),
                message: 'Not run, because the sample data it adds to was not loaded.',
            );
        }
        $result->MarkOptional();

        return $result;
    }

    private function InstallationStopped(string $databaseName, string $cause): InstallationResult
    {
        return $this->Failure(
            taskName: "Installing into database $databaseName",
            message: "The installation stopped because $cause. "
                . "Correct the problem, remove the tables that were created in database $databaseName, and run the installation again.",
        );
    }

    /**
     * @param InstallationResult[] $results
     */
    private function AllSuccessful(array $results): bool
    {
        foreach ($results as $result) {
            if (!$result->WasSuccessful()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Makes sure the target database exists and has no tables. An existing
     * database is never dropped or emptied.
     */
    private function PrepareEmptyDatabase(mysqli $link, string $databaseName, bool $shouldCreate): InstallationResult
    {
        $taskName = "Checking that database $databaseName is empty";
        $escapedName = mysqli_real_escape_string(mysql: $link, string: $databaseName);

        $databaseCount = $this->FetchCount(
            link: $link,
            sql: "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = '$escapedName'",
        );
        if ($databaseCount === null) {
            return $this->QueryFailure(taskName: $taskName, link: $link);
        }

        if ($databaseCount === 0) {
            if (!$shouldCreate) {
                return $this->Failure(
                    taskName: $taskName,
                    message: "Database $databaseName does not exist. Create it first, or select the option to create the database.",
                );
            }

            $createStatement = 'CREATE DATABASE `' . str_replace(search: '`', replace: '``', subject: $databaseName) . '`';
            if (!@mysqli_query(mysql: $link, query: $createStatement)) {
                $result = new InstallationResult(taskName: "Creating database $databaseName");
                $result->SetResult(
                    sqlErrorCode: mysqli_errno(mysql: $link),
                    sqlErrorText: mysqli_error(mysql: $link),
                    sqlStmt: $createStatement,
                );
                return $result;
            }
        }

        $tableCount = $this->FetchCount(
            link: $link,
            sql: "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '$escapedName'",
        );
        if ($tableCount === null) {
            return $this->QueryFailure(taskName: $taskName, link: $link);
        }

        if ($tableCount > 0) {
            return $this->Failure(
                taskName: $taskName,
                message: "Database $databaseName already contains tables, so nothing was changed. "
                    . 'A new installation needs an empty database. '
                    . $this->AdviceForExistingTables(
                        installedSchema: $this->ReadSchemaVersionOn(link: $link, databaseName: $databaseName),
                    ),
            );
        }

        $result = new InstallationResult(taskName: $taskName);
        $result->SetResult(sqlErrorCode: 0, sqlErrorText: null, sqlStmt: null);
        return $result;
    }

    /**
     * What to do with a database that already has tables. A recorded schema
     * version does not tell an installation that just stopped in an upgrade
     * script from one that has been in use, so the upgrade comes first and
     * removing the tables is only for the first of the two.
     */
    private function AdviceForExistingTables(SchemaVersionReading $installedSchema): string
    {
        $runTheUpgrade = 'To update an existing installation, run the upgrade instead.';

        if ($installedSchema->version !== null) {
            return 'This one records schema version ' . SchemaVersion::label(version: $installedSchema->version) . '. '
                . 'To update it, or to finish an installation that stopped in an upgrade script, run the upgrade instead. '
                . 'Remove its tables only if they are left over from an installation that just failed and hold nothing you need.';
        }

        return match ($installedSchema->state) {
            SchemaVersionState::VersionTableMissing,
            SchemaVersionState::VersionTableEmpty => 'This one records no schema version. ' . self::WITHOUT_A_RECORDED_VERSION,
            default => $runTheUpgrade,
        };
    }

    private function VerifyApplicationAccount(
        string $hostSpec,
        string $databaseName,
        string $user,
        string $password,
    ): InstallationResult {
        $taskName = "Connecting to database $databaseName as $user";

        $link = $this->Connect(hostSpec: $hostSpec, user: $user, password: $password);
        $connected = $link !== null && @mysqli_select_db(mysql: $link, database: $databaseName);
        if ($link !== null) {
            mysqli_close(mysql: $link);
        }

        if (!$connected) {
            return $this->Failure(
                taskName: $taskName,
                message: "LibreBooking could not connect to database $databaseName with the database user and password from the config file. "
                    . 'Nothing has been installed. Correct the settings in the config file, or the user in the database, and run the installation again.',
            );
        }

        $result = new InstallationResult(taskName: $taskName);
        $result->SetResult(sqlErrorCode: 0, sqlErrorText: null, sqlStmt: null);
        return $result;
    }

    private function Failure(string $taskName, string $message): InstallationResult
    {
        $result = new InstallationResult(taskName: $taskName);
        $result->SetFailure(message: $message);
        return $result;
    }

    private function QueryFailure(string $taskName, mysqli $link): InstallationResult
    {
        $result = new InstallationResult(taskName: $taskName);
        $result->SetResult(
            sqlErrorCode: mysqli_errno(mysql: $link),
            sqlErrorText: mysqli_error(mysql: $link),
            sqlStmt: null,
        );
        if ($result->WasSuccessful()) {
            $result->SetFailure(message: 'The database could not be inspected.');
        }
        return $result;
    }

    /**
     * @return int|null the single number the query returns, or null when the query failed
     */
    private function FetchCount(mysqli $link, string $sql): ?int
    {
        $queryResult = @mysqli_query(mysql: $link, query: $sql);
        if (!$queryResult instanceof mysqli_result) {
            return null;
        }

        $row = mysqli_fetch_row(result: $queryResult);
        if (!is_array(value: $row) || $row[0] === null) {
            return null;
        }

        return (int)$row[0];
    }

    private function AcquireLock(mysqli $link, string $databaseName): bool
    {
        $acquired = $this->FetchCount(
            link: $link,
            sql: sprintf("SELECT GET_LOCK('%s', %d)", self::LockName(databaseName: $databaseName), self::LOCK_WAIT_SECONDS),
        );

        return $acquired === self::LOCK_ACQUIRED;
    }

    private function ReleaseLock(mysqli $link, string $databaseName): void
    {
        @mysqli_query(
            mysql: $link,
            query: sprintf("SELECT RELEASE_LOCK('%s')", self::LockName(databaseName: $databaseName)),
        );
    }

    /**
     * Connects without selecting a database. The host setting may carry a
     * port ("host:port"), as it may for the application's own connection.
     * Only a single separator is read that way, so that an IPv6 address is
     * passed on unchanged.
     *
     * @param string $hostSpec
     * @param string $user
     * @param string $password
     */
    private function Connect($hostSpec, $user, $password): ?mysqli
    {
        $host = (string)$hostSpec;
        $port = null;
        $parts = explode(separator: self::HOST_PORT_SEPARATOR, string: $host);
        if (count(value: $parts) === self::HOST_SPEC_PARTS) {
            $host = $parts[0];
            $port = (int)$parts[1];
        }

        $link = @mysqli_connect(hostname: $host, username: $user, password: $password, port: $port);

        return $link instanceof mysqli ? $link : null;
    }

    /**
     * Upgrades an installed database. The schema version is read once, with
     * the credentials that also run the scripts, and no script runs unless
     * that read returned a version this release upgrades from.
     *
     * @return array|InstallationResult[]
     */
    public function Upgrade()
    {
        $databaseName = (string)Configuration::Instance()->GetKey(ConfigKeys::DATABASE_NAME);

        // A fresh installation records the schema version of its baseline
        // before it applies the upgrades, so an upgrade could otherwise start
        // on a database that an installation is still working on.
        return $this->WhileHoldingTheLock(
            databaseName: $databaseName,
            run: fn (): array => $this->UpgradeLocked(databaseName: $databaseName),
        );
    }

    /**
     * Runs the given steps while this installer holds the lock of the
     * database, so that no other installation or upgrade works on it at the
     * same time. Nothing runs when the lock cannot be taken.
     *
     * @param callable(): InstallationResult[] $run
     * @return InstallationResult[]
     */
    protected function WhileHoldingTheLock(string $databaseName, callable $run): array
    {
        $hostname = (string)Configuration::Instance()->GetKey(ConfigKeys::DATABASE_HOSTSPEC);

        // The lock belongs to this connection, so it stays open for the whole run.
        $link = $this->Connect(hostSpec: $hostname, user: $this->user, password: $this->password);
        if ($link === null) {
            return [
                $this->UpgradeRefusal(installedSchema: SchemaVersionReading::without(state: SchemaVersionState::Unreadable)),
            ];
        }

        try {
            if (!$this->AcquireLock(link: $link, databaseName: $databaseName)) {
                return [
                    $this->Failure(
                        taskName: "Starting the upgrade of $databaseName",
                        message: self::ALREADY_RUNNING,
                    ),
                ];
            }

            try {
                return $run();
            } finally {
                $this->ReleaseLock(link: $link, databaseName: $databaseName);
            }
        } finally {
            mysqli_close(mysql: $link);
        }
    }

    /**
     * @return InstallationResult[]
     */
    private function UpgradeLocked(string $databaseName): array
    {
        $installedSchema = $this->ReadSchemaVersionWithCredentials(
            user: $this->user,
            password: $this->password,
        );
        $currentVersion = $installedSchema->upgradableVersion();
        if ($currentVersion === null) {
            return [$this->UpgradeRefusal(installedSchema: $installedSchema)];
        }

        $results = $this->ApplyUpgrades(currentVersion: $currentVersion);
        if (!$this->AllSuccessful(results: $results)) {
            $results[] = $this->Failure(
                taskName: "Upgrading database $databaseName",
                message: 'The upgrade stopped at the script that failed, and nothing was run after it. '
                    . 'Correct the problem and run the upgrade again. '
                    . 'It continues from the schema version that is recorded in the database.',
            );
        }

        return $results;
    }

    /**
     * Reads the recorded schema version for display on the install page.
     * The page decides what to offer before any credentials are entered, so
     * this uses the application's own from the config file. The upgrade
     * itself never relies on this read.
     */
    public function ReadSchemaVersionWithConfiguredCredentials(): SchemaVersionReading
    {
        $config = Configuration::Instance();

        return $this->ReadSchemaVersionWithCredentials(
            user: (string)$config->GetKey(ConfigKeys::DATABASE_USER),
            password: (string)$config->GetKey(ConfigKeys::DATABASE_PASSWORD),
        );
    }

    /**
     * Reads the recorded schema version without guessing and without
     * changing anything in the database.
     */
    protected function ReadSchemaVersionWithCredentials(string $user, string $password): SchemaVersionReading
    {
        $config = Configuration::Instance();
        $hostname = (string)$config->GetKey(ConfigKeys::DATABASE_HOSTSPEC);
        $databaseName = (string)$config->GetKey(ConfigKeys::DATABASE_NAME);

        $link = $this->Connect(hostSpec: $hostname, user: $user, password: $password);
        if ($link === null) {
            return SchemaVersionReading::without(state: SchemaVersionState::Unreadable);
        }

        try {
            return $this->ReadSchemaVersionOn(link: $link, databaseName: $databaseName);
        } finally {
            mysqli_close(mysql: $link);
        }
    }

    private function ReadSchemaVersionOn(mysqli $link, string $databaseName): SchemaVersionReading
    {
        $escapedName = mysqli_real_escape_string(mysql: $link, string: $databaseName);
        $tablesInDatabase = "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '$escapedName'";

        $tableCount = $this->FetchCount(link: $link, sql: $tablesInDatabase);
        if ($tableCount === null) {
            return SchemaVersionReading::without(state: SchemaVersionState::Unreadable);
        }
        if ($tableCount === 0) {
            return SchemaVersionReading::without(state: SchemaVersionState::NoTables);
        }

        // Looked up instead of inferred from a failed query, which could have failed for another reason.
        $versionTableCount = $this->FetchCount(link: $link, sql: $tablesInDatabase . " AND TABLE_NAME = 'dbversion'");
        if ($versionTableCount === null) {
            return SchemaVersionReading::without(state: SchemaVersionState::Unreadable);
        }
        if ($versionTableCount === 0) {
            return SchemaVersionReading::without(state: SchemaVersionState::VersionTableMissing);
        }

        $quotedName = '`' . str_replace(search: '`', replace: '``', subject: $databaseName) . '`';
        $queryResult = @mysqli_query(mysql: $link, query: "SELECT MAX(`version_number`) FROM $quotedName.`dbversion`");
        if (!$queryResult instanceof mysqli_result) {
            return SchemaVersionReading::without(state: SchemaVersionState::Unreadable);
        }

        $row = mysqli_fetch_row(result: $queryResult);
        if (!is_array(value: $row)) {
            return SchemaVersionReading::without(state: SchemaVersionState::Unreadable);
        }
        if ($row[0] === null) {
            return SchemaVersionReading::without(state: SchemaVersionState::VersionTableEmpty);
        }

        return SchemaVersionReading::recorded(version: (float)$row[0]);
    }

    private function UpgradeRefusal(SchemaVersionReading $installedSchema): InstallationResult
    {
        $databaseName = (string)Configuration::Instance()->GetKey(ConfigKeys::DATABASE_NAME);
        $minimum = SchemaVersion::MINIMUM_UPGRADABLE;

        $reason = match ($installedSchema->state) {
            SchemaVersionState::Unreadable => "The schema version of database $databaseName could not be read. "
                . 'Check the configured host and the entered username and password.',
            SchemaVersionState::NoTables => "Database $databaseName does not exist or contains no tables. "
                . 'Run the installation instead.',
            SchemaVersionState::VersionTableMissing,
            SchemaVersionState::VersionTableEmpty => "The schema version of database $databaseName cannot be determined, "
                . 'because its dbversion table is missing or empty. ' . self::WITHOUT_A_RECORDED_VERSION,
            SchemaVersionState::Recorded => "Database $databaseName is at schema version {$installedSchema->version}. "
                . "This release upgrades from schema version $minimum or later. "
                . 'Upgrade the database with LibreBooking 8.0 first.',
        };

        return $this->Failure(
            taskName: "Checking the schema version of database $databaseName",
            message: $reason . ' No upgrade was run and nothing was changed.',
        );
    }

    /**
     * Runs every upgrade that is newer than the given version, in ascending
     * order, and stops at the first script that fails. A later version must
     * never be applied, or recorded, on top of one that is incomplete.
     *
     * @return array|InstallationResult[]
     */
    private function ApplyUpgrades(float $currentVersion)
    {
        $results = [];

        $upgradeDir = $this->schemaDir . '/upgrades';
        $upgrades = scandir($upgradeDir);

        usort($upgrades, [$this, 'SortDirectories']);

        foreach ($upgrades as $upgrade) {
            if ($upgrade === '.' || $upgrade === '..' || strpos($upgrade, '.') === 0) {
                continue;
            }

            $upgradeResults = $this->ExecuteUpgrade($upgradeDir, $upgrade, $currentVersion);
            $results = array_merge($results, $upgradeResults);
            if (!$this->AllSuccessful(results: $upgradeResults)) {
                break;
            }
        }

        return $results;
    }

    /**
     * Applies one schema version. Its data script records the version, so it
     * only runs when the schema script succeeded, and it runs in a
     * transaction: the version is recorded with all of the data or not at all.
     *
     * @param string $upgradeDir
     * @param string $versionNumber
     * @param float $currentVersion
     * @return array|InstallationResult[]
     */
    private function ExecuteUpgrade($upgradeDir, $versionNumber, $currentVersion)
    {
        $fullUpgradeDir = "$upgradeDir/$versionNumber";
        if (!is_dir($fullUpgradeDir)) {
            return [new InstallationResultSkipped($versionNumber)];
        }

        if (floatval($versionNumber) <= $currentVersion) {
            return [];
        }

        $config = Configuration::Instance();
        $hostname = (string)$config->GetKey(ConfigKeys::DATABASE_HOSTSPEC);
        $database_name = (string)$config->GetKey(ConfigKeys::DATABASE_NAME);

        $schemaResult = $this->ExecuteScript(
            hostname: $hostname,
            database_name: $database_name,
            db_user: $this->user,
            db_password: $this->password,
            script: new MySqlScript("$fullUpgradeDir/schema.sql"),
        );
        if (!$schemaResult->WasSuccessful()) {
            return [$schemaResult];
        }

        $dataResult = $this->ExecuteScript(
            hostname: $hostname,
            database_name: $database_name,
            db_user: $this->user,
            db_password: $this->password,
            script: new MySqlScript("$fullUpgradeDir/data.sql"),
            inTransaction: true,
        );

        return [$schemaResult, $dataResult];
    }

    private function SortDirectories($dir1, $dir2)
    {
        $d1 = floatval($dir1);
        $d2 = floatval($dir2);

        if ($d1 == $d2) {
            return 0;
        }
        return ($d1 < $d2) ? -1 : 1;
    }

    /**
     * Runs the statements of a script and stops at the first one that fails.
     *
     * @param bool $inTransaction run all statements in one transaction and
     *     keep none of their changes when one fails. Only for scripts without
     *     statements that change the schema, because the server commits
     *     before and after each of those.
     */
    protected function ExecuteScript(
        string $hostname,
        string $database_name,
        string $db_user,
        string $db_password,
        MySqlScript $script,
        bool $inTransaction = false,
    ): InstallationResult {
        $result = new InstallationResult($script->Name());

        // Reported like a failed statement, so that the run stops in the usual way.
        if (!is_file(filename: $script->Name()) || !is_readable(filename: $script->Name())) {
            $result->SetFailure(
                message: 'The script file ' . $script->Name() . ' is missing or cannot be read. No statement was run.',
            );
            return $result;
        }

        $link = $this->Connect(hostSpec: $hostname, user: $db_user, password: $db_password);
        if ($link === null) {
            $result->SetConnectionError();
            return $result;
        }

        try {
            if (!@mysqli_select_db($link, $database_name)) {
                $result->SetAuthenticationError();
                return $result;
            }

            // Checked like a statement: without the transaction every
            // statement would be committed on its own.
            if ($inTransaction && !$this->BeginTransaction(link: $link)) {
                $result->SetFailure(
                    message: 'The transaction for this script could not be started, so none of its statements were run. '
                        . mysqli_error(mysql: $link),
                );
                return $result;
            }

            $this->RunStatements(link: $link, script: $script, result: $result);

            if ($inTransaction) {
                $this->EndTransaction(link: $link, result: $result);
            }

            return $result;
        } finally {
            mysqli_close(mysql: $link);
        }
    }

    private function RunStatements(mysqli $link, MySqlScript $script, InstallationResult $result): void
    {
        $sqlErrorCode = 0;
        $sqlErrorText = null;
        $sqlStmt = null;

        @mysqli_query($link, 'SET foreign_key_checks = 0;');

        $sqlArray = explode(';', $script->GetFullSql());
        foreach ($sqlArray as $stmt) {
            if (strlen($stmt) > 3 && substr(ltrim($stmt), 0, 2) != '/*') {
                $queryResult = @mysqli_query($link, $stmt);
                if (!$queryResult) {
                    $sqlErrorCode = mysqli_errno($link);
                    $sqlErrorText = mysqli_error($link);
                    $sqlStmt = $stmt;
                    break;
                }
            }
        }

        @mysqli_query($link, 'SET foreign_key_checks = 1;');

        $result->SetResult($sqlErrorCode, $sqlErrorText, $sqlStmt);
    }

    /**
     * Keeps the changes of a script when every statement succeeded, and
     * none of them when a statement failed. A commit that fails is a failed
     * script, but its outcome is not known: the server may have committed
     * and the connection failed before its answer arrived.
     */
    private function EndTransaction(mysqli $link, InstallationResult $result): void
    {
        if (!$result->WasSuccessful()) {
            @mysqli_rollback(mysql: $link);
            return;
        }

        if (!$this->CommitTransaction(link: $link)) {
            $result->SetFailure(
                message: 'The server did not confirm the commit of this script, so it is not known whether its changes were kept. '
                    . mysqli_error(mysql: $link),
            );
            @mysqli_rollback(mysql: $link);
        }
    }

    protected function BeginTransaction(mysqli $link): bool
    {
        return @mysqli_begin_transaction(mysql: $link);
    }

    protected function CommitTransaction(mysqli $link): bool
    {
        return @mysqli_commit(mysql: $link);
    }

    public function ClearCachedTemplates()
    {
        try {
            $templateDirectory = ROOT_DIR . 'tpl_c';
            $d = dir($templateDirectory);
            while ($entry = $d->read()) {
                if ($entry != '.' && $entry != '..') {
                    @unlink($templateDirectory . '/' . $entry);
                }
            }
            $d->close();
        } catch (Exception $ex) {
            // eat it and move on
        }
    }
}
