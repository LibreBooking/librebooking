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

    /**
     * @var string
     */
    private $user;

    /**
     * @var string
     */
    private $password;

    private string $schemaDir;

    /**
     * @param string $user
     * @param string $password
     * @param string|null $schemaDir directory holding the SQL scripts, defaults to database_schema
     */
    public function __construct($user, $password, ?string $schemaDir = null)
    {
        $this->user = $user;
        $this->password = $password;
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
                        message: 'Another installation is already running for this database. Nothing was changed.',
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
            $results[] = $this->Failure(
                taskName: "Installing into database $database_name",
                message: 'The installation stopped because the tables could not be created. '
                    . "Correct the problem, remove the tables that were created in database $database_name, and run the installation again.",
            );
            return $results;
        }

        // Read on the installer's own connection: the credentials in
        // config.php must never decide which upgrade scripts run.
        $currentVersion = mysqli_select_db(mysql: $link, database: $database_name)
            ? $this->ReadFreshInstallVersion(link: $link)
            : false;
        $upgradeResults = $this->ApplyUpgrades(currentVersion: $currentVersion);

        $results[] = $this->ExecuteScript($hostname, $database_name, $this->user, $this->password, $populate_data);

        // Large sample data requires the small sample data to be installed first
        if ($should_create_sample_data || $should_create_large_sample_data) {
            $results[] = $this->ExecuteScript($hostname, $database_name, $this->user, $this->password, $populate_sample_data);
        }

        if ($should_create_large_sample_data) {
            $results[] = $this->ExecuteScript($hostname, $database_name, $this->user, $this->password, $populate_large_sample_data);
        }

        $results = array_merge($results, $upgradeResults);
        return $results;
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
                    . 'A new installation needs an empty database. To update an existing installation, run the upgrade instead. '
                    . 'If the tables are left over from an installation that failed, remove them and run the installation again.',
            );
        }

        $result = new InstallationResult(taskName: $taskName);
        $result->SetResult(sqlErrorCode: 0, sqlErrorText: null, sqlStmt: null);
        return $result;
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
        $installedSchema = $this->ReadSchemaVersionWithCredentials(
            user: (string)$this->user,
            password: (string)$this->password,
        );
        $currentVersion = $installedSchema->upgradableVersion();
        if ($currentVersion === null) {
            return [$this->UpgradeRefusal(installedSchema: $installedSchema)];
        }

        return $this->ApplyUpgrades(currentVersion: $currentVersion);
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
                . 'because its dbversion table is missing or empty.',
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
     * Runs every upgrade that is newer than the given version.
     *
     * @return array|InstallationResult[]
     */
    private function ApplyUpgrades(float|string|false $currentVersion)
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
        }

        return $results;
    }

    /**
     * @param string $upgradeDir
     * @param string $versionNumber
     * @param float|string|false $currentVersion
     * @return array|InstallationResult[]
     */
    private function ExecuteUpgrade($upgradeDir, $versionNumber, $currentVersion)
    {
        $results = [];
        $fullUpgradeDir = "$upgradeDir/$versionNumber";
        if (!is_dir($fullUpgradeDir)) {
            $results[] = new InstallationResultSkipped($versionNumber);
        } else {
            $greaterThanCurrent = floatval($versionNumber) > floatval($currentVersion);

            if ($greaterThanCurrent) {
                $config = Configuration::Instance();
                $hostname = $config->GetKey(ConfigKeys::DATABASE_HOSTSPEC);
                $database_name = $config->GetKey(ConfigKeys::DATABASE_NAME);
                $database_user = $this->user;
                $database_password = $this->password;

                $create_schema = new MySqlScript("$fullUpgradeDir/schema.sql");
                $results[] = $this->ExecuteScript($hostname, $database_name, $database_user, $database_password, $create_schema);

                $populate_data = new MySqlScript("$fullUpgradeDir/data.sql");
                $results[] = $this->ExecuteScript($hostname, $database_name, $database_user, $database_password, $populate_data);
            }
        }
        return $results;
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

    protected function ExecuteScript($hostname, $database_name, $db_user, $db_password, MySqlScript $script)
    {
        $result = new InstallationResult($script->Name());

        $sqlErrorCode = 0;
        $sqlErrorText = null;
        $sqlStmt = null;

        $link = $this->Connect(hostSpec: $hostname, user: $db_user, password: $db_password);
        if ($link === null) {
            $result->SetConnectionError();
            return $result;
        }

        $select_db_result = @mysqli_select_db($link, $database_name);
        if (!$select_db_result) {
            $result->SetAuthenticationError();
            return $result;
        }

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

        return $result;
    }

    /**
     * Tells a fresh installation which upgrades its new tables still need,
     * on a connection that has the database selected. The guessed values
     * stand for the two states the create script leaves behind: no dbversion
     * table in a source checkout, an empty one in a release package. Only a
     * fresh installation may rely on them.
     */
    private function ReadFreshInstallVersion(mysqli $link): float|string|false
    {
        $select_table_result = mysqli_query($link, 'select * from layouts');

        if (!$select_table_result) {
            return false;
        }

        $getVersion = 'SELECT * FROM `dbversion` order by version_number desc limit 0,1';
        $result = mysqli_query($link, $getVersion);

        if (!$result) {
            return 2.0;
        }

        if ($row = mysqli_fetch_assoc($result)) {
            return $row['version_number'];
        }

        return 2.8; //returns the current db version being installed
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
