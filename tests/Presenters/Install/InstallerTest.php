<?php

declare(strict_types=1);

use LibreBooking\Database\SchemaVersionReading;
use LibreBooking\Database\SchemaVersionState;
use LibreBooking\Database\SchemaVersion;
use PHPUnit\Framework\Attributes\DataProvider;

require_once(ROOT_DIR . 'Presenters/Install/Installer.php');
require_once(ROOT_DIR . 'Presenters/Install/MySqlScript.php');
require_once(ROOT_DIR . 'Presenters/Install/InstallationResult.php');

class InstallerTest extends TestBase
{
    private const MYSQL_MAX_LOCK_NAME_LENGTH = 64;
    private const MYSQL_MAX_DATABASE_NAME_LENGTH = 64;
    private const STAGED_VERSIONS = ['2.7', '2.8', '2.9', '3.0'];
    private const NEWEST_STAGED_VERSION = 3.0;
    private const VERSION_BELOW_MINIMUM = 2.7;
    private const STAGING_SUFFIX_BYTES = 8;
    private const STAGING_DIRECTORY_MODE = 0777;

    private ?string $stagedSchemaDir = null;

    public function tearDown(): void
    {
        if ($this->stagedSchemaDir !== null) {
            foreach (self::STAGED_VERSIONS as $version) {
                rmdir(directory: $this->stagedSchemaDir . '/upgrades/' . $version);
            }
            rmdir(directory: $this->stagedSchemaDir . '/upgrades');
            rmdir(directory: $this->stagedSchemaDir);
            $this->stagedSchemaDir = null;
        }

        parent::tearDown();
    }

    public function testLockNameFitsTheServerLimitForTheLongestDatabaseName(): void
    {
        $longestName = str_repeat(string: 'd', times: self::MYSQL_MAX_DATABASE_NAME_LENGTH);

        $lockName = Installer::LockName(databaseName: $longestName);

        $this->assertLessThanOrEqual(self::MYSQL_MAX_LOCK_NAME_LENGTH, strlen(string: $lockName));
    }

    public function testLockNameDiffersPerDatabase(): void
    {
        $this->assertNotSame(
            Installer::LockName(databaseName: 'librebooking'),
            Installer::LockName(databaseName: 'librebooking_two')
        );
    }

    public function testLockNameIsSharedBySpellingsThatDifferOnlyInCase(): void
    {
        $this->assertSame(
            Installer::LockName(databaseName: 'librebooking'),
            Installer::LockName(databaseName: 'LibreBooking')
        );
    }

    public function testAccountScriptNeverDropsAnAccount(): void
    {
        $script = file_get_contents(filename: ROOT_DIR . 'database_schema/create-user.sql');

        $this->assertIsString($script);
        $this->assertStringNotContainsStringIgnoringCase('DROP USER', $script);
        $this->assertStringContainsStringIgnoringCase('CREATE USER IF NOT EXISTS', $script);
    }

    #[DataProvider('schemasThatCannotBeUpgraded')]
    public function testUpgradeRunsNoScriptWithoutAnUpgradableVersion(SchemaVersionReading $installedSchema): void
    {
        $installer = $this->installer(installedSchema: $installedSchema);

        $results = $installer->Upgrade();

        $this->assertSame([], $installer->executedScripts);
        $this->assertCount(1, $results);
        $this->assertFalse($results[0]->WasSuccessful());
        $this->assertStringContainsString('No upgrade was run', (string)$results[0]->sqlErrorText);
    }

    /**
     * Tables without a recorded version are a failed installation or an
     * installation that lost its version history. The refusal names both and
     * tells nobody to remove the tables of the second.
     */
    #[DataProvider('schemasWithoutARecordedVersion')]
    public function testUpgradeRefusalExplainsBothCausesOfAMissingVersion(SchemaVersionReading $installedSchema): void
    {
        $results = $this->installer(installedSchema: $installedSchema)->Upgrade();

        $refusal = (string)$results[0]->sqlErrorText;
        $this->assertStringContainsString('left over from a new installation that failed, remove them', $refusal);
        $this->assertStringContainsString('existing installation, keep the database', $refusal);
        $this->assertStringContainsString('do not upgrade it with an older release', $refusal);
        $this->assertStringContainsString('Check its tables first', $refusal);
    }

