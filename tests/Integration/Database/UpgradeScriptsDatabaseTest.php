<?php

declare(strict_types=1);

require_once(__DIR__ . '/DatabaseTestCase.php');
require_once(__DIR__ . '/InstallerThatRunsSingleScripts.php');

/**
 * Every statement of an upgrade is written so that it is safe to run again:
 * after a failure the installer applies the whole version again. This runs
 * each upgrade script once more on the test database, which records every
 * version already.
 *
 * The installer skips a version that is recorded, so the scripts are run one
 * by one, the way the installer runs a script. That an upgrade is applied
 * again when its version is not recorded is tested in InstallerDatabaseTest.
 */
class UpgradeScriptsDatabaseTest extends DatabaseTestCase
{
    private const SCHEMA_SCRIPT = 'schema.sql';
    private const DATA_SCRIPT = 'data.sql';

    public function testEveryUpgradeScriptCanBeRunAgain(): void
    {
        $this->requireLoadedSchema();
        $versionsBefore = $this->versionRowCounts();
        $tableRowsBefore = $this->tableRowCounts();
        $tablesBefore = $this->tableDefinitions();

        $upgradeDirs = glob(pattern: ROOT_DIR . 'database_schema/upgrades/*', flags: GLOB_ONLYDIR);
        $this->assertNotEmpty($upgradeDirs, 'Expected at least one upgrade');
        usort(
            array: $upgradeDirs,
            callback: static fn (string $one, string $other): int => (float)basename(path: $one) <=> (float)basename(path: $other),
        );

        $installer = new InstallerThatRunsSingleScripts(scriptUser: $this->dbUser, scriptPassword: $this->dbPassword);
        foreach ($upgradeDirs as $upgradeDir) {
            // The installer runs a data script in a transaction.
            foreach ([self::SCHEMA_SCRIPT => false, self::DATA_SCRIPT => true] as $script => $inTransaction) {
                $result = $installer->RunScript(
                    hostSpec: $this->dbHost . ':' . $this->dbPort,
                    databaseName: $this->dbName,
                    path: $upgradeDir . '/' . $script,
                    inTransaction: $inTransaction,
                );

                $this->assertTrue(
                    $result->WasSuccessful(),
                    $result->taskName . ': ' . $result->sqlErrorText . "\n" . $result->sqlText
                );
            }
        }

        // dbversion has no unique constraint, so a missing "WHERE NOT EXISTS" guard
        // would add a duplicate row rather than fail; compare every version's count.
        $this->assertSame($versionsBefore, $this->versionRowCounts());
        // Running an upgrade again must not insert any data again, in any table.
        $this->assertSame($tableRowsBefore, $this->tableRowCounts());
        $this->assertSame($tablesBefore, $this->tableDefinitions());
    }

    /**
     * @return array<string, int> row count per dbversion version_number
     */
    private function versionRowCounts(): array
    {
        $reader = $this->realDatabase()->Query(new AdHocCommand(
            'SELECT `version_number`, COUNT(*) AS `row_count` FROM `dbversion` GROUP BY `version_number` ORDER BY `version_number`'
        ));

        $counts = [];
        while ($row = $reader->GetRow()) {
            $counts[(string)$row['version_number']] = (int)$row['row_count'];
        }

        return $counts;
    }

    /**
     * @return string[] the names of all tables, sorted
     */
    private function tableNames(): array
    {
        $reader = $this->realDatabase()->Query(new AdHocCommand('SHOW TABLES'));

        $tables = [];
        while ($row = $reader->GetRow()) {
            $tables[] = (string)reset($row);
        }
        sort($tables);

        return $tables;
    }

    /**
     * @return array<string, int> row count per table
     */
    private function tableRowCounts(): array
    {
        $database = $this->realDatabase();

        $counts = [];
        foreach ($this->tableNames() as $table) {
            $countRow = $database->Query(new AdHocCommand('SELECT COUNT(*) AS `row_count` FROM `' . $table . '`'))->GetRow();
            $counts[$table] = (int)$countRow['row_count'];
        }

        return $counts;
    }

    /**
     * @return array<string, string> the CREATE TABLE statement per table
     */
    private function tableDefinitions(): array
    {
        $database = $this->realDatabase();

        $definitions = [];
        foreach ($this->tableNames() as $table) {
            $row = $database->Query(new AdHocCommand('SHOW CREATE TABLE `' . $table . '`'))->GetRow();
            // An insert that is rolled back still moves the counter on.
            $definitions[$table] = (string)preg_replace(
                pattern: '/ AUTO_INCREMENT=\d+/',
                replacement: '',
                subject: (string)$row['Create Table'],
            );
        }

        return $definitions;
    }
}
