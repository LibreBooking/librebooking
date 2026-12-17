<?php

declare(strict_types=1);

use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeSubject;
use LibreBooking\Domain\Attribute\ScopeCase;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeCategory;

require_once(__DIR__ . '/DatabaseTestCase.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'tests/fakes/namespace.php');
require_once(ROOT_DIR . 'Presenters/Admin/ManageSchedulesPresenter.php');

/**
 * Attribute values and limit entries are deleted with their user, resource,
 * resource type or reservation series, in a real database. Every row a test
 * adds is deleted afterwards.
 */
class AttributeValueCleanupDatabaseTest extends DatabaseTestCase
{
    private const EXISTING_USER = 1;
    private const EXISTING_RESOURCE = 1;
    private const SCHEDULE = 1;

    private Database $database;
    private AttributeRepository $attributes;
    /**
     * @var list<int>
     */
    private array $addedAttributes = [];
    /**
     * @var array<string, list<int>> the ids this test added, by table and id column
     */
    private array $added = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->requireLoadedSchema();

        $this->database = $this->realDatabase();
        ServiceLocator::SetDatabase($this->database);
        $this->attributes = new AttributeRepository();
    }

    public function tearDown(): void
    {
        if (isset($this->database)) {
            // Deleting an attribute also deletes its values and its scope.
            foreach ($this->addedAttributes as $id) {
                $this->attributes->DeleteById(attributeId: $id);
            }
            foreach ($this->added as $tableAndColumn => $ids) {
                [$table, $column] = explode(separator: '.', string: $tableAndColumn);
                $this->database->Execute(new AdHocCommand(
                    sprintf('DELETE FROM `%s` WHERE `%s` IN (%s)', $table, $column, implode(separator: ',', array: $ids))
                ));
            }
        }
        ServiceLocator::SetDatabase(new FakeDatabase());
        parent::tearDown();
    }

    public function testDeletingAUserDeletesItsValues(): void
    {
        $userAttribute = $this->attribute(category: AttributeCategory::User->value);
        $reservationAttribute = $this->attribute(category: AttributeCategory::Reservation->value);
        $user = $this->user();
        $usersSeries = $this->series(ownerId: $user, resourceId: self::EXISTING_RESOURCE);
        $otherSeries = $this->series(ownerId: self::EXISTING_USER, resourceId: self::EXISTING_RESOURCE);
        $this->value(attributeId: $userAttribute, entityId: $user, category: AttributeCategory::User->value);
        $this->value(attributeId: $userAttribute, entityId: self::EXISTING_USER, category: AttributeCategory::User->value);
        $this->value(attributeId: $reservationAttribute, entityId: $usersSeries, category: AttributeCategory::Reservation->value);
        $this->value(attributeId: $reservationAttribute, entityId: $otherSeries, category: AttributeCategory::Reservation->value);

        (new UserRepository())->DeleteById($user);

        $this->assertSame([self::EXISTING_USER], $this->valueEntityIds(attributeId: $userAttribute));
        // The user's reservations go with the user (foreign key cascade).
        $this->assertSame([$otherSeries], $this->valueEntityIds(attributeId: $reservationAttribute));
    }

    public function testDeletingAResourceDeletesItsValuesAndItsReservationsValues(): void
    {
        $resourceAttribute = $this->attribute(category: AttributeCategory::Resource->value);
        $reservationAttribute = $this->attribute(category: AttributeCategory::Reservation->value);
        $resource = $this->resource();
        $resourcesSeries = $this->series(ownerId: self::EXISTING_USER, resourceId: $resource);
        $otherSeries = $this->series(ownerId: self::EXISTING_USER, resourceId: self::EXISTING_RESOURCE);
        $this->value(attributeId: $resourceAttribute, entityId: $resource, category: AttributeCategory::Resource->value);
        $this->value(attributeId: $resourceAttribute, entityId: self::EXISTING_RESOURCE, category: AttributeCategory::Resource->value);
        $this->value(attributeId: $reservationAttribute, entityId: $resourcesSeries, category: AttributeCategory::Reservation->value);
        $this->value(attributeId: $reservationAttribute, entityId: $otherSeries, category: AttributeCategory::Reservation->value);

        (new ResourceRepository())->Delete(new FakeBookableResource($resource));

        $this->assertSame([self::EXISTING_RESOURCE], $this->valueEntityIds(attributeId: $resourceAttribute));
        $this->assertSame([$otherSeries], $this->valueEntityIds(attributeId: $reservationAttribute));
    }

    public function testDeletingAResourceTypeDeletesItsValues(): void
    {
        $typeAttribute = $this->attribute(category: AttributeCategory::ResourceType->value);
        $type = $this->resourceType();
        $otherType = $this->resourceType();
        $this->value(attributeId: $typeAttribute, entityId: $type, category: AttributeCategory::ResourceType->value);
        $this->value(attributeId: $typeAttribute, entityId: $otherType, category: AttributeCategory::ResourceType->value);

        (new ResourceRepository())->RemoveResourceType($type);

        $this->assertSame([$otherType], $this->valueEntityIds(attributeId: $typeAttribute));
    }

    /**
     * Pinning test: a soft delete only changes the status, and a resource
     * delete removes only the values of the series deleted with it.
     */
    public function testASoftDeletedReservationKeepsItsValues(): void
    {
        $reservationAttribute = $this->attribute(category: AttributeCategory::Reservation->value);
        $series = $this->series(ownerId: self::EXISTING_USER, resourceId: self::EXISTING_RESOURCE);
        $this->value(attributeId: $reservationAttribute, entityId: $series, category: AttributeCategory::Reservation->value);

        $this->database->Execute(new DeleteSeriesCommand(seriesId: $series, dateModified: Date::Now(), lastActionBy: self::EXISTING_USER));
        (new ResourceRepository())->Delete(new FakeBookableResource($this->resource()));

        $this->assertSame([$series], $this->valueEntityIds(attributeId: $reservationAttribute));
    }

    /**
     * The last id of a limit stays: without it, the limit would be empty and
     * the attribute would apply to every user.
     */
    public function testDeletingOneOfTwoScopedUsersRemovesOnlyItsId(): void
    {
        $user = $this->user();
        $attribute = $this->attribute(category: AttributeCategory::User->value, entityIds: [$user, self::EXISTING_USER]);
        $onlyThisUser = $this->attribute(category: AttributeCategory::User->value, entityIds: [$user]);

        (new UserRepository())->DeleteById($user);

        $this->assertSame([self::EXISTING_USER], $this->scopeEntityIds(attributeId: $attribute));
        $this->assertSame([$user], $this->scopeEntityIds(attributeId: $onlyThisUser));
        $this->assertFalse($this->attributes->LoadById($onlyThisUser)->Definition()->scope->appliesTo(subject: AttributeSubject::forUser(userId: self::EXISTING_USER)));
    }

    /**
     * The last id stays per case: the other case has another id, but
     * removing the id from the first case would make that case empty.
     */
    public function testDeletingTheLastIdOfACaseKeepsThatCase(): void
    {
        $user = $this->user();
        $id = $this->attribute(category: AttributeCategory::User->value);
        $attribute = $this->attributes->LoadById($id);
        $attribute->ChangeScope(scope: new AttributeScope(cases: [
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [$user])]),
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [$user, self::EXISTING_USER])]),
        ]));
        $this->attributes->Update($attribute);

        (new UserRepository())->DeleteById($user);

        $cases = $this->attributes->LoadById($id)->Scope()->cases;
        $this->assertCount(2, $cases);
        $this->assertSame([$user], $cases[0]->condition(dimension: ScopeDimension::User)?->ids);
        $this->assertSame([self::EXISTING_USER], $cases[1]->condition(dimension: ScopeDimension::User)?->ids);
    }

    public function testDeletingAGroupRemovesItsIdFromLimits(): void
    {
        $deleted = $this->group();
        $kept = $this->group();
        $twoGroups = $this->groupAttribute(groupIds: [$deleted, $kept]);
        $this->assertSame([['group' => ['Cleanup group ' . $deleted, 'Cleanup group ' . $kept]]], $this->attributes->LoadById($twoGroups)->ScopeDescriptions());

        (new GroupRepository())->Remove(new Group(id: $deleted, name: ''));

        $this->assertSame([$kept], $this->scopeEntityIds(attributeId: $twoGroups));
    }

    public function testDeletingAScheduleCleansUpItsHiddenResources(): void
    {
        $schedule = $this->schedule();
        $hidden = $this->resource(scheduleId: $schedule, status: ResourceStatus::HIDDEN);
        $values = $this->attribute(category: AttributeCategory::Resource->value);
        $twoResources = $this->attribute(category: AttributeCategory::Resource->value, entityIds: [$hidden, self::EXISTING_RESOURCE]);
        $onlyTheHidden = $this->attribute(category: AttributeCategory::Resource->value, entityIds: [$hidden]);
        $this->value(attributeId: $values, entityId: $hidden, category: AttributeCategory::Resource->value);
        $this->value(attributeId: $values, entityId: self::EXISTING_RESOURCE, category: AttributeCategory::Resource->value);

        $this->deleteSchedule(scheduleId: $schedule);

        $this->assertSame([self::EXISTING_RESOURCE], $this->valueEntityIds(attributeId: $values));
        $this->assertSame([self::EXISTING_RESOURCE], $this->scopeEntityIds(attributeId: $twoResources));
        // The last id stays, so that the limit matches nobody.
        $this->assertSame([$hidden], $this->scopeEntityIds(attributeId: $onlyTheHidden));
    }

    public function testDeletingAScheduleRemovesItFromLimits(): void
    {
        $schedule = $this->schedule();
        $twoSchedules = $this->limitedAttribute(dimension: ScopeDimension::Schedule, ids: [$schedule, self::SCHEDULE]);

        $this->deleteSchedule(scheduleId: $schedule);

        $this->assertSame([self::SCHEDULE], $this->scopeEntityIds(attributeId: $twoSchedules));
    }

    private function deleteSchedule(int $scheduleId): void
    {
        (new ManageScheduleService(new ScheduleRepository(), new ResourceRepository()))->Delete($scheduleId, self::SCHEDULE);
    }

    private function schedule(): int
    {
        return $this->insert(
            table: 'schedules',
            column: 'schedule_id',
            sql: "INSERT INTO `schedules` (`name`, `isdefault`, `weekdaystart`, `daysvisible`, `layout_id`)
                VALUES ('" . uniqid(prefix: 'cleanup') . "', 0, 0, 7, (SELECT `layout_id` FROM `schedules` WHERE `schedule_id` = " . self::SCHEDULE . '))'
        );
    }

    /**
     * @param int[] $ids
     */
    private function limitedAttribute(ScopeDimension $dimension, array $ids): int
    {
        $id = $this->attribute(category: AttributeCategory::Resource->value);
        $attribute = $this->attributes->LoadById($id);
        $attribute->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: $dimension, ids: $ids)]));
        $this->attributes->Update($attribute);

        return $id;
    }

    /**
     * @param int[] $groupIds
     */
    private function groupAttribute(array $groupIds): int
    {
        $id = $this->attribute(category: AttributeCategory::User->value);
        $attribute = $this->attributes->LoadById($id);
        $attribute->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: $groupIds)]));
        $this->attributes->Update($attribute);

        return $id;
    }

    private function group(): int
    {
        $id = $this->insert(table: 'groups', column: 'group_id', sql: "INSERT INTO `groups` (`name`) VALUES ('Cleanup group')");
        $this->database->Execute(new AdHocCommand("UPDATE `groups` SET `name` = 'Cleanup group {$id}' WHERE `group_id` = {$id}"));

        return $id;
    }

    /**
     * @param int[] $entityIds
     */
    private function attribute(int $category, array $entityIds = []): int
    {
        $id = (int)$this->attributes->Add(attribute: CustomAttribute::Create(
            label: 'Cleanup test ' . uniqid(),
            type: AttributeType::SingleLineText->value,
            category: $category,
            regex: null,
            required: false,
            possibleValues: null,
            sortOrder: 1,
            entityIds: $entityIds
        ));
        $this->addedAttributes[] = $id;

        return $id;
    }

    private function user(): int
    {
        return $this->insert(
            table: 'users',
            column: 'user_id',
            sql: "INSERT INTO `users` (`fname`, `lname`, `username`, `email`, `password`, `salt`, `timezone`, `language`, `date_created`, `status_id`)
                VALUES ('Cleanup', 'Test', '" . uniqid(prefix: 'cleanup') . "', 'user@example.com', '', '', 'UTC', 'en_us', NOW(), 1)"
        );
    }

    private function resource(int $scheduleId = self::SCHEDULE, int $status = ResourceStatus::AVAILABLE): int
    {
        return $this->insert(
            table: 'resources',
            column: 'resource_id',
            sql: "INSERT INTO `resources` (`name`, `requires_approval`, `schedule_id`, `status_id`) VALUES ('Cleanup test', 0, {$scheduleId}, {$status})"
        );
    }

    private function resourceType(): int
    {
        return $this->insert(
            table: 'resource_types',
            column: 'resource_type_id',
            sql: "INSERT INTO `resource_types` (`resource_type_name`) VALUES ('" . uniqid(prefix: 'cleanup') . "')"
        );
    }

    private function series(int $ownerId, int $resourceId): int
    {
        $seriesId = $this->insert(
            table: 'reservation_series',
            column: 'series_id',
            sql: 'INSERT INTO `reservation_series` (`date_created`, `allow_participation`, `allow_anon_participation`, `type_id`, `status_id`, `owner_id`)
                VALUES (NOW(), 0, 0, ' . ReservationTypes::Reservation . ', ' . ReservationStatus::Created . ', ' . $ownerId . ')'
        );
        $this->database->Execute(new AdHocCommand(
            'INSERT INTO `reservation_resources` (`series_id`, `resource_id`, `resource_level_id`)
                VALUES (' . $seriesId . ', ' . $resourceId . ', ' . ResourceLevel::Primary . ')'
        ));

        return $seriesId;
    }

    private function value(int $attributeId, int $entityId, int $category): void
    {
        $this->database->Execute(new AddAttributeValueCommand(attributeId: $attributeId, value: 'value', entityId: $entityId, attributeCategory: $category));
    }

    private function insert(string $table, string $column, string $sql): int
    {
        $id = (int)$this->database->ExecuteInsert(new AdHocCommand($sql));
        $this->added[$table . '.' . $column][] = $id;

        return $id;
    }

    /**
     * @return list<int>
     */
    private function valueEntityIds(int $attributeId): array
    {
        return $this->ids(
            sql: 'SELECT `entity_id` FROM `custom_attribute_values` WHERE `custom_attribute_id` = ' . $attributeId . ' ORDER BY `entity_id`'
        );
    }

    /**
     * @return list<int>
     */
    private function scopeEntityIds(int $attributeId): array
    {
        return $this->ids(
            sql: 'SELECT `entity_id` FROM `custom_attribute_scope` WHERE `custom_attribute_id` = ' . $attributeId . ' ORDER BY `entity_id`'
        );
    }

    /**
     * @return list<int>
     */
    private function ids(string $sql): array
    {
        $reader = $this->database->Query(new AdHocCommand($sql));

        $ids = [];
        while ($row = $reader->GetRow()) {
            $ids[] = (int)$row['entity_id'];
        }
        $reader->Free();

        return $ids;
    }
}
