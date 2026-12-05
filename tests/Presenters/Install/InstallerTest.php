<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/Install/Installer.php');

class InstallerTest extends TestBase
{
    private const MYSQL_MAX_LOCK_NAME_LENGTH = 64;
    private const MYSQL_MAX_DATABASE_NAME_LENGTH = 64;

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
}
