<?php

declare(strict_types=1);

use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeType;

require_once(__DIR__ . '/DatabaseTestCase.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Admin/namespace.php');
require_once(ROOT_DIR . 'Pages/Admin/ManageResourcesPage.php');
require_once(ROOT_DIR . 'tests/fakes/namespace.php');

/**
 * The attribute filter in a real database: users here, plus the list queries
 * of users, resources and reservations. Every row a test adds is deleted
 * afterwards.
 */
class AttributeFilterDatabaseTest extends DatabaseTestCase
{
    private const EXISTING_USER = 1;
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
            foreach ($this->addedAttributes as $id) {
                $this->attributes->DeleteById(attributeId: $id);
            }
            foreach (array_reverse(array: $this->added) as $tableAndColumn => $ids) {
                [$table, $column] = explode(separator: '.', string: $tableAndColumn);
                $this->database->Execute(new AdHocCommand(
                    sprintf('DELETE FROM `%s` WHERE `%s` IN (%s)', $table, $column, implode(separator: ',', array: $ids))
                ));
            }
        }
        ServiceLocator::SetDatabase(new FakeDatabase());
        parent::tearDown();
    }

    public function testCheckboxNoIncludesEntitiesWithoutAValue(): void
    {
        $checkbox = $this->attribute(type: AttributeType::Checkbox->value);
        [$ticked, $unticked, $none] = [$this->user(), $this->user(), $this->user()];
        $this->value(attribute: $checkbox, entityId: $ticked, value: '1');
        $this->value(attribute: $checkbox, entityId: $unticked, value: '0');

        $this->assertSame([$unticked, $none], $this->matchingUsers(values: [$checkbox => '0']));
        $this->assertSame([$ticked], $this->matchingUsers(values: [$checkbox => '1']));
    }

    public function testTheFilterIsLimitedToTheCategory(): void
    {
        $text = $this->attribute(type: AttributeType::SingleLineText->value);
        $checkbox = $this->attribute(type: AttributeType::Checkbox->value);
        [$user, $other] = [$this->user(), $this->user()];
        // stray values of another category for the same entity ids
        $this->value(attribute: $text, entityId: $other, value: 'match', category: AttributeCategory::Resource->value);
        $this->value(attribute: $checkbox, entityId: $user, value: '1', category: AttributeCategory::Resource->value);

        $this->assertSame([], $this->matchingUsers(values: [$text => 'match']));
        $this->assertSame([$user, $other], $this->matchingUsers(values: [$checkbox => '0']));
    }

    public function testTextTakesWildcardsLiterally(): void
    {
        $text = $this->attribute(type: AttributeType::SingleLineText->value);
        [$percent, $underscore, $backslash, $other] = [$this->user(), $this->user(), $this->user(), $this->user()];
        $this->value(attribute: $text, entityId: $percent, value: 'about 50% off');
        // also in another case
        $this->value(attribute: $text, entityId: $underscore, value: 'A_B');
        $this->value(attribute: $text, entityId: $backslash, value: 'C:\\temp');
        $this->value(attribute: $text, entityId: $other, value: '500 axb');

        $this->assertSame([$percent], $this->matchingUsers(values: [$text => '0%']));
        $this->assertSame([$underscore], $this->matchingUsers(values: [$text => 'a_b']));
        $this->assertSame([$backslash], $this->matchingUsers(values: [$text => ':\\t']));
    }

    public function testSeveralAttributesAllMustMatch(): void
    {
        $select = $this->attribute(type: AttributeType::Select->value, possibleValues: 'a,b');
        $checkbox = $this->attribute(type: AttributeType::Checkbox->value);
        [$both, $selectOnly, $checkboxOnly] = [$this->user(), $this->user(), $this->user()];
        $this->value(attribute: $select, entityId: $both, value: 'a');
        $this->value(attribute: $checkbox, entityId: $both, value: '1');
        $this->value(attribute: $select, entityId: $selectOnly, value: 'a');
        $this->value(attribute: $checkbox, entityId: $checkboxOnly, value: '1');

        $this->assertSame([$both], $this->matchingUsers(values: [$select => 'a', $checkbox => '1']));
    }

    public function testTheListQueriesFilterByAttributes(): void
    {
        $userText = $this->attribute(type: AttributeType::SingleLineText->value);
        $user = $this->user();
        $this->value(attribute: $userText, entityId: $user, value: 'listed user');
        $userFilter = new UserFilter(attributeValues: [$userText => 'listed'], attributeDefinitions: [$this->attributes->LoadById($userText)]);
        $users = (new UserRepository())->GetList(pageNumber: null, pageSize: null, filter: $userFilter->GetFilter());
        $this->assertSame([$user], array_map(callback: static fn (UserItemView $u): int => (int) $u->Id, array: $users->Results()));

        $resourceText = $this->attribute(type: AttributeType::SingleLineText->value, category: AttributeCategory::Resource->value);
        $resource = $this->resource();
        $this->value(attribute: $resourceText, entityId: $resource, value: 'listed resource', category: AttributeCategory::Resource->value);
        $resourceFilter = new ResourceFilterValues();
        $resourceFilter->SetAttributes(values: [$resourceText => 'listed']);
        $resources = (new ResourceRepository())->GetList(pageNumber: null, pageSize: null, filter: $resourceFilter->AsFilter(customAttributes: [$this->attributes->LoadById($resourceText)]));
        $this->assertSame([$resource], array_map(callback: static fn (BookableResource $r): int => (int) $r->GetId(), array: $resources->Results()));

        $reservationCheckbox = $this->attribute(type: AttributeType::Checkbox->value, category: AttributeCategory::Reservation->value);
        $ticked = $this->series(resourceId: $resource);
        $unticked = $this->series(resourceId: $resource);
        $this->value(attribute: $reservationCheckbox, entityId: $ticked, value: '1', category: AttributeCategory::Reservation->value);
        $reservationFilter = new ReservationFilter(
            resourceId: $resource,
            attributeValues: [$reservationCheckbox => '0'],
            attributeDefinitions: [$this->attributes->LoadById($reservationCheckbox)],
        );
        $reservations = (new ReservationViewRepository())->GetList(pageNumber: null, pageSize: null, filter: $reservationFilter->GetFilter());
        $this->assertSame([$unticked], array_map(callback: static fn (ReservationItemView $r): int => (int) $r->SeriesId, array: $reservations->Results()));
    }

    /**
     * @param array<int, string> $values
     * @return list<int> the users this test added that match, in id order
     */
    private function matchingUsers(array $values): array
    {
        $definitions = array_map(callback: fn (int $id): CustomAttribute => $this->attributes->LoadById($id), array: array_keys($values));
        $filter = AttributeFilter::Create(entityColumn: '`u`.`user_id`', category: AttributeCategory::User, values: $values, definitions: $definitions);
        $this->assertNotNull($filter);

        $users = implode(separator: ',', array: $this->added['users.user_id']);
        $reader = $this->database->Query(new FilterCommand(
            baseCommand: new AdHocCommand("SELECT `u`.`user_id` FROM `users` `u` WHERE `u`.`user_id` IN ({$users}) ORDER BY `u`.`user_id`"),
            filter: $filter
        ));
        $ids = [];
        while ($row = $reader->GetRow()) {
            $ids[] = (int) $row['user_id'];
        }
        $reader->Free();

        return $ids;
    }

    private function attribute(int $type, int $category = AttributeCategory::User->value, ?string $possibleValues = null): int
    {
        $id = (int) $this->attributes->Add(attribute: CustomAttribute::Create(
            label: 'Filter test ' . uniqid(),
            type: $type,
            category: $category,
            regex: null,
            required: false,
            possibleValues: $possibleValues,
            sortOrder: 1,
        ));
        $this->addedAttributes[] = $id;

        return $id;
    }

    private function value(int $attribute, int $entityId, string $value, int $category = AttributeCategory::User->value): void
    {
        $this->database->Execute(new AddAttributeValueCommand(attributeId: $attribute, value: $value, entityId: $entityId, attributeCategory: $category));
    }

    private function user(): int
    {
        return $this->insert(
            table: 'users',
            column: 'user_id',
            sql: "INSERT INTO `users` (`fname`, `lname`, `username`, `email`, `password`, `salt`, `timezone`, `language`, `date_created`, `status_id`)
                VALUES ('Filter', 'Test', '" . uniqid(prefix: 'filter') . "', 'user@example.com', '', '', 'UTC', 'en_us', NOW(), 1)"
        );
    }

    private function resource(): int
    {
        return $this->insert(
            table: 'resources',
            column: 'resource_id',
            sql: "INSERT INTO `resources` (`name`, `requires_approval`, `schedule_id`, `status_id`) VALUES ('Filter test', 0, " . self::SCHEDULE . ', ' . ResourceStatus::AVAILABLE . ')'
        );
    }

    private function series(int $resourceId): int
    {
        $seriesId = $this->insert(
            table: 'reservation_series',
            column: 'series_id',
            sql: 'INSERT INTO `reservation_series` (`date_created`, `title`, `allow_participation`, `allow_anon_participation`, `type_id`, `status_id`, `owner_id`)
                VALUES (NOW(), \'Filter test\', 0, 0, ' . ReservationTypes::Reservation . ', ' . ReservationStatus::Created . ', ' . self::EXISTING_USER . ')'
        );
        $this->database->Execute(new AdHocCommand(
            'INSERT INTO `reservation_resources` (`series_id`, `resource_id`, `resource_level_id`)
                VALUES (' . $seriesId . ', ' . $resourceId . ', ' . ResourceLevel::Primary . ')'
        ));
        $instanceId = (int) $this->database->ExecuteInsert(new AdHocCommand(
            'INSERT INTO `reservation_instances` (`start_date`, `end_date`, `reference_number`, `series_id`)
                VALUES (NOW(), NOW() + INTERVAL 1 HOUR, \'' . uniqid(prefix: 'filter') . '\', ' . $seriesId . ')'
        ));
        $this->database->Execute(new AdHocCommand(
            'INSERT INTO `reservation_users` (`reservation_instance_id`, `user_id`, `reservation_user_level`)
                VALUES (' . $instanceId . ', ' . self::EXISTING_USER . ', ' . ReservationUserLevel::OWNER . ')'
        ));

        return $seriesId;
    }

    private function insert(string $table, string $column, string $sql): int
    {
        $id = (int) $this->database->ExecuteInsert(new AdHocCommand($sql));
        $this->added[$table . '.' . $column][] = $id;

        return $id;
    }
}
