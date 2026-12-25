<?php

declare(strict_types=1);

require_once(__DIR__ . '/DatabaseTestCase.php');
require_once(ROOT_DIR . 'Domain/Access/AttributeRepository.php');

use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\ScopeCase;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeCategory;

/**
 * Stores and loads custom attributes with their scope and access in a real
 * database. Every attribute a test adds is deleted afterwards.
 */
class AttributeRepositoryDatabaseTest extends DatabaseTestCase
{
    private Database $database;
    private AttributeRepository $repository;
    /**
     * @var int[]
     */
    private array $addedIds = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->requireLoadedSchema();

        $this->database = $this->realDatabase();
        ServiceLocator::SetDatabase($this->database);
        $this->repository = new AttributeRepository();
    }

    public function tearDown(): void
    {
        if (isset($this->repository)) {
            foreach ($this->addedIds as $id) {
                $this->repository->DeleteById(attributeId: $id);
            }
        }
        ServiceLocator::SetDatabase(new FakeDatabase());
        parent::tearDown();
    }

    public function testStoresAndLoadsSeveralCases(): void
    {
        $resources = $this->rows(sql: 'SELECT `resource_id`, `name` FROM `resources` ORDER BY `resource_id` LIMIT 2');
        $this->assertCount(2, $resources, 'The sample data has two resources');
        $resourceIds = array_map(callback: static fn (array $row): int => (int)$row['resource_id'], array: $resources);
        $missingUser = (int)$this->rows(sql: 'SELECT COALESCE(MAX(`user_id`), 0) + 1000 AS `id` FROM `users`')[0]['id'];
        $scope = new AttributeScope(cases: [
            // Stored conditions load in dimension order.
            new ScopeCase(conditions: [
                new ScopeCondition(dimension: ScopeDimension::Resource, ids: [$resourceIds[0]]),
                new ScopeCondition(dimension: ScopeDimension::User, ids: [$missingUser]),
            ]),
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: $resourceIds)]),
        ]);
        $access = new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Admin);
        $attribute = $this->attribute(category: AttributeCategory::Reservation->value);
        $attribute->ChangeScope(scope: $scope);
        $attribute->ChangeAccess(access: $access);

        $loaded = $this->repository->LoadById(attributeId: $this->add(attribute: $attribute));

        $this->assertEquals($scope, $loaded->Scope());
        $this->assertEquals($access, $loaded->Access());
        $this->assertSame(
            [
                ['resource' => [$resources[0]['name']], 'user' => ['#' . $missingUser]],
                ['resource' => array_column(array: $resources, column_key: 'name')],
            ],
            $loaded->ScopeDescriptions()
        );
    }

    public function testUpdateReplacesTheScope(): void
    {
        $id = $this->add(attribute: $this->attribute(category: AttributeCategory::User->value, entityIds: [1, 2]));

        for ($i = 0; $i < 2; $i++) {
            $attribute = $this->repository->LoadById(attributeId: $id);
            $attribute->Update(
                label: $attribute->Label(),
                regex: null,
                required: false,
                possibleValues: null,
                sortOrder: 1
            );
            $attribute->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [2, 3])]));
            $this->repository->Update(attribute: $attribute);
        }

        $this->assertSame(['2', '3'], $this->scopeEntityIds(attributeId: $id));
    }

    public function testDeletingAnAttributeRemovesItsScope(): void
    {
        $id = $this->add(attribute: $this->attribute(category: AttributeCategory::User->value, entityIds: [1, 2]));
        $this->assertCount(2, $this->scopeEntityIds(attributeId: $id));

        $this->repository->DeleteById(attributeId: $id);

        $this->assertSame([], $this->scopeEntityIds(attributeId: $id));
    }

    /**
     * @param int[] $entityIds
     */
    private function attribute(int $category, array $entityIds = []): CustomAttribute
    {
        return CustomAttribute::Create(
            label: 'Scope test ' . uniqid(),
            type: AttributeType::SingleLineText->value,
            category: $category,
            regex: null,
            required: false,
            possibleValues: null,
            sortOrder: 1,
            entityIds: $entityIds
        );
    }

    private function add(CustomAttribute $attribute): int
    {
        $id = (int)$this->repository->Add(attribute: $attribute);
        $this->addedIds[] = $id;

        return $id;
    }

    /**
     * @return string[]
     */
    private function scopeEntityIds(int $attributeId): array
    {
        return array_column(
            array: $this->rows(
                sql: 'SELECT `entity_id` FROM `custom_attribute_scope` WHERE `custom_attribute_id` = ' . $attributeId . ' ORDER BY `entity_id`'
            ),
            column_key: 'entity_id'
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rows(string $sql): array
    {
        $reader = $this->database->Query(new AdHocCommand($sql));

        $rows = [];
        while ($row = $reader->GetRow()) {
            $rows[] = $row;
        }
        $reader->Free();

        return $rows;
    }
}
