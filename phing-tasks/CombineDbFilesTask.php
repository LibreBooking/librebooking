<?php

/**
 * Writes the one-file SQL imports of a release package, for people who set
 * up or upgrade the database by hand:
 *
 * - full-install.sql: the baseline schema and data, followed by every upgrade
 * - upgrades/<version>/upgrade.sql: the schema and data script of one upgrade
 *
 * The scripts the web installer reads are left as they are, so that it works
 * the same way from a package and from a source checkout.
 */
class CombineDbFilesTask
{
    private const BASELINE_FILES = ['create-schema.sql', 'create-data.sql'];
    private const UPGRADE_FILES = ['schema.sql', 'data.sql'];
    private const FULL_INSTALL_FILE = 'full-install.sql';
    private const UPGRADE_FILE = 'upgrade.sql';
    private const SEPARATOR = "\n\n";

    private $schemaDir = null;

    public function setSchemadir($schemadir)
    {
        $this->schemaDir = $schemadir;
    }

    /**
     * The main entry point method.
     */
    public function main()
    {
        $fullInstall = [];
        foreach (self::BASELINE_FILES as $file) {
            $fullInstall[] = $this->GetFullSql("{$this->schemaDir}/$file");
        }

        foreach ($this->UpgradeVersions() as $version) {
            print("Combining database files for version $version\n");

            $upgrade = [];
            foreach (self::UPGRADE_FILES as $file) {
                $upgrade[] = $this->GetFullSql("{$this->schemaDir}/upgrades/$version/$file");
            }
            $combined = implode(separator: self::SEPARATOR, array: $upgrade);

            $this->Write(path: "{$this->schemaDir}/upgrades/$version/" . self::UPGRADE_FILE, sql: $combined);
            $fullInstall[] = "-- UPGRADE TO VERSION $version" . self::SEPARATOR . $combined;
        }

        $this->Write(
            path: "{$this->schemaDir}/" . self::FULL_INSTALL_FILE,
            sql: implode(separator: self::SEPARATOR, array: $fullInstall),
        );
    }

    /**
     * @return string[] the upgrade directory names, oldest first
     */
    private function UpgradeVersions()
    {
        $upgradeDir = "{$this->schemaDir}/upgrades";

        print("Searching $upgradeDir for upgrade directories\n");

        $versions = [];
        foreach (scandir($upgradeDir) as $entry) {
            if (!str_starts_with($entry, '.') && is_dir("$upgradeDir/$entry")) {
                $versions[] = $entry;
            }
        }
        usort($versions, [$this, 'SortDirectories']);

        return $versions;
    }

    private function GetFullSql($file)
    {
        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new RuntimeException("Cannot read $file");
        }

        return rtrim($sql);
    }

    private function Write(string $path, string $sql): void
    {
        if (file_put_contents(filename: $path, data: $sql . "\n") === false) {
            throw new RuntimeException("Cannot write $path");
        }
    }

    private function SortDirectories($dir1, $dir2)
    {
        $d1 = floatval($dir1);
        $d2 = floatval($dir2);
        return $d1 <=> $d2;
    }
}

if (PHP_SAPI === 'cli' && isset($argv, $argc)) {
    if ($argc < 2 || in_array('--help', $argv) || in_array('-h', $argv)) {
        echo "Usage: php {$argv[0]} <schema_dir>\n";
        echo "\n";
        echo "Arguments:\n";
        echo "  schema_dir   - The database_schema directory of the staged release\n";
        exit($argc < 2 ? 1 : 0);
    }

    $task = new CombineDbFilesTask();
    $task->setSchemadir($argv[1]);
    $task->main();
}
