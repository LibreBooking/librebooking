<?php

declare(strict_types=1);

use LibreBooking\Database\SchemaVersion;
use PHPUnit\Framework\Attributes\DataProvider;

require_once(__DIR__ . '/DatabaseTestCase.php');
require_once(__DIR__ . '/InstallerThatRunsSingleScripts.php');
require_once(ROOT_DIR . 'Presenters/Install/Installer.php');
require_once(ROOT_DIR . 'Presenters/Install/MySqlScript.php');
require_once(ROOT_DIR . 'Presenters/Install/InstallationResult.php');

/**
 * Runs the real web installer against a real database.
 *
 * Fresh installs go into a second test database (LB_TEST_INSTALL_DB_NAME,
 * default librebooking_install_test), which these tests drop and recreate, so
 * the database loaded by tests/Integration/setup-test-database.sh is never
 * emptied. The test user needs full rights on that second database as well.
 */
class InstallerDatabaseTest extends DatabaseTestCase
{
    private const DEFAULT_INSTALL_DB_NAME = 'librebooking_install_test';
    private const REQUIRED_NAME_SUFFIX = '_test';
    private const SAFE_NAME_PATTERN = '/^[A-Za-z0-9_]+$/D';
    private const ACCESS_DENIED_TO_DATABASE = 1044;
    private const VERSION_BELOW_MINIMUM = '2.7';
    private const FIRST_UPGRADE = '2.9';
    private const SECOND_UPGRADE = '3.0';
    private const UPGRADE_BEFORE_THE_PAYMENT_REPAIR = '4.0';
    private const PAYMENT_REPAIR_UPGRADE = '4.1';
    private const OLD_PAYMENT_KEY = '`payment_configuration_id` TINYINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    private const PAYMENT_COLUMNS = '`credit_cost` DECIMAL(7, 2) UNSIGNED NOT NULL, `credit_currency` VARCHAR(10) NOT NULL';
    private const CREDIT_COUNT_WITHOUT_ITS_KEY = '`credit_count` INT UNSIGNED NOT NULL DEFAULT 1 CHECK (`credit_count` > 0)';
    private const NOT_SQL = 'THIS IS NOT SQL;';
    private const BOOKED_2_8_2_SCRIPTS = __DIR__ . '/fixtures/booked-2.8.2';
    private const BOOKED_2_8_2_VERSIONS = [2.1, 2.2, 2.3, 2.4, 2.5, 2.6, 2.7, 2.8];
    private const FIXTURE_ATTRIBUTE_LABEL = 'Kept by the upgrade';
    private const PARTIAL_TABLE = 'partly_installed';
    private const STAGING_SUFFIX_BYTES = 8;
    private const STAGING_DIRECTORY_MODE = 0777;
    private const UPGRADE_FILES = ['schema.sql', 'data.sql'];
    private const BASELINE_FILES = [
        'create-schema.sql',
        'create-data.sql',
        'create-user.sql',
        'sample-data-utf8.sql',
        'sample-data-large-utf8.sql',
    ];

    private string $installDbName;
    private ?mysqli $admin = null;
    private ?string $stagedSchemaDir = null;
    private bool $usesInstallDatabase = false;

    public function setUp(): void
    {
        parent::setUp();

        $this->usesInstallDatabase = false;

        $this->installDbName = getenv(name: 'LB_TEST_INSTALL_DB_NAME') ?: self::DEFAULT_INSTALL_DB_NAME;
        $hasTestSuffix = str_ends_with(haystack: $this->installDbName, needle: self::REQUIRED_NAME_SUFFIX);
        $hasSafeCharacters = preg_match(pattern: self::SAFE_NAME_PATTERN, subject: $this->installDbName) === 1;
        // Database names can be case-insensitive, so a name that differs only
        // in case may be the same database.
        $isSharedDatabase = strcasecmp(string1: $this->installDbName, string2: $this->dbName) === 0;
        if (!$hasTestSuffix || !$hasSafeCharacters || $isSharedDatabase) {
            $this->fail(sprintf(
                'Refusing to use install database "%s": the name must contain only letters, digits and'
                . ' underscores, end in "%s" and differ from "%s", ignoring case.',
                $this->installDbName,
                self::REQUIRED_NAME_SUFFIX,
                $this->dbName
            ));
        }

        // The application turns mysqli exceptions off (Configuration::CheckEnableDebug()),
        // and the installer relies on failed calls returning false.
        mysqli_report(flags: MYSQLI_REPORT_OFF);

        $admin = mysqli_connect(
            hostname: $this->dbHost,
            username: $this->dbUser,
            password: $this->dbPassword,
            port: (int)$this->dbPort,
        );
        $this->assertInstanceOf(mysqli::class, $admin, 'Could not connect to the test database server');
        $this->admin = $admin;
    }

