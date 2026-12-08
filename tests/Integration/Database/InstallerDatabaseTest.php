<?php

declare(strict_types=1);

use LibreBooking\Database\SchemaVersion;

require_once(__DIR__ . '/DatabaseTestCase.php');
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

    public function testFreshInstallFromAPackagedCopyMatchesASourceCheckout(): void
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
        $sourceSchema = $this->tableDefinitions(databaseName: $this->installDbName);
        $sourceRows = $this->tableRowCounts(databaseName: $this->installDbName);

        $this->createEmptyInstallDatabase();
        $results = $this->installer(schemaDir: $this->stagePackagedSchema())->InstallFresh(
            should_create_db: false,
            should_create_user: false,
            should_create_sample_data: false,
        );
        $this->assertAllSuccessful(results: $results);
        $this->assertInstalledAtNewestVersion();

        $this->assertSame($sourceSchema, $this->tableDefinitions(databaseName: $this->installDbName));
        $this->assertSame($sourceRows, $this->tableRowCounts(databaseName: $this->installDbName));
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

        $this->execute(sql: sprintf('INSERT INTO %s (`version_number`) VALUES (%s)', $versionTable, self::VERSION_BELOW_MINIMUM));
        $this->assertUpgradeRefused(installer: $this->installer(), reason: 'schema version ' . self::VERSION_BELOW_MINIMUM);

        $this->execute(sql: "DROP TABLE $versionTable");
        $this->assertUpgradeRefused(installer: $this->installer(), reason: 'cannot be determined');
    }

    public function testUpgradeIsRefusedForADatabaseWithoutTables(): void
    {
        $this->createEmptyInstallDatabase();
        $this->configureInstaller(databaseName: $this->installDbName);

        $this->assertUpgradeRefused(installer: $this->installer(), reason: 'contains no tables');
    }

    public function testUpgradeFromTheMinimumVersionAppliesEveryNewerVersion(): void
    {
        $this->installIntoTheInstallDatabase();
        $schema = $this->tableDefinitions(databaseName: $this->installDbName);
        $this->execute(sql: sprintf(
            'DELETE FROM `%s`.`dbversion` WHERE `version_number` > %s',
            $this->installDbName,
            SchemaVersion::MINIMUM_UPGRADABLE
        ));

        $results = $this->installer()->Upgrade();

        $this->assertAllSuccessful(results: $results);
        $this->assertInstalledAtNewestVersion();
        $this->assertSame($schema, $this->tableDefinitions(databaseName: $this->installDbName));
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

    private function assertInstalledAtNewestVersion(): void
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

        $expected = [];
        foreach (glob(pattern: ROOT_DIR . 'database_schema/upgrades/*', flags: GLOB_ONLYDIR) as $upgradeDir) {
            $expected[] = (float)basename(path: $upgradeDir);
        }
        sort(array: $expected);

        $this->assertSame($expected, $recorded, 'Every upgrade must be recorded');
    }

    /**
     * Builds the database_schema directory of a release ZIP: the same files,
     * with every upgrade appended to the create scripts by the packaging task.
     */
    private function stagePackagedSchema(): string
    {
        $staged = $this->stageSchemaCopy();

        $pipes = [];
        $process = proc_open(
            command: [
                PHP_BINARY,
                ROOT_DIR . 'phing-tasks/CombineDbFilesTask.php',
                $staged,
                $staged . '/create-schema.sql',
                $staged . '/create-data.sql',
            ],
            descriptor_spec: [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            pipes: $pipes,
        );
        $this->assertIsResource($process, 'Failed to start the packaging task');
        $output = stream_get_contents(stream: $pipes[1]) . stream_get_contents(stream: $pipes[2]);
        fclose(stream: $pipes[1]);
        fclose(stream: $pipes[2]);
        $this->assertSame(0, proc_close(process: $process), "Packaging task failed:\n" . $output);

        return $staged;
    }

    /**
     * A private copy of the SQL scripts that a test may change.
     */
    private function stageSchemaCopy(): string
    {
        $suffix = bin2hex(string: random_bytes(length: self::STAGING_SUFFIX_BYTES));
        $staged = sys_get_temp_dir() . '/lb-packaged-schema-' . $suffix;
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
