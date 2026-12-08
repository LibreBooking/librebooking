<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Database;

use LibreBooking\Database\SchemaVersionReading;
use LibreBooking\Database\SchemaVersionState;
use LibreBooking\Database\SchemaVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SchemaVersionReadingTest extends TestCase
{
    private const float BELOW_MINIMUM = 2.7;
    private const float ABOVE_MINIMUM = 4.0;

    public function testTheMinimumVersionIsUpgradable(): void
    {
        $installedSchema = SchemaVersionReading::recorded(version: SchemaVersion::MINIMUM_UPGRADABLE);

        $this->assertSame(SchemaVersionState::Recorded, $installedSchema->state);
        $this->assertSame(SchemaVersion::MINIMUM_UPGRADABLE, $installedSchema->upgradableVersion());
    }

    public function testANewerVersionIsUpgradable(): void
    {
        $this->assertSame(self::ABOVE_MINIMUM, SchemaVersionReading::recorded(version: self::ABOVE_MINIMUM)->upgradableVersion());
    }

    public function testAVersionBelowTheMinimumIsNotUpgradable(): void
    {
        $installedSchema = SchemaVersionReading::recorded(version: self::BELOW_MINIMUM);

        $this->assertSame(self::BELOW_MINIMUM, $installedSchema->version);
        $this->assertNull($installedSchema->upgradableVersion());
    }

    #[DataProvider('statesWithoutAVersion')]
    public function testAReadingWithoutAVersionIsNotUpgradable(SchemaVersionState $state): void
    {
        $installedSchema = SchemaVersionReading::without(state: $state);

        $this->assertSame($state, $installedSchema->state);
        $this->assertNull($installedSchema->version);
        $this->assertNull($installedSchema->upgradableVersion());
    }

    /**
     * @return array<string, array{SchemaVersionState}>
     */
    public static function statesWithoutAVersion(): array
    {
        return [
            'unreadable' => [SchemaVersionState::Unreadable],
            'no tables' => [SchemaVersionState::NoTables],
            'version table missing' => [SchemaVersionState::VersionTableMissing],
            'version table empty' => [SchemaVersionState::VersionTableEmpty],
        ];
    }

    public function testARecordedReadingNeedsItsVersion(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SchemaVersionReading::without(state: SchemaVersionState::Recorded);
    }
}
