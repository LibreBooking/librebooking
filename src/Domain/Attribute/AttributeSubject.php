<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

/**
 * What an attribute is entered for, with the ids it has in each scope dimension.
 */
final class AttributeSubject
{
    /**
     * @param array<string, list<int>> $ids by ScopeDimension value
     */
    private function __construct(private readonly array $ids)
    {
    }

    public static function forUser(?int $userId): self
    {
        return new self(ids: [ScopeDimension::User->value => self::known(ids: [$userId])]);
    }

    public static function forResource(?int $resourceId, ?int $resourceTypeId, ?int $scheduleId): self
    {
        return new self(ids: [
            ScopeDimension::Resource->value => self::known(ids: [$resourceId]),
            ScopeDimension::ResourceType->value => self::known(ids: [$resourceTypeId]),
            ScopeDimension::Schedule->value => self::known(ids: [$scheduleId]),
        ]);
    }

    public static function forResourceType(?int $resourceTypeId): self
    {
        return new self(ids: [ScopeDimension::ResourceType->value => self::known(ids: [$resourceTypeId])]);
    }

    /**
     * @param int[] $resourceIds the booked resources
     * @param int[] $resourceTypeIds their resource types
     * @param int[] $scheduleIds their schedules
     */
    public static function forReservation(?int $ownerId, array $resourceIds, array $resourceTypeIds, array $scheduleIds): self
    {
        return new self(ids: [
            ScopeDimension::User->value => self::known(ids: [$ownerId]),
            ScopeDimension::Resource->value => self::known(ids: $resourceIds),
            ScopeDimension::ResourceType->value => self::known(ids: $resourceTypeIds),
            ScopeDimension::Schedule->value => self::known(ids: $scheduleIds),
        ]);
    }

    /**
     * @return list<int>
     */
    public function ids(ScopeDimension $dimension): array
    {
        return $this->ids[$dimension->value] ?? [];
    }

    /**
     * @param array<int|null> $ids
     * @return list<int> without null and 0, which name no entity
     */
    private static function known(array $ids): array
    {
        return array_values(array_map(callback: intval(...), array: array_filter(array: $ids, callback: static fn (?int $id): bool => $id !== null && $id > 0)));
    }
}
