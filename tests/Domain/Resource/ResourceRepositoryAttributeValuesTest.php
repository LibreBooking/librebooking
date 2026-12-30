<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Domain/namespace.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'tests/fakes/namespace.php');

use LibreBooking\Domain\Attribute\AttributeValues;
use LibreBooking\Domain\Attribute\AttributeCategory;

/**
 * The attribute value writes of ResourceRepository::Update() and UpdateResourceType(),
 * and the attribute deletes of Delete() and RemoveResourceType().
 * The other ResourceRepository tests are in ResourceRepositoryTest_BROKEN.php, which does not run.
 */
class ResourceRepositoryAttributeValuesTest extends TestBase
{
    private const int ID = 11;

    public function testChangedResourceValuesReplaceTheStoredOnes(): void
    {
        $resource = new FakeBookableResource(self::ID);
        $resource->WithAttributeValues(values: AttributeValues::fromArray(values: [1 => 'unchanged', 2 => 'old', 4 => 'gone']));
        $resource->ChangeAttributeValues(values: AttributeValues::fromArray(values: [1 => 'unchanged', 2 => 'new', 3 => 'added']));

        (new ResourceRepository())->Update($resource);

        $this->assertEquals($this->Replaced(category: AttributeCategory::Resource->value, values: [1 => 'unchanged', 2 => 'new', 3 => 'added']), $this->AttributeValueCommands());
    }

    public function testLoadedResourceValuesAreNotWrittenAgain(): void
    {
        $resource = new FakeBookableResource(self::ID);
        $resource->WithAttributeValues(values: AttributeValues::fromArray(values: [1 => 'kept']));

        (new ResourceRepository())->Update($resource);

        $this->assertSame([], $this->AttributeValueCommands());
    }

    public function testChangedResourceTypeValuesReplaceTheStoredOnes(): void
    {
        $type = new ResourceType(id: self::ID, name: 'Type', description: '');
        $type->WithAttributeValues(values: AttributeValues::fromArray(values: [1 => 'unchanged', 2 => 'old', 4 => 'gone']));
        $type->ChangeAttributeValues(values: AttributeValues::fromArray(values: [1 => 'unchanged', 2 => 'new', 3 => 'added']));

        (new ResourceRepository())->UpdateResourceType($type);

        $this->assertEquals($this->Replaced(category: AttributeCategory::ResourceType->value, values: [1 => 'unchanged', 2 => 'new', 3 => 'added']), $this->AttributeValueCommands());
    }

    public function testLoadedResourceTypeValuesAreNotWrittenAgain(): void
    {
        $type = new ResourceType(id: self::ID, name: 'Type', description: '');
        $type->WithAttributeValues(values: AttributeValues::fromArray(values: [1 => 'kept']));

        (new ResourceRepository())->UpdateResourceType($type);

        $this->assertSame([], $this->AttributeValueCommands());
    }

    /**
     * The commands that replace the stored values with the given ones.
     *
     * @param array<int, string> $values
     * @return list<ISqlCommand>
     */
    private function Replaced(int $category, array $values): array
    {
        $commands = [new DeleteEntityAttributeValuesCommand(entityId: self::ID, category: $category)];
        foreach ($values as $attributeId => $value) {
            $commands[] = new AddAttributeValueCommand(attributeId: $attributeId, value: $value, entityId: self::ID, attributeCategory: $category);
        }

        return $commands;
    }

    public function testDeletingAResourceDeletesItsValuesScopeEntriesAndReservationValues(): void
    {
        (new ResourceRepository())->Delete(new FakeBookableResource(self::ID));

        // the values of the series deleted with the resource, without a sweep over every value
        $this->assertEquals([
            new DeleteResourceReservationAttributeValuesCommand(resourceId: self::ID),
            new DeleteResourceReservationsCommand(self::ID),
            new DeleteResourceCommand(self::ID),
            new DeleteEntityAttributeValuesCommand(entityId: self::ID, category: AttributeCategory::Resource->value),
            new DeleteEntityScopeCommand(dimension: 'resource', entityId: self::ID),
        ], $this->db->_Commands);
    }

    public function testDeletingAResourceTypeDeletesItsValuesAndScopeEntries(): void
    {
        (new ResourceRepository())->RemoveResourceType(self::ID);

        $this->assertEquals([
            new DeleteResourceTypeCommand(self::ID),
            new DeleteEntityAttributeValuesCommand(entityId: self::ID, category: AttributeCategory::ResourceType->value),
            new DeleteEntityScopeCommand(dimension: 'resource_type', entityId: self::ID),
        ], $this->db->_Commands);
    }

    /**
     * @return list<ISqlCommand>
     */
    private function AttributeValueCommands(): array
    {
        return array_values(array_filter(
            array: $this->db->_Commands,
            callback: static fn ($command): bool => $command instanceof DeleteEntityAttributeValuesCommand
                || $command instanceof RemoveAttributeValueCommand
                || $command instanceof AddAttributeValueCommand,
        ));
    }
}
