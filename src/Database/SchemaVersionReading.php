<?php

declare(strict_types=1);

namespace LibreBooking\Database;

/**
 * The result of reading the recorded schema version of a database, without
 * any guessed value: a version is only present when one was actually read.
 */
final readonly class SchemaVersionReading
{
    private function __construct(
        public SchemaVersionState $state,
        public ?float $version,
    ) {
    }

    /**
     * A reading that found no version.
     */
    public static function without(SchemaVersionState $state): self
    {
        if ($state === SchemaVersionState::Recorded) {
            throw new \InvalidArgumentException('A recorded schema version needs its version number.');
        }

        return new self(state: $state, version: null);
    }

    /**
     * @param float $version the highest version in the dbversion table
     */
    public static function recorded(float $version): self
    {
        return new self(state: SchemaVersionState::Recorded, version: $version);
    }

    /**
     * The recorded version when this release can upgrade from it, otherwise null.
     */
    public function upgradableVersion(): ?float
    {
        if ($this->version === null || $this->version < SchemaVersion::MINIMUM_UPGRADABLE) {
            return null;
        }

        return $this->version;
    }
}