    /**
     * @return array<string, array{SchemaVersionReading}>
     */
    public static function schemasWithoutARecordedVersion(): array
    {
        return [
            'version table missing' => [SchemaVersionReading::without(state: SchemaVersionState::VersionTableMissing)],
            'version table empty' => [SchemaVersionReading::without(state: SchemaVersionState::VersionTableEmpty)],
        ];
    }

    /**
     * @return array<string, array{SchemaVersionReading}>
     */
    public static function schemasThatCannotBeUpgraded(): array
    {
        return [
            'failed read' => [SchemaVersionReading::without(state: SchemaVersionState::Unreadable)],
            'no tables' => [SchemaVersionReading::without(state: SchemaVersionState::NoTables)],
            'version table missing' => [SchemaVersionReading::without(state: SchemaVersionState::VersionTableMissing)],
            'version table empty' => [SchemaVersionReading::without(state: SchemaVersionState::VersionTableEmpty)],
            'below the minimum' => [SchemaVersionReading::recorded(version: self::VERSION_BELOW_MINIMUM)],
        ];
    }

    public function testUpgradeFromTheMinimumVersionRunsOnlyTheNewerVersions(): void
    {
        $installer = $this->installer(installedSchema: SchemaVersionReading::recorded(version: SchemaVersion::MINIMUM_UPGRADABLE));

        $results = $installer->Upgrade();

        $this->assertSame(
            ['2.9/schema.sql', '2.9/data.sql', '3.0/schema.sql', '3.0/data.sql'],
            $installer->executedScripts
        );
        $this->assertCount(count(value: $installer->executedScripts), $results);
    }

    public function testUpgradeOfTheNewestVersionRunsNoScript(): void
    {
        $installer = $this->installer(installedSchema: SchemaVersionReading::recorded(version: self::NEWEST_STAGED_VERSION));

        $this->assertSame([], $installer->Upgrade());
        $this->assertSame([], $installer->executedScripts);
    }

    public function testUpgradeReadsTheVersionOnceWithTheEnteredCredentials(): void
    {
        $installer = $this->installer(installedSchema: SchemaVersionReading::recorded(version: SchemaVersion::MINIMUM_UPGRADABLE));

        $installer->Upgrade();

        $this->assertSame([InstallerWithFakeDatabase::ENTERED_USER], $installer->versionReadAs);
    }

    public function testUpgradeReadsTheVersionAndRunsTheScriptsWhileHoldingTheLock(): void
    {
        $installer = $this->installer(installedSchema: SchemaVersionReading::recorded(version: SchemaVersion::MINIMUM_UPGRADABLE));

        $installer->Upgrade();

        $versionReadAndEveryScript = 1 + count(value: $installer->executedScripts);
        $this->assertNotEmpty($installer->executedScripts);
        $this->assertSame(
            array_fill(start_index: 0, count: $versionReadAndEveryScript, value: true),
            $installer->lockHeldAtEachStep
        );
    }

