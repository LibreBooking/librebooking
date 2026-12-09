<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Database;

use LibreBooking\Database\SchemaVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SchemaVersionTest extends TestCase
{
    private const string UPGRADES = __DIR__ . '/../../../database_schema/upgrades';
    private const string ONE_DIGIT_AFTER_THE_POINT = '/^\d+\.\d$/D';
    private const float NEWER_THAN_REQUIRED = SchemaVersion::REQUIRED + 1.0;
    private const float WHOLE_NUMBER_VERSION = 4.0;

    public function testTheRequiredVersionIsTheNewestUpgrade(): void
    {
        $versions = array_map(
            callback: static fn (string $name): float => (float)$name,
            array: $this->upgradeDirectoryNames(),
        );

        $this->assertSame(
            max($versions),
            SchemaVersion::REQUIRED,
            'Set SchemaVersion::REQUIRED to the newest directory under database_schema/upgrades/'
        );
    }

    /**
     * The dbversion table stores the version as a DOUBLE, so 4.10 would be
     * the same version as 4.1.
     */
    public function testEveryUpgradeVersionHasOneDigitAfterThePoint(): void
    {
        foreach ($this->upgradeDirectoryNames() as $name) {
            $this->assertMatchesRegularExpression(self::ONE_DIGIT_AFTER_THE_POINT, $name);
        }
    }

    #[DataProvider('recordedVersions')]
    public function testOnlyADatabaseAtTheRequiredVersionOrNewerIsCurrent(?float $recorded, bool $current): void
    {
        $this->assertSame($current, SchemaVersion::isCurrent(recorded: $recorded));
    }

    /**
     * @return array<string, array{float|null, bool}>
     */
    public static function recordedVersions(): array
    {
        return [
            'no recorded version' => [null, false],
            'the oldest version that can be upgraded' => [SchemaVersion::MINIMUM_UPGRADABLE, false],
            'the required version' => [SchemaVersion::REQUIRED, true],
            'the required version as the database returns it' => [(float)(string)SchemaVersion::REQUIRED, true],
            'a newer version' => [self::NEWER_THAN_REQUIRED, true],
        ];
    }

    #[DataProvider('labels')]
    public function testAVersionIsLabelledAsItsUpgradeDirectory(float $version, string $label): void
    {
        $this->assertSame($label, SchemaVersion::label(version: $version));
    }

    /**
     * @return array<string, array{float, string}>
     */
    public static function labels(): array
    {
        return [
            'a whole number' => [self::WHOLE_NUMBER_VERSION, '4.0'],
            'a version with a digit after the point' => [SchemaVersion::MINIMUM_UPGRADABLE, '2.8'],
        ];
    }

    /**
     * @return non-empty-list<string>
     */
    private function upgradeDirectoryNames(): array
    {
        $directories = glob(pattern: self::UPGRADES . '/*', flags: GLOB_ONLYDIR);
        $this->assertNotEmpty($directories);

        return array_map(callback: basename(...), array: $directories);
    }
}