    public function tearDown(): void
    {
        if ($this->admin !== null) {
            if ($this->usesInstallDatabase) {
                mysqli_query(mysql: $this->admin, query: 'DROP DATABASE IF EXISTS `' . $this->installDbName . '`');
            }
            mysqli_close(mysql: $this->admin);
            $this->admin = null;
        }
        if ($this->stagedSchemaDir !== null) {
            $this->removeDirectory(dir: $this->stagedSchemaDir);
            $this->stagedSchemaDir = null;
        }

        mysqli_report(flags: MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        parent::tearDown();
    }

    public function testFreshInstallIsRefusedForAPopulatedDatabase(): void
    {
        $this->requireLoadedSchema();
        $this->configureInstaller(databaseName: $this->dbName);
        $rowsBefore = $this->tableRowCounts(databaseName: $this->dbName);

        $results = $this->installer()->InstallFresh(
            should_create_db: true,
            should_create_user: false,
            should_create_sample_data: true,
        );

        $this->assertCount(1, $results, 'Nothing may run after the refusal');
        $this->assertFalse($results[0]->WasSuccessful());
        $this->assertStringContainsString('already contains tables', (string)$results[0]->sqlErrorText);
        $this->assertSame($rowsBefore, $this->tableRowCounts(databaseName: $this->dbName));
    }

    public function testFreshInstallIsRefusedWhileAnotherInstallerRunHoldsTheLock(): void
    {
        $this->dropInstallDatabase();
        $this->configureInstaller(databaseName: $this->installDbName);

        // A lock is re-entrant on its own connection, so the competing run needs its own.
        $lockName = Installer::LockName(databaseName: $this->installDbName);
        $this->assertSame('1', $this->scalar(sql: "SELECT GET_LOCK('$lockName', 0)"));

        try {
            $results = $this->installer()->InstallFresh(
                should_create_db: true,
                should_create_user: false,
                should_create_sample_data: false,
            );
        } finally {
            $this->scalar(sql: "SELECT RELEASE_LOCK('$lockName')");
        }

        $this->assertCount(1, $results);
        $this->assertFalse($results[0]->WasSuccessful());
        $this->assertStringContainsString('already running', (string)$results[0]->sqlErrorText);
        $this->assertFalse($this->installDatabaseExists(), 'The blocked run must not create the database');
    }

    public function testFreshInstallCreatesAMissingDatabase(): void
    {
        $this->dropInstallDatabase();
        $this->configureInstaller(databaseName: $this->installDbName);

        $results = $this->installer()->InstallFresh(
            should_create_db: true,
            should_create_user: false,
            should_create_sample_data: false,
        );

        $this->assertAllSuccessful(results: $results);
        $this->assertInstalledAtNewestVersion();
    }

    public function testFreshInstallNeedsTheCreateOptionForAMissingDatabase(): void
    {
        $this->dropInstallDatabase();
        $this->configureInstaller(databaseName: $this->installDbName);

        $results = $this->installer()->InstallFresh(
            should_create_db: false,
            should_create_user: false,
            should_create_sample_data: false,
        );

        $this->assertCount(1, $results);
        $this->assertFalse($results[0]->WasSuccessful());
        $this->assertFalse($this->installDatabaseExists());
    }

    public function testFreshInstallIntoAnExistingEmptyDatabaseWithoutTheCreateOption(): void
    {
        $this->createEmptyInstallDatabase();
        $this->configureInstaller(databaseName: $this->installDbName);

        $results = $this->installer()->InstallFresh(
            should_create_db: false,
            should_create_user: false,
            should_create_sample_data: false,
        );

        $this->assertAllSuccessful(results: $results);
        $this->assertInstalledAtNewestVersion();
    }

    public function testFreshInstallStopsBeforeCreatingTablesWhenTheApplicationAccountCannotConnect(): void
    {
        $this->dropInstallDatabase();
        $this->configureInstaller(databaseName: $this->installDbName, applicationPassword: $this->dbPassword . '-wrong');

        $results = $this->installer()->InstallFresh(
            should_create_db: true,
            should_create_user: false,
            should_create_sample_data: false,
        );

        $last = end(array: $results);
        $this->assertInstanceOf(InstallationResult::class, $last);
        $this->assertFalse($last->WasSuccessful());
        $this->assertStringContainsString('config file', (string)$last->sqlErrorText);
        $this->assertSame([], $this->tableRowCounts(databaseName: $this->installDbName), 'No table may exist yet');
    }

    public function testFreshInstallStopsWhenTheTablesCannotBeCreated(): void
    {
        $this->dropInstallDatabase();
        $this->configureInstaller(databaseName: $this->installDbName);
        $schemaDir = $this->stageSchemaCopy();
        file_put_contents(
            filename: $schemaDir . '/create-schema.sql',
            data: 'CREATE TABLE `' . self::PARTIAL_TABLE . '` (`id` INT); THIS IS NOT SQL;',
        );

        $results = $this->installer(schemaDir: $schemaDir)->InstallFresh(
            should_create_db: true,
            should_create_user: false,
            should_create_sample_data: true,
        );

        $last = end(array: $results);
        $this->assertInstanceOf(InstallationResult::class, $last);
        $this->assertFalse($last->WasSuccessful());
        $this->assertStringContainsString('tables could not be created', (string)$last->sqlErrorText);
        $this->assertSame(
            [self::PARTIAL_TABLE],
            $this->tableNames(databaseName: $this->installDbName),
            'No upgrade or data script may run after the failure'
        );
        $this->assertInstallingAgainAdvises(
            advice: 'remove them and run the installation again',
            notAdvice: 'Remove its tables only if',
        );
    }

    /**
     * Submits the installation again, as reloading the result page does, and
     * checks what the refusal tells the administrator to do with the tables.
     */
    private function assertInstallingAgainAdvises(string $advice, string $notAdvice): void
    {
        $results = $this->installer()->InstallFresh(
            should_create_db: true,
            should_create_user: false,
            should_create_sample_data: false,
        );

        $this->assertCount(1, $results, 'Nothing may run after the refusal');
        $refusal = (string)$results[0]->sqlErrorText;
        $this->assertStringContainsString('already contains tables', $refusal);
        $this->assertStringContainsString($advice, $refusal);
        $this->assertStringNotContainsString($notAdvice, $refusal);
    }

    public function testUpgradeIsRefusedAndChangesNothingWithoutAnUpgradableVersion(): void
    {
        $this->installIntoTheInstallDatabase();
        $versionTable = '`' . $this->installDbName . '`.`dbversion`';

        $this->assertUpgradeRefused(
            installer: new Installer(user: $this->dbUser, password: $this->dbPassword . '-wrong'),
            reason: 'could not be read',
        );

        $this->execute(sql: "DELETE FROM $versionTable");
        $this->assertUpgradeRefused(installer: $this->installer(), reason: 'cannot be determined');
        $this->assertUpgradeRefused(installer: $this->installer(), reason: 'existing installation, keep the database');

        $this->execute(sql: sprintf('INSERT INTO %s (`version_number`) VALUES (%s)', $versionTable, self::VERSION_BELOW_MINIMUM));
        $this->assertUpgradeRefused(installer: $this->installer(), reason: 'schema version ' . self::VERSION_BELOW_MINIMUM);

        $this->execute(sql: "DROP TABLE $versionTable");
        $this->assertUpgradeRefused(installer: $this->installer(), reason: 'cannot be determined');
    }

    /**
     * A fresh installation records the schema version of its baseline before
     * it applies the upgrades, so an upgrade must wait for it to finish.
     */
    public function testUpgradeIsRefusedWhileAnotherInstallerRunHoldsTheLock(): void
    {
        $this->installAtTheMinimumVersion();

        // A lock is re-entrant on its own connection, so the competing run needs its own.
        $lockName = Installer::LockName(databaseName: $this->installDbName);
        $this->assertSame('1', $this->scalar(sql: "SELECT GET_LOCK('$lockName', 0)"));

        try {
            $results = $this->installer()->Upgrade();
        } finally {
            $this->scalar(sql: "SELECT RELEASE_LOCK('$lockName')");
        }

        $this->assertCount(1, $results, 'Nothing may run without the lock');
        $this->assertFalse($results[0]->WasSuccessful());
        $this->assertStringContainsString('already running', (string)$results[0]->sqlErrorText);
        $this->assertSame(SchemaVersion::MINIMUM_UPGRADABLE, $this->newestRecordedVersion());
    }

    public function testUpgradeIsRefusedForADatabaseWithoutTables(): void
    {
        $this->createEmptyInstallDatabase();
        $this->configureInstaller(databaseName: $this->installDbName);

        $this->assertUpgradeRefused(installer: $this->installer(), reason: 'contains no tables');
    }

    public function testUpgradeFromTheMinimumVersionAppliesEveryNewerVersion(): void
    {
        $this->installAtTheMinimumVersion();
        $schema = $this->tableDefinitions(databaseName: $this->installDbName);
        $rows = $this->tableRowCounts(databaseName: $this->installDbName);

        $results = $this->installer()->Upgrade();

        $this->assertAllSuccessful(results: $results);
        $this->assertInstalledAtNewestVersion();
        $this->assertSame($schema, $this->tableDefinitions(databaseName: $this->installDbName));
        // The version rows are checked above; they are the only rows an upgrade that is applied again may add.
        $rowsAfter = $this->tableRowCounts(databaseName: $this->installDbName);
        unset($rows['dbversion'], $rowsAfter['dbversion']);
        $this->assertSame($rows, $rowsAfter);
    }

    public function testUpgradeStopsAtAFailedSchemaScript(): void
    {
        $this->installAtTheMinimumVersion();
        $schemaDir = $this->stageSchemaCopy();
        file_put_contents(filename: $schemaDir . '/upgrades/' . self::SECOND_UPGRADE . '/schema.sql', data: self::NOT_SQL);

        $results = $this->installer(schemaDir: $schemaDir)->Upgrade();

        $this->assertStoppedAtTheFailedScript(results: $results, script: self::SECOND_UPGRADE . '/schema.sql');
        $this->assertSame(
            (float)self::FIRST_UPGRADE,
            $this->newestRecordedVersion(),
            'Neither the failed version nor a later one may be recorded'
        );
    }

    public function testADataScriptThatFailsAfterItsVersionInsertRecordsNoVersion(): void
    {
        $this->installAtTheMinimumVersion();
        $schemaDir = $this->stageSchemaCopy();
        file_put_contents(
            filename: $schemaDir . '/upgrades/' . self::FIRST_UPGRADE . '/data.sql',
            data: "\n" . self::NOT_SQL,
            flags: FILE_APPEND,
        );

        $results = $this->installer(schemaDir: $schemaDir)->Upgrade();

        $this->assertStoppedAtTheFailedScript(results: $results, script: self::FIRST_UPGRADE . '/data.sql');
        $this->assertSame(SchemaVersion::MINIMUM_UPGRADABLE, $this->newestRecordedVersion());
    }

    public function testADataScriptRunsNoStatementWhenItsTransactionCannotStart(): void
    {
        $this->installAtTheMinimumVersion();
        $installer = new InstallerWithBrokenTransactions(
            user: $this->dbUser,
            password: $this->dbPassword,
            transactionStarts: false,
            transactionCommits: true,
        );

        $results = $installer->Upgrade();

        $this->assertStoppedAtTheFailedScript(results: $results, script: self::FIRST_UPGRADE . '/data.sql');
        $this->assertStringContainsString('could not be started', $this->textOfFailedScript(results: $results));
        $this->assertSame(SchemaVersion::MINIMUM_UPGRADABLE, $this->newestRecordedVersion());
    }

    public function testADataScriptThatCannotBeCommittedIsAFailure(): void
    {
        $this->installAtTheMinimumVersion();
        $installer = new InstallerWithBrokenTransactions(
            user: $this->dbUser,
            password: $this->dbPassword,
            transactionStarts: true,
            transactionCommits: false,
        );

        $results = $installer->Upgrade();

        $this->assertStoppedAtTheFailedScript(results: $results, script: self::FIRST_UPGRADE . '/data.sql');
        $this->assertStringContainsString('did not confirm the commit', $this->textOfFailedScript(results: $results));
        $this->assertSame(SchemaVersion::MINIMUM_UPGRADABLE, $this->newestRecordedVersion());
    }

    /**
     * An installation that stops in an upgrade script is a database at an
     * older schema version, and the upgrade finishes it.
     */
    public function testFreshInstallStopsAtAFailedUpgradeScriptAndTheUpgradeFinishesIt(): void
    {
        $this->dropInstallDatabase();
        $this->configureInstaller(databaseName: $this->installDbName);
        $schemaDir = $this->stageSchemaCopy();
        $failingScript = '/upgrades/' . self::SECOND_UPGRADE . '/schema.sql';
        file_put_contents(filename: $schemaDir . $failingScript, data: self::NOT_SQL);

        $results = $this->installer(schemaDir: $schemaDir)->InstallFresh(
            should_create_db: true,
            should_create_user: false,
            should_create_sample_data: true,
        );

        $this->assertInstallationStopped(results: $results, cause: 'Either correct the problem and run the upgrade');
        $this->assertStringContainsString('sample data was not loaded', (string)end(array: $results)->sqlErrorText);
        $this->assertStringContainsString(
            'or remove the tables in database ' . $this->installDbName . ' and run the installation again',
            (string)end(array: $results)->sqlErrorText,
            'Starting again is the other way to go on'
        );
        $this->assertSame(
            (float)self::FIRST_UPGRADE,
            $this->newestRecordedVersion(),
            'The last version that was applied completely must be recorded'
        );
        $rows = $this->tableRowCounts(databaseName: $this->installDbName);
        $this->assertGreaterThan(0, $rows['user_statuses'], 'The initial data must be loaded before the upgrades');
        $this->assertSame(0, $rows['users'], 'The sample data must not be loaded');

        $this->assertInstallingAgainAdvises(
            advice: 'Remove its tables only if they are left over from an installation that just failed',
            notAdvice: 'remove them and run the installation again',
        );

        copy(from: ROOT_DIR . 'database_schema' . $failingScript, to: $schemaDir . $failingScript);
        $results = $this->installer(schemaDir: $schemaDir)->Upgrade();

        $this->assertAllSuccessful(results: $results);
        $this->assertInstalledAtNewestVersion();
    }

    /**
     * The initial data records the schema version with its last statement.
     */
    public function testFreshInstallStopsAndKeepsNoInitialDataWhenItCannotBeLoaded(): void
    {
        $this->dropInstallDatabase();
        $this->configureInstaller(databaseName: $this->installDbName);
        $schemaDir = $this->stageSchemaCopy();
        file_put_contents(filename: $schemaDir . '/create-data.sql', data: "\n" . self::NOT_SQL, flags: FILE_APPEND);

        $results = $this->installer(schemaDir: $schemaDir)->InstallFresh(
            should_create_db: true,
            should_create_user: false,
            should_create_sample_data: true,
        );

        $this->assertInstallationStopped(results: $results, cause: 'the initial data could not be loaded');
        $rows = $this->tableRowCounts(databaseName: $this->installDbName);
        $this->assertSame(0, $rows['user_statuses'], 'Rows inserted before the failure must be rolled back');
        $this->assertSame(0, $rows['users'], 'The sample data must not be loaded');
        $this->assertNoVersionIsRecordedAndTheUpgradeIsRefused();
    }

    /**
     * The upgrade refuses a database without a recorded version, so the
     * installation must not offer it as a way to go on.
     */
    public function testFreshInstallStopsWithoutOfferingTheUpgradeWhenTheInitialDataRecordsNoVersion(): void
    {
        $this->dropInstallDatabase();
        $this->configureInstaller(databaseName: $this->installDbName);
        $schemaDir = $this->stageSchemaCopy();
        $dataScript = $schemaDir . '/create-data.sql';
        $withoutTheVersion = preg_replace(
            pattern: '/^insert into `dbversion`.*$/mi',
            replacement: '',
            subject: (string)file_get_contents(filename: $dataScript),
            count: $removed,
        );
        $this->assertSame(1, $removed, 'The initial data script must record its schema version');
        file_put_contents(filename: $dataScript, data: $withoutTheVersion);

        $results = $this->installer(schemaDir: $schemaDir)->InstallFresh(
            should_create_db: true,
            should_create_user: false,
            should_create_sample_data: true,
        );

        $failed = $this->failedResults(results: $results);
        $this->assertCount(1, $failed, 'Every script succeeded; only the explanation is a failure');
        $this->assertSame($failed[0], end(array: $results), 'Nothing may run after the installation stopped');
        $explanation = (string)$failed[0]->sqlErrorText;
        $this->assertStringContainsString('did not record a schema version', $explanation);
        $this->assertStringContainsString('remove the tables', $explanation);
        $this->assertStringNotContainsString('run the upgrade', $explanation);
        $this->assertSame(0, $this->tableRowCounts(databaseName: $this->installDbName)['users'], 'The sample data must not be loaded');
        $this->assertNoVersionIsRecordedAndTheUpgradeIsRefused();
    }

    public function testFreshInstallStopsWhenTheInitialDataScriptIsMissing(): void
    {
        $this->dropInstallDatabase();
        $this->configureInstaller(databaseName: $this->installDbName);
        $schemaDir = $this->stageSchemaCopy();
        unlink(filename: $schemaDir . '/create-data.sql');

        $results = $this->installer(schemaDir: $schemaDir)->InstallFresh(
            should_create_db: true,
            should_create_user: false,
            should_create_sample_data: false,
        );

        $this->assertInstallationStopped(results: $results, cause: 'the initial data could not be loaded');
        $this->assertStringContainsString(
            $schemaDir . '/create-data.sql is missing or cannot be read',
            $this->textOfFailedScript(results: $results)
        );
        $this->assertNoVersionIsRecordedAndTheUpgradeIsRefused();
    }

    /**
     * The server can keep the initial data and the connection can fail
     * before its answer arrives. The data script is then reported as failed
     * although the database records the schema version of the baseline.
     */
    public function testFreshInstallOffersTheUpgradeWhenTheInitialDataWasKeptWithoutConfirmation(): void
    {
        $this->dropInstallDatabase();
        $this->configureInstaller(databaseName: $this->installDbName);
        $installer = new InstallerWhoseCommitIsNotConfirmed(user: $this->dbUser, password: $this->dbPassword);

        $results = $installer->InstallFresh(
            should_create_db: true,
            should_create_user: false,
            should_create_sample_data: false,
        );

        $this->assertInstallationStopped(results: $results, cause: 'the data was kept');
        $explanation = (string)end(array: $results)->sqlErrorText;
        $this->assertStringContainsString('Either run the upgrade, which finishes the installation', $explanation);
        $this->assertStringContainsString('and run the installation again', $explanation);
        $this->assertSame(SchemaVersion::MINIMUM_UPGRADABLE, $this->newestRecordedVersion());

        $results = $this->installer()->Upgrade();

        $this->assertAllSuccessful(results: $results);
        $this->assertInstalledAtNewestVersion();
    }

    private function assertNoVersionIsRecordedAndTheUpgradeIsRefused(): void
    {
        $this->assertSame(
            0,
            $this->tableRowCounts(databaseName: $this->installDbName)['dbversion'],
            'An unfinished installation must not record a schema version'
        );
        $this->assertUpgradeRefused(installer: $this->installer(), reason: 'cannot be determined');
    }

    public function testFreshInstallSucceedsWhenOnlyTheSampleDataFails(): void
    {
        $this->dropInstallDatabase();
        $this->configureInstaller(databaseName: $this->installDbName);
        $schemaDir = $this->stageSchemaCopy();
        file_put_contents(filename: $schemaDir . '/sample-data-utf8.sql', data: self::NOT_SQL);

        $results = $this->installer(schemaDir: $schemaDir)->InstallFresh(
            should_create_db: true,
            should_create_user: false,
            should_create_sample_data: true,
            should_create_large_sample_data: true,
        );

        $failed = $this->failedResults(results: $results);
        $this->assertCount(2, $failed, 'The sample data and the large sample data that depends on it');
        foreach ($failed as $result) {
            $this->assertTrue($result->IsOptional(), $result->taskName . ' must not fail the installation');
        }
        $this->assertStringContainsString('sample-data-large-utf8.sql', (string)$failed[1]->taskName);
        $this->assertStringContainsString('Not run', (string)$failed[1]->sqlErrorText);
        $this->assertInstalledAtNewestVersion();
        $this->assertGreaterThan(0, $this->tableRowCounts(databaseName: $this->installDbName)['user_statuses']);
    }

    /**
     * Upgrades a database as Booked Scheduler 2.8.2 created it. The fixture
     * holds the scripts of that release. They are the ones LibreBooking had
     * until schema 2.8 became the baseline, except for the 2.8 schema script,
     * which was edited in November 2022 and is as tag 2.8.2 has it.
     */
    public function testUpgradesADatabaseCreatedByBookedScheduler282(): void
    {
        $this->installBookedScheduler282();
        $database = '`' . $this->installDbName . '`';
        $this->execute(sql: "UPDATE $database.`payment_configuration` SET `credit_cost` = 12.5, `credit_currency` = 'EUR'");
        $this->execute(sql: sprintf(
            'INSERT INTO %s.`custom_attributes` (`display_label`, `display_type`, `attribute_category`, `is_required`)'
                . " VALUES ('%s', 1, 1, 0)",
            $database,
            self::FIXTURE_ATTRIBUTE_LABEL
        ));

        $results = $this->installer()->Upgrade();

        $this->assertAllSuccessful(results: $results);
        $this->assertInstalledAtNewestVersion(baselineVersions: self::BOOKED_2_8_2_VERSIONS);
        $this->assertSame(
            [['credit_cost' => '12.50', 'credit_currency' => 'EUR', 'credit_count' => '1']],
            $this->rows(sql: "SELECT * FROM $database.`payment_configuration`"),
            'The payment setting must survive, with the count the payment code expects for a single setting'
        );
        $this->assertSame(
            self::FIXTURE_ATTRIBUTE_LABEL,
            $this->scalar(sql: "SELECT `display_label` FROM $database.`custom_attributes`")
        );

        $upgradedSchema = $this->tableDefinitions(databaseName: $this->installDbName);
        $this->installIntoTheInstallDatabase();
        $this->assertSame(
            $this->tableDefinitions(databaseName: $this->installDbName),
            $upgradedSchema,
            'The upgraded database must have the tables of a fresh installation'
        );
    }

    /**
     * The shapes `payment_configuration` can have at schema 4.0. The changed
     * 2.8 script made its change in three statements, and the installer of
     * the time recorded the version even when one of them failed.
     *
     * @return array<string, array{string[]}>
     */
    public static function paymentTablesToRepair(): array
    {
        return [
            'as Booked Scheduler created it' => [[self::OLD_PAYMENT_KEY, self::PAYMENT_COLUMNS]],
            'the credit count without its key' => [[self::PAYMENT_COLUMNS, self::CREDIT_COUNT_WITHOUT_ITS_KEY]],
            'neither the old key nor the credit count' => [[self::PAYMENT_COLUMNS]],
            'both the old key and the credit count' => [
                [self::OLD_PAYMENT_KEY, self::PAYMENT_COLUMNS, self::CREDIT_COUNT_WITHOUT_ITS_KEY],
            ],
        ];
    }

    /**
     * @param string[] $columns
     */
    #[DataProvider('paymentTablesToRepair')]
    public function testThePaymentRepairGivesTheTableItsCreditCountKey(array $columns): void
    {
        $table = $this->createPaymentTableBeforeTheRepair(columns: $columns);
        $this->execute(sql: "INSERT INTO $table (`credit_cost`, `credit_currency`) VALUES (12.5, 'EUR')");

        $results = $this->installer()->Upgrade();

        $this->assertAllSuccessful(results: $results);
        $this->assertSame(
            ['credit_cost' => '', 'credit_currency' => '', 'credit_count' => 'PRI'],
            $this->paymentConfigurationColumns()
        );
        $this->assertSame(
            [['credit_cost' => '12.50', 'credit_currency' => 'EUR', 'credit_count' => '1']],
            $this->rows(sql: "SELECT * FROM $table")
        );
        $this->assertSame(SchemaVersion::REQUIRED, $this->newestRecordedVersion());
        $this->assertTrue($this->versionWasRecorded(version: self::PAYMENT_REPAIR_UPGRADE));
    }

    /**
     * A table that has the credit count without its key may hold a price for
     * each of several counts. Those rows do not stop the repair.
     */
    public function testThePaymentRepairKeepsThePricesOfDifferentCreditCounts(): void
    {
        $table = $this->createPaymentTableBeforeTheRepair(
            columns: [self::PAYMENT_COLUMNS, self::CREDIT_COUNT_WITHOUT_ITS_KEY],
        );
        $this->execute(
            sql: "INSERT INTO $table (`credit_cost`, `credit_currency`, `credit_count`) VALUES (12.5, 'EUR', 1), (50, 'EUR', 5)"
        );

        $results = $this->installer()->Upgrade();

        $this->assertAllSuccessful(results: $results);
        $this->assertSame('PRI', $this->paymentConfigurationColumns()['credit_count']);
        $this->assertSame(
            [
                ['credit_cost' => '12.50', 'credit_currency' => 'EUR', 'credit_count' => '1'],
                ['credit_cost' => '50.00', 'credit_currency' => 'EUR', 'credit_count' => '5'],
            ],
            $this->rows(sql: "SELECT * FROM $table ORDER BY `credit_count`")
        );
        $this->assertSame(SchemaVersion::REQUIRED, $this->newestRecordedVersion());
        $this->assertTrue($this->versionWasRecorded(version: self::PAYMENT_REPAIR_UPGRADE));
    }

    /**
     * Every row has or gets the same credit count, so the key cannot be made.
     * The old table held a single setting. A table that has the credit count
     * without its key gets a row with the same count each time a price is saved.
     *
     * @param string[] $columns
     */
    #[DataProvider('paymentTablesToRepair')]
    public function testThePaymentRepairFailsAndChangesNothingWhenSeveralSettingsExist(array $columns): void
    {
        $table = $this->createPaymentTableBeforeTheRepair(columns: $columns);
        $this->execute(sql: "INSERT INTO $table (`credit_cost`, `credit_currency`) VALUES (12.5, 'EUR'), (5, 'GBP')");
        $definition = $this->tableDefinitions(databaseName: $this->installDbName);
        $settings = $this->rows(sql: "SELECT * FROM $table ORDER BY `credit_cost`");

        $results = $this->installer()->Upgrade();

        $this->assertStoppedAtTheFailedScript(results: $results, script: self::PAYMENT_REPAIR_UPGRADE . '/schema.sql');
        $this->assertStringContainsString('Duplicate entry', $this->textOfFailedScript(results: $results));
        $this->assertSame($definition, $this->tableDefinitions(databaseName: $this->installDbName));
        $this->assertSame($settings, $this->rows(sql: "SELECT * FROM $table ORDER BY `credit_cost`"));
        $this->assertSame((float)self::UPGRADE_BEFORE_THE_PAYMENT_REPAIR, $this->newestRecordedVersion());
    }

    /**
     * The 4.3 upgrade moves where an attribute applies into
     * custom_attribute_scope and the admin-only and private flags into the
     * view and edit levels. Secondary ids may hold spaces and a trailing comma.
     */
    public function testUpgradeMovesScopeAndLevels(): void
    {
        $this->createPaymentTableBeforeTheRepair(columns: [self::PAYMENT_COLUMNS]);
        $database = '`' . $this->installDbName . '`';
        // Replaces the minimal table with the one schema 2.8 created.
        $this->execute(sql: "DROP TABLE $database.`custom_attributes`");
        $this->execute(
            sql: "CREATE TABLE $database.`custom_attributes` (
                `custom_attribute_id` mediumint(8) unsigned NOT NULL AUTO_INCREMENT,
                `display_label` varchar(50) NOT NULL,
                `display_type` tinyint(2) unsigned NOT NULL,
                `attribute_category` tinyint(2) unsigned NOT NULL,
                `validation_regex` varchar(50) DEFAULT NULL,
                `is_required` tinyint(1) unsigned NOT NULL,
                `possible_values` text DEFAULT NULL,
                `sort_order` tinyint(2) unsigned DEFAULT NULL,
                `admin_only` tinyint(1) unsigned DEFAULT NULL,
                `secondary_category` tinyint(2) unsigned DEFAULT NULL,
                `secondary_entity_ids` varchar(2000) DEFAULT NULL,
                `is_private` tinyint(1) unsigned DEFAULT NULL,
                PRIMARY KEY (`custom_attribute_id`),
                KEY `attribute_category` (`attribute_category`),
                KEY `display_label` (`display_label`)
            ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8"
        );
        $this->execute(
            sql: "CREATE TABLE $database.`custom_attribute_entities` (
                `custom_attribute_id` mediumint(8) unsigned NOT NULL,
                `entity_id` mediumint(8) unsigned NOT NULL,
                PRIMARY KEY (`custom_attribute_id`,`entity_id`),
                CONSTRAINT `custom_attribute_entities_ibfk_1` FOREIGN KEY (`custom_attribute_id`)
                    REFERENCES `custom_attributes` (`custom_attribute_id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8"
        );
        $this->execute(
            sql: "INSERT INTO $database.`custom_attributes` (`custom_attribute_id`, `display_label`, `display_type`,
                `attribute_category`, `is_required`, `admin_only`, `secondary_category`, `secondary_entity_ids`, `is_private`)
                VALUES (1, 'Badge', 1, 2, 0, 1, NULL, NULL, NULL),
                    -- 0 and an id above the column maximum are not ids
                    (2, 'Room setup', 1, 1, 0, NULL, 4, '0, 5, 6, 99999999,', 1),
                    (3, 'Floor', 1, 4, 0, NULL, NULL, NULL, NULL),
                    (4, 'Cost centre', 1, 1, 0, 1, 5, '3', 1),
                    (5, 'Room size', 1, 4, 0, NULL, NULL, NULL, 1),
                    (6, 'Zero', 1, 1, 0, NULL, 4, '0', NULL),
                    (7, 'No id', 1, 1, 0, NULL, 4, 'abc', NULL),
                    (8, 'Too big', 1, 1, 0, NULL, 2, '99999999', NULL),
                    (9, 'Pin', 1, 2, 0, NULL, NULL, NULL, NULL)"
        );
        $this->execute(
            sql: "INSERT INTO $database.`custom_attribute_entities` (`custom_attribute_id`, `entity_id`)
                VALUES (1, 10), (1, 11), (3, 20), (9, 0)"
        );
        // The entities exist, so the cleanup of limit entries keeps them.
        $this->execute(sql: "INSERT INTO $database.`users` (`user_id`) VALUES (10), (11)");
        $this->execute(sql: "INSERT INTO $database.`resources` (`resource_id`) VALUES (5), (6), (20)");
        $this->execute(sql: "INSERT INTO $database.`resource_types` (`resource_type_id`) VALUES (3)");

        $results = $this->installer()->Upgrade();

        $this->assertAllSuccessful(results: $results);
        $this->assertSame(
            [
                ['1', 'user', '10'],
                ['1', 'user', '11'],
                ['2', 'resource', '5'],
                ['2', 'resource', '6'],
                ['3', 'resource', '20'],
                ['4', 'resource_type', '3'],
                // 6 to 8 have no valid id, so they have no limit any more.
            ],
            array_map(
                callback: array_values(...),
                array: $this->rows(
                    sql: "SELECT `custom_attribute_id`, `dimension`, `entity_id` FROM $database.`custom_attribute_scope` ORDER BY 1, 2, 3"
                )
            )
        );
        $this->assertSame(
            [
                ['1', 'admin', 'admin'],
                ['2', 'owner', 'owner'],
                ['3', 'everyone', 'owner'],
                ['4', 'admin', 'admin'],
                // Private only ever hid reservation attribute values.
                ['5', 'everyone', 'owner'],
                ['6', 'everyone', 'owner'],
                ['7', 'everyone', 'owner'],
                ['8', 'everyone', 'owner'],
                ['9', 'everyone', 'owner'],
            ],
            array_map(
                callback: array_values(...),
                array: $this->rows(
                    sql: "SELECT `custom_attribute_id`, `view_level`, `edit_level` FROM $database.`custom_attributes` ORDER BY 1"
                )
            )
        );
        $this->assertNotContains('custom_attribute_entities', $this->tableNames(databaseName: $this->installDbName));
        $this->assertSame(
            '0',
            $this->scalar(
                sql: "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$this->installDbName}'
                    AND TABLE_NAME = 'custom_attributes'
                    AND COLUMN_NAME IN ('admin_only', 'is_private', 'secondary_category', 'secondary_entity_ids')"
            )
        );
    }

    public function testUpgradeRemovesOrphanedValuesAndScopeRows(): void
    {
        $this->createPaymentTableBeforeTheRepair(columns: [self::PAYMENT_COLUMNS]);
        $database = '`' . $this->installDbName . '`';
        $this->execute(sql: "INSERT INTO $database.`custom_attributes` (`custom_attribute_id`) VALUES (1), (2), (3)");
        foreach (['users', 'resources', 'resource_types', 'reservation_series'] as $entityTable) {
            $this->execute(sql: "INSERT INTO $database.`$entityTable` VALUES (1)");
        }
        // Categories: 1 reservation, 2 user, 4 resource, 5 resource type.
        $this->execute(
            sql: "INSERT INTO $database.`custom_attribute_values` (`custom_attribute_id`, `attribute_value`, `entity_id`, `attribute_category`)
                VALUES (1, 'reservation', 1, 1), (1, 'gone', 9, 1),
                    (1, 'user', 1, 2), (1, 'gone', 9, 2), (2, ' ', 1, 2), (3, '', 1, 2),
                    (2, 'resource', 1, 4), (2, 'gone', 9, 4), (3, '0', 1, 4),
                    (3, 'resource type', 1, 5), (3, 'gone', 9, 5)"
        );
        // A run of 4.3 that stopped after it created the table, with ids of
        // entities that are gone.
        $this->execute(
            sql: "CREATE TABLE $database.`custom_attribute_scope` (`custom_attribute_id` MEDIUMINT(8) UNSIGNED NOT NULL,"
                . ' `dimension` VARCHAR(20) NOT NULL, `entity_id` MEDIUMINT(8) UNSIGNED NOT NULL,'
                . ' PRIMARY KEY (`custom_attribute_id`, `dimension`, `entity_id`))'
        );
        $this->execute(
            sql: "INSERT INTO $database.`custom_attribute_scope` (`custom_attribute_id`, `dimension`, `entity_id`)
                VALUES (1, 'user', 1), (1, 'user', 8), (1, 'user', 9),
                    (2, 'user', 8), (2, 'user', 9),
                    (2, 'resource', 1), (2, 'resource', 7),
                    (3, 'resource_type', 6), (3, 'resource_type', 7),
                    (3, 'resource', 7),
                    (1, 'schedule', 99)"
        );

        $results = $this->installer()->Upgrade();

        $this->assertAllSuccessful(results: $results);
        $this->assertSame(
            [
                ['1', '1', '1', 'reservation'],
                ['1', '2', '1', 'user'],
                ['2', '4', '1', 'resource'],
                ['3', '4', '1', '0'],
                ['3', '5', '1', 'resource type'],
            ],
            array_map(
                callback: array_values(...),
                array: $this->rows(
                    sql: "SELECT `custom_attribute_id`, `attribute_category`, `entity_id`, `attribute_value`
                        FROM $database.`custom_attribute_values` ORDER BY 1, 2, 3"
                )
            )
        );
        $this->assertSame(
            [
                // Only the ids that exist stay.
                ['1', 'schedule', '99'],
                ['1', 'user', '1'],
                ['2', 'resource', '1'],
                // No id exists: the highest stays, so the limit matches nobody.
                ['2', 'user', '9'],
                ['3', 'resource', '7'],
                ['3', 'resource_type', '7'],
            ],
            array_map(
                callback: array_values(...),
                array: $this->rows(
                    sql: "SELECT `custom_attribute_id`, `dimension`, `entity_id` FROM $database.`custom_attribute_scope` ORDER BY 1, 2, 3"
                )
            )
        );
    }

    /**
     * A run of 4.3 before cases existed made the scope table without a case
     * column. The upgrade adds it, puts every entry in case 0 and makes the
     * case part of the primary key.
     */
    public function testUpgradeAddsTheCaseColumn(): void
    {
        $this->createPaymentTableBeforeTheRepair(columns: [self::PAYMENT_COLUMNS]);
        $database = '`' . $this->installDbName . '`';
        $this->execute(sql: "INSERT INTO $database.`custom_attributes` (`custom_attribute_id`) VALUES (1)");
        $this->execute(sql: "INSERT INTO $database.`users` VALUES (1), (2)");
        $this->execute(
            sql: "CREATE TABLE $database.`custom_attribute_scope` (`custom_attribute_id` MEDIUMINT(8) UNSIGNED NOT NULL,"
                . ' `dimension` VARCHAR(20) NOT NULL, `entity_id` MEDIUMINT(8) UNSIGNED NOT NULL,'
                . ' PRIMARY KEY (`custom_attribute_id`, `dimension`, `entity_id`))'
        );
        $this->execute(sql: "INSERT INTO $database.`custom_attribute_scope` VALUES (1, 'user', 1), (1, 'user', 2)");

        $results = $this->installer()->Upgrade();

        $this->assertAllSuccessful(results: $results);
        $this->assertSame(
            [['1', '0', 'user', '1'], ['1', '0', 'user', '2']],
            array_map(
                callback: array_values(...),
                array: $this->rows(
                    sql: "SELECT `custom_attribute_id`, `case_no`, `dimension`, `entity_id` FROM $database.`custom_attribute_scope` ORDER BY 1, 2, 3, 4"
                )
            )
        );
        $this->assertSame(
            ['custom_attribute_id', 'case_no', 'dimension', 'entity_id'],
            array_column(
                array: $this->rows(
                    sql: "SELECT `COLUMN_NAME` FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = '{$this->installDbName}'
                        AND TABLE_NAME = 'custom_attribute_scope' AND CONSTRAINT_NAME = 'PRIMARY' ORDER BY `ORDINAL_POSITION`"
                ),
                column_key: 'COLUMN_NAME'
            )
        );
    }

    /**
     * The cleanup of entries whose entity is gone keeps the last id of each
     * case, not of each attribute and dimension.
     */
    public function testUpgradeKeepsTheLastIdOfEachCase(): void
    {
        $this->createPaymentTableBeforeTheRepair(columns: [self::PAYMENT_COLUMNS]);
        $database = '`' . $this->installDbName . '`';
        $this->execute(sql: "INSERT INTO $database.`custom_attributes` (`custom_attribute_id`) VALUES (1)");
        $this->execute(sql: "INSERT INTO $database.`users` VALUES (1)");
        // A run of 4.3 that stopped after it added the case column.
        $this->execute(
            sql: "CREATE TABLE $database.`custom_attribute_scope` (`custom_attribute_id` MEDIUMINT(8) UNSIGNED NOT NULL,"
                . ' `case_no` TINYINT UNSIGNED NOT NULL DEFAULT 0,'
                . ' `dimension` VARCHAR(20) NOT NULL, `entity_id` MEDIUMINT(8) UNSIGNED NOT NULL,'
                . ' PRIMARY KEY (`custom_attribute_id`, `case_no`, `dimension`, `entity_id`))'
        );
        $this->execute(
            sql: "INSERT INTO $database.`custom_attribute_scope` VALUES (1, 0, 'user', 8), (1, 0, 'user', 9), (1, 1, 'user', 1), (1, 1, 'user', 9)"
        );

        $results = $this->installer()->Upgrade();

        $this->assertAllSuccessful(results: $results);
        $this->assertSame(
            [['0', '9'], ['1', '1']],
            array_map(
                callback: array_values(...),
                array: $this->rows(sql: "SELECT `case_no`, `entity_id` FROM $database.`custom_attribute_scope` ORDER BY 1, 2")
            )
        );
    }

    /**
     * Leaves the install database at the schema version before the repair,
     * holding only the version table and an empty `payment_configuration`
     * with the given columns. The repair touches no other table.
     *
     * @param string[] $columns
     * @return string the quoted name of the payment table
     */
    private function createPaymentTableBeforeTheRepair(array $columns): string
    {
        $this->createEmptyInstallDatabase();
        $this->configureInstaller(databaseName: $this->installDbName);
        $database = '`' . $this->installDbName . '`';
        $this->execute(
            sql: "CREATE TABLE $database.`dbversion` (`version_number` DOUBLE UNSIGNED NOT NULL DEFAULT 0,"
                . ' `version_date` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)'
        );
        $this->execute(
            sql: "INSERT INTO $database.`dbversion` (`version_number`) VALUES (" . self::UPGRADE_BEFORE_THE_PAYMENT_REPAIR . ')'
        );
        // The 4.3 upgrade also gives custom attributes a description column.
        $this->execute(
            sql: "CREATE TABLE $database.`custom_attributes` (`custom_attribute_id` MEDIUMINT(8) UNSIGNED NOT NULL AUTO_INCREMENT,"
                . ' PRIMARY KEY (`custom_attribute_id`))'
        );
        // It also removes attribute values and limit entries of entities that are gone.
        $this->execute(
            sql: "CREATE TABLE $database.`custom_attribute_values` (`custom_attribute_value_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,"
                . ' `custom_attribute_id` MEDIUMINT(8) UNSIGNED NOT NULL, `attribute_value` TEXT NOT NULL,'
                . ' `entity_id` MEDIUMINT(8) UNSIGNED NOT NULL, `attribute_category` TINYINT(2) UNSIGNED NOT NULL,'
                . ' PRIMARY KEY (`custom_attribute_value_id`))'
        );
        foreach (['users' => 'user_id', 'resources' => 'resource_id', 'resource_types' => 'resource_type_id', 'reservation_series' => 'series_id'] as $entityTable => $idColumn) {
            $this->execute(sql: "CREATE TABLE $database.`$entityTable` (`$idColumn` INT UNSIGNED NOT NULL, PRIMARY KEY (`$idColumn`))");
        }
        $table = $database . '.`payment_configuration`';
        $this->execute(sql: "CREATE TABLE $table (" . implode(separator: ', ', array: $columns) . ')');

        return $table;
    }

    /**
     * Leaves the install database at schema 2.8 with the tables Booked
     * Scheduler 2.8.2 had. The fixture holds the scripts of that release,
     * which ran in this order: the tables of schema 2.0, each upgrade up to
     * 2.8, and the initial data.
     */
    private function installBookedScheduler282(): void
    {
        $this->createEmptyInstallDatabase();
        $this->configureInstaller(databaseName: $this->installDbName);

        $scripts = ['create-schema.sql'];
        foreach (self::BOOKED_2_8_2_VERSIONS as $version) {
            foreach (self::UPGRADE_FILES as $file) {
                $scripts[] = 'upgrades/' . $version . '/' . $file;
            }
        }
        $scripts[] = 'create-data.sql';

        $installer = new InstallerThatRunsSingleScripts(scriptUser: $this->dbUser, scriptPassword: $this->dbPassword);
        $results = [];
        foreach ($scripts as $script) {
            $results[] = $installer->RunScript(
                hostSpec: $this->dbHost . ':' . $this->dbPort,
                databaseName: $this->installDbName,
                path: self::BOOKED_2_8_2_SCRIPTS . '/' . $script,
            );
        }

        $this->assertAllSuccessful(results: $results);
        $this->assertSame(SchemaVersion::MINIMUM_UPGRADABLE, $this->newestRecordedVersion());
        $this->assertSame(
            ['payment_configuration_id' => 'PRI', 'credit_cost' => '', 'credit_currency' => ''],
            $this->paymentConfigurationColumns(),
            'The fixture must have the table as Booked had it'
        );
    }

    /**
     * @return array<string, string> the key each column is part of, by column name
     */
    private function paymentConfigurationColumns(): array
    {
        return array_column(
            array: $this->rows(sql: 'SHOW COLUMNS FROM `' . $this->installDbName . '`.`payment_configuration`'),
            column_key: 'Key',
            index_key: 'Field',
        );
    }

    /**
     * Installs the current schema and then removes the record of every
     * version above the minimum, so that an upgrade applies those again.
     */
    private function installAtTheMinimumVersion(): void
    {
        $this->installIntoTheInstallDatabase();
        $this->execute(sql: sprintf(
            'DELETE FROM `%s`.`dbversion` WHERE `version_number` > %s',
            $this->installDbName,
            SchemaVersion::MINIMUM_UPGRADABLE
        ));
    }

    private function newestRecordedVersion(): float
    {
        return (float)$this->scalar(sql: 'SELECT MAX(`version_number`) FROM `' . $this->installDbName . '`.`dbversion`');
    }

    private function versionWasRecorded(string $version): bool
    {
        return (int)$this->scalar(
            sql: 'SELECT COUNT(*) FROM `' . $this->installDbName . '`.`dbversion` WHERE `version_number` = ' . (float)$version
        ) > 0;
    }

    /**
     * @param InstallationResult[] $results
     * @return InstallationResult[]
     */
    private function failedResults(array $results): array
    {
        return array_values(array: array_filter(
            array: $results,
            callback: static fn (InstallationResult $result): bool => !$result->WasSuccessful(),
        ));
    }

    /**
     * @param InstallationResult[] $results
     */
    private function textOfFailedScript(array $results): string
    {
        return (string)$this->failedResults(results: $results)[0]->sqlErrorText;
    }

    /**
     * Asserts that the given script is the only one that failed and that the
     * upgrade ran nothing after it.
     *
     * @param InstallationResult[] $results
     */
    private function assertStoppedAtTheFailedScript(array $results, string $script): void
    {
        $failed = $this->failedResults(results: $results);
        $this->assertCount(2, $failed, 'The failed script and the explanation that the upgrade stopped');
        $this->assertStringEndsWith('/upgrades/' . $script, (string)$failed[0]->taskName);
        $this->assertSame($failed, array_slice(array: $results, offset: -2), 'Nothing may run after the failed script');
        $this->assertStringContainsString('nothing was run after it', (string)$failed[1]->sqlErrorText);
    }

    /**
     * @param InstallationResult[] $results
     */
    private function assertInstallationStopped(array $results, string $cause): void
    {
        $failed = $this->failedResults(results: $results);
        $this->assertCount(2, $failed, 'The failed script and the explanation that the installation stopped');
        $this->assertSame($failed, array_slice(array: $results, offset: -2), 'Nothing may run after the failed script');
        $this->assertFalse($failed[1]->IsOptional());
        $this->assertStringContainsString($cause, (string)$failed[1]->sqlErrorText);
    }

    private function installIntoTheInstallDatabase(): void
    {
        $this->dropInstallDatabase();
        $this->configureInstaller(databaseName: $this->installDbName);

        $results = $this->installer()->InstallFresh(
            should_create_db: true,
            should_create_user: false,
            should_create_sample_data: false,
        );

        $this->assertAllSuccessful(results: $results);
    }

    /**
     * Runs the upgrade and asserts that it stopped at the version check
     * without changing a table or a row of the install database.
     */
    private function assertUpgradeRefused(Installer $installer, string $reason): void
    {
        $schemaBefore = $this->tableDefinitions(databaseName: $this->installDbName);
        $rowsBefore = $this->tableRowCounts(databaseName: $this->installDbName);

        $results = $installer->Upgrade();

        $this->assertCount(1, $results, 'Nothing may run after the refusal');
        $this->assertFalse($results[0]->WasSuccessful());
        $this->assertStringContainsString($reason, (string)$results[0]->sqlErrorText);
        $this->assertSame($schemaBefore, $this->tableDefinitions(databaseName: $this->installDbName));
        $this->assertSame($rowsBefore, $this->tableRowCounts(databaseName: $this->installDbName));
    }

    private function execute(string $sql): void
    {
        $this->assertNotFalse(mysqli_query(mysql: $this->admin, query: $sql), mysqli_error(mysql: $this->admin) . "\n" . $sql);
    }

    /**
     * The form credentials that run the scripts are the test user's; the
     * application credentials in the configuration are the same unless a test
     * says otherwise.
     */
    private function installer(?string $schemaDir = null): Installer
    {
        return new Installer(user: $this->dbUser, password: $this->dbPassword, schemaDir: $schemaDir);
    }

    private function configureInstaller(string $databaseName, ?string $applicationPassword = null): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::DATABASE_HOSTSPEC, value: $this->dbHost . ':' . $this->dbPort);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::DATABASE_NAME, value: $databaseName);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::DATABASE_USER, value: $this->dbUser);
        $this->fakeConfig->SetKey(
            configDef: ConfigKeys::DATABASE_PASSWORD,
            value: $applicationPassword ?? $this->dbPassword,
        );
    }

    /**
     * @param InstallationResult[] $results
     */
    private function assertAllSuccessful(array $results): void
    {
        $this->assertNotEmpty($results);
        foreach ($results as $result) {
            $this->assertTrue(
                $result->WasSuccessful(),
                sprintf("%s failed: %s\n%s", $result->taskName, (string)$result->sqlErrorText, (string)$result->sqlText)
            );
        }
    }

    /**
     * @param float[] $baselineVersions the versions recorded before the first
     *     upgrade: one for a new installation, which starts at the baseline
     */
    private function assertInstalledAtNewestVersion(array $baselineVersions = [SchemaVersion::MINIMUM_UPGRADABLE]): void
    {
        $versions = $this->rows(
            sql: 'SELECT `version_number`, COUNT(*) AS `row_count` FROM `' . $this->installDbName
                . '`.`dbversion` GROUP BY `version_number` ORDER BY `version_number`'
        );
        $this->assertNotEmpty($versions);

        $recorded = [];
        foreach ($versions as $version) {
            $this->assertSame('1', (string)$version['row_count'], 'Version ' . $version['version_number'] . ' must be recorded once');
            $recorded[] = (float)$version['version_number'];
        }

        $expected = $baselineVersions;
        foreach (glob(pattern: ROOT_DIR . 'database_schema/upgrades/*', flags: GLOB_ONLYDIR) as $upgradeDir) {
            $expected[] = (float)basename(path: $upgradeDir);
        }
        sort(array: $expected);

        $this->assertSame($expected, $recorded, 'The baseline and every upgrade must be recorded');
    }

    /**
     * A private copy of the SQL scripts that a test may change.
     */
    private function stageSchemaCopy(): string
    {
        $suffix = bin2hex(string: random_bytes(length: self::STAGING_SUFFIX_BYTES));
        $staged = sys_get_temp_dir() . '/lb-staged-schema-' . $suffix;
        $this->stagedSchemaDir = $staged;
        $source = ROOT_DIR . 'database_schema';

        mkdir(directory: $staged, permissions: self::STAGING_DIRECTORY_MODE, recursive: true);
        foreach (self::BASELINE_FILES as $file) {
            copy(from: $source . '/' . $file, to: $staged . '/' . $file);
        }
        foreach (glob(pattern: $source . '/upgrades/*', flags: GLOB_ONLYDIR) as $upgradeDir) {
            $target = $staged . '/upgrades/' . basename(path: $upgradeDir);
            mkdir(directory: $target, permissions: self::STAGING_DIRECTORY_MODE, recursive: true);
            foreach (self::UPGRADE_FILES as $file) {
                copy(from: $upgradeDir . '/' . $file, to: $target . '/' . $file);
            }
        }

        return $staged;
    }

    /**
     * Every test that uses the install database starts here, which also marks
     * it for removal afterwards.
     */
    private function dropInstallDatabase(): void
    {
        $this->usesInstallDatabase = true;
        $dropped = mysqli_query(mysql: $this->admin, query: 'DROP DATABASE IF EXISTS `' . $this->installDbName . '`');
        if ($dropped === false && mysqli_errno(mysql: $this->admin) === self::ACCESS_DENIED_TO_DATABASE) {
            $this->markTestSkipped(sprintf(
                'The test user needs full rights on %1$s: GRANT ALL ON %1$s.* TO the test user.',
                $this->installDbName
            ));
        }
        $this->assertNotFalse($dropped, mysqli_error(mysql: $this->admin));
    }

    private function createEmptyInstallDatabase(): void
    {
        $this->dropInstallDatabase();
        $created = mysqli_query(mysql: $this->admin, query: 'CREATE DATABASE `' . $this->installDbName . '`');
        $this->assertNotFalse($created, mysqli_error(mysql: $this->admin));
    }

    private function installDatabaseExists(): bool
    {
        return $this->scalar(
            sql: "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = '" . $this->installDbName . "'"
        ) !== '0';
    }

    /**
     * @return array<string, int> row count per table
     */
    private function tableRowCounts(string $databaseName): array
    {
        $counts = [];
        foreach ($this->tableNames(databaseName: $databaseName) as $table) {
            $counts[$table] = (int)$this->scalar(sql: 'SELECT COUNT(*) FROM `' . $databaseName . '`.`' . $table . '`');
        }

        return $counts;
    }

    /**
     * @return array<string, string> CREATE TABLE statement per table, without the auto-increment counter
     */
    private function tableDefinitions(string $databaseName): array
    {
        $definitions = [];
        foreach ($this->tableNames(databaseName: $databaseName) as $table) {
            $row = $this->rows(sql: 'SHOW CREATE TABLE `' . $databaseName . '`.`' . $table . '`')[0];
            $definitions[$table] = (string)preg_replace(
                pattern: '/ AUTO_INCREMENT=\d+/',
                replacement: '',
                subject: (string)$row['Create Table'],
            );
        }

        return $definitions;
    }

    /**
     * @return string[]
     */
    private function tableNames(string $databaseName): array
    {
        $tables = [];
        $rows = $this->rows(
            sql: "SELECT TABLE_NAME AS `name` FROM information_schema.TABLES WHERE TABLE_SCHEMA = '$databaseName' ORDER BY TABLE_NAME"
        );
        foreach ($rows as $row) {
            $tables[] = (string)$row['name'];
        }

        return $tables;
    }

    private function scalar(string $sql): ?string
    {
        $row = $this->rows(sql: $sql)[0] ?? [];
        $value = reset(array: $row);

        return $value === false || $value === null ? null : (string)$value;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rows(string $sql): array
    {
        $result = mysqli_query(mysql: $this->admin, query: $sql);
        $this->assertInstanceOf(mysqli_result::class, $result, mysqli_error(mysql: $this->admin) . "\n" . $sql);

        return mysqli_fetch_all(result: $result, mode: MYSQLI_ASSOC);
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir(filename: $dir)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            iterator: new RecursiveDirectoryIterator(directory: $dir, flags: FilesystemIterator::SKIP_DOTS),
            mode: RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            if ($item->isDir()) {
                rmdir(directory: $item->getPathname());
            } else {
                unlink(filename: $item->getPathname());
            }
        }
        rmdir(directory: $dir);
    }
}

/**
 * An installer that does not learn that its commits were kept, as when the
 * connection fails before the answer of the server arrives.
 */
class InstallerWhoseCommitIsNotConfirmed extends Installer
{
    protected function CommitTransaction(mysqli $link): bool
    {
        parent::CommitTransaction(link: $link);

        return false;
    }
}

/**
 * An installer whose transactions can be made to fail at the start or at the
 * commit. Neither can be provoked with a statement in a script.
 */
class InstallerWithBrokenTransactions extends Installer
{
    public function __construct(
        string $user,
        string $password,
        private readonly bool $transactionStarts,
        private readonly bool $transactionCommits,
    ) {
        parent::__construct(user: $user, password: $password);
    }

    protected function BeginTransaction(mysqli $link): bool
    {
        return $this->transactionStarts && parent::BeginTransaction(link: $link);
    }

    protected function CommitTransaction(mysqli $link): bool
    {
        if ($this->transactionCommits) {
            return parent::CommitTransaction(link: $link);
        }

        // A commit that fails keeps nothing.
        mysqli_rollback(mysql: $link);

        return false;
    }
}