    public function testThePageReadsTheVersionWithTheConfiguredCredentials(): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::DATABASE_USER, value: 'configured-user');
        $expected = SchemaVersionReading::recorded(version: SchemaVersion::MINIMUM_UPGRADABLE);
        $installer = $this->installer(installedSchema: $expected);

        $this->assertSame($expected, $installer->ReadSchemaVersionWithConfiguredCredentials());
        $this->assertSame(['configured-user'], $installer->versionReadAs);
        $this->assertSame([], $installer->executedScripts);
    }

    public function testAFailedSchemaScriptSkipsItsDataScriptAndEveryLaterVersion(): void
    {
        $installer = $this->installer(installedSchema: SchemaVersionReading::recorded(version: SchemaVersion::MINIMUM_UPGRADABLE));
        $installer->failingScripts = ['2.9/schema.sql'];

        $results = $installer->Upgrade();

        $this->assertSame(['2.9/schema.sql'], $installer->executedScripts);
        $this->assertStoppedAfterOneFailedScript(results: $results);
    }

    public function testAFailedDataScriptStopsEveryLaterVersion(): void
    {
        $installer = $this->installer(installedSchema: SchemaVersionReading::recorded(version: SchemaVersion::MINIMUM_UPGRADABLE));
        $installer->failingScripts = ['2.9/data.sql'];

        $results = $installer->Upgrade();

        $this->assertSame(['2.9/schema.sql', '2.9/data.sql'], $installer->executedScripts);
        $this->assertStoppedAfterOneFailedScript(results: $results);
    }

    public function testOnlyDataScriptsRunInATransaction(): void
    {
        $installer = $this->installer(installedSchema: SchemaVersionReading::recorded(version: SchemaVersion::MINIMUM_UPGRADABLE));

        $installer->Upgrade();

        $this->assertSame(['2.9/data.sql', '3.0/data.sql'], $installer->scriptsRunInATransaction);
    }

    /**
     * @param InstallationResult[] $results
     */
    private function assertStoppedAfterOneFailedScript(array $results): void
    {
        $failed = array_values(array: array_filter(
            array: $results,
            callback: static fn (InstallationResult $result): bool => !$result->WasSuccessful(),
        ));

        $this->assertCount(2, $failed, 'The failed script and the explanation that the upgrade stopped');
        $this->assertSame($failed[1], end(array: $results));
        $this->assertStringContainsString('nothing was run after it', (string)$failed[1]->sqlErrorText);
    }

    private function installer(SchemaVersionReading $installedSchema): InstallerWithFakeDatabase
    {
        $this->stagedSchemaDir = sys_get_temp_dir() . '/lb-installer-test-' . bin2hex(string: random_bytes(length: self::STAGING_SUFFIX_BYTES));
        foreach (self::STAGED_VERSIONS as $version) {
            mkdir(
                directory: $this->stagedSchemaDir . '/upgrades/' . $version,
                permissions: self::STAGING_DIRECTORY_MODE,
                recursive: true,
            );
        }

        return new InstallerWithFakeDatabase(installedSchema: $installedSchema, schemaDir: $this->stagedSchemaDir);
    }
}

/**
 * An installer whose version read and script execution are faked, so that the
 * decisions around them can be tested without a database.
 */
class InstallerWithFakeDatabase extends Installer
{
    public const ENTERED_USER = 'entered-user';
    private const ENTERED_SECRET = 'entered-secret';

    /**
     * @var string[] the user of every version read, in order
     */
    public array $versionReadAs = [];

    /**
     * @var string[] every executed script as "version/file", in order
     */
    public array $executedScripts = [];

    /**
     * @var string[] the executed scripts that were run in a transaction
     */
    public array $scriptsRunInATransaction = [];

    /**
     * @var string[] scripts, as "version/file", that report a failure
     */
    public array $failingScripts = [];

    /**
     * @var bool[] whether the lock was held, for every version read and executed script, in order
     */
    public array $lockHeldAtEachStep = [];

    private bool $lockHeld = false;

    public function __construct(private readonly SchemaVersionReading $installedSchema, string $schemaDir)
    {
        parent::__construct(user: self::ENTERED_USER, password: self::ENTERED_SECRET, schemaDir: $schemaDir);
    }

    protected function WhileHoldingTheLock(string $databaseName, callable $run): array
    {
        $this->lockHeld = true;
        try {
            return $run();
        } finally {
            $this->lockHeld = false;
        }
    }

    protected function ReadSchemaVersionWithCredentials(string $user, string $password): SchemaVersionReading
    {
        $this->versionReadAs[] = $user;
        $this->lockHeldAtEachStep[] = $this->lockHeld;

        return $this->installedSchema;
    }

    protected function ExecuteScript(
        string $hostname,
        string $database_name,
        string $db_user,
        string $db_password,
        MySqlScript $script,
        bool $inTransaction = false,
    ): InstallationResult {
        $path = $script->Name();
        $name = basename(path: dirname(path: $path)) . '/' . basename(path: $path);
        $this->executedScripts[] = $name;
        $this->lockHeldAtEachStep[] = $this->lockHeld;
        if ($inTransaction) {
            $this->scriptsRunInATransaction[] = $name;
        }

        $result = new InstallationResult(taskName: $path);
        if (in_array(needle: $name, haystack: $this->failingScripts, strict: true)) {
            $result->SetFailure(message: 'This script was made to fail.');
        } else {
            $result->SetResult(sqlErrorCode: 0, sqlErrorText: null, sqlStmt: null);
        }

        return $result;
    }
}
