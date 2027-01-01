<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Application\Admin;

use ColumnNames;
use Database;
use DatabaseException;
use LibreBooking\Application\Admin\AdminWarning;
use LibreBooking\Application\Admin\DatabaseSchemaCheck;
use LibreBooking\Database\SchemaVersion;
use TestBase;

class DatabaseSchemaCheckTest extends TestBase
{
    public function testAnOlderDatabaseNeedsTheUpgrade(): void
    {
        $this->db->SetRows([[ColumnNames::VERSION_NUMBER => '4.0']]);

        $this->assertEquals(
            [new AdminWarning(messageKey: 'DatabaseUpgradePendingWarning', linkPath: 'install/', linkKey: 'DatabaseUpgradeLink')],
            (new DatabaseSchemaCheck(database: $this->db))->warnings()
        );
    }

    public function testTheRequiredVersionIsFine(): void
    {
        $this->db->SetRows([[ColumnNames::VERSION_NUMBER => (string)SchemaVersion::REQUIRED]]);

        $this->assertSame([], (new DatabaseSchemaCheck(database: $this->db))->warnings());
    }

    public function testANewerDatabaseIsFine(): void
    {
        $this->db->SetRows([[ColumnNames::VERSION_NUMBER => (string)(SchemaVersion::REQUIRED + 1)]]);

        $this->assertSame([], (new DatabaseSchemaCheck(database: $this->db))->warnings());
    }

    public function testAnEmptyVersionTableNeedsTheUpgrade(): void
    {
        $this->db->SetRows([]);

        $this->assertEquals(
            [new AdminWarning(messageKey: 'DatabaseUpgradePendingWarning', linkPath: 'install/', linkKey: 'DatabaseUpgradeLink')],
            (new DatabaseSchemaCheck(database: $this->db))->warnings()
        );
    }

    public function testAnUnreadableVersionIsLeftToTheInstaller(): void
    {
        $database = $this->createMock(Database::class);
        $database->method('Query')->willThrowException(new DatabaseException(message: 'Table dbversion does not exist'));

        $this->assertSame([], (new DatabaseSchemaCheck(database: $database))->warnings());
    }
}
