<?php

declare(strict_types=1);

require_once(__DIR__ . '/DatabaseTestCase.php');
require_once(ROOT_DIR . 'Domain/Access/AttributeRepository.php');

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

    public function testStoresAndLoadsScopeAndLevels(): void
    {
        $resources = $this->rows(sql: 'SELECT `resource_id`, `name` FROM `resources` ORDER BY `resource_id` LIMIT 2');
        $this->assertCount(2, $resources, 'The sample data has two resources');
        $attribute = $this->attribute(category: CustomAttributeCategory::RESERVATION);
        $attribute->WithSecondaryEntities(
            category: CustomAttributeCategory::RESOURCE,
            entityIds: array_map(callback: static fn (array $row): int => (int)$row['resource_id'], array: $resources)
        );
        $attribute->WithIsPrivate(isPrivate: true);

        $loaded = $this->repository->LoadById(attributeId: $this->add(attribute: $attribute));

        $this->assertSame(CustomAttributeCategory::RESOURCE, $loaded->SecondaryCategory());
        $this->assertSame(array_map(callback: static fn (array $row): int => (int)$row['resource_id'], array: $resources), $loaded->SecondaryEntityIds());
        $this->assertTrue($loaded->IsPrivate());
        $this->assertSame(array_column(array: $resources, column_key: 'name'), $loaded->SecondaryEntityDescriptions());
    }

    public function testUpdateReplacesTheScope(): void
    {
        $id = $this->add(attribute: $this->attribute(category: CustomAttributeCategory::USER, entityIds: [1, 2]));

        for ($i = 0; $i < 2; $i++) {
            $attribute = $this->repository->LoadById(attributeId: $id);
            $attribute->Update(
                label: $attribute->Label(),
                regex: null,
                required: false,
                possibleValues: null,
                sortOrder: 1,
                entityIds: [2, 3],
                adminOnly: false
            );
            $this->repository->Update(attribute: $attribute);
        }

        $this->assertSame(['2', '3'], $this->scopeEntityIds(attributeId: $id));
    }

    public function testDeletingAnAttributeRemovesItsScope(): void
    {
        $id = $this->add(attribute: $this->attribute(category: CustomAttributeCategory::USER, entityIds: [1, 2]));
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
            type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX,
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
