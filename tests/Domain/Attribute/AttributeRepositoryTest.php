<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Domain/Access/AttributeRepository.php');

use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\ScopeCase;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;

class AttributeRepositoryTest extends TestBase
{
    /**
     * @var AttributeRepository
     */
    private $repository;

    public function setUp(): void
    {
        parent::setup();

        $this->repository = new AttributeRepository();
    }

    public function teardown(): void
    {
        parent::teardown();
    }

    public function testAddsAttribute()
    {
        $label = 'label';
        $type = CustomAttributeTypes::SINGLE_LINE_TEXTBOX;
        $category = CustomAttributeCategory::RESERVATION;
        $regex = '/regex/';
        $required = false;
        $possibleValues = '';
        $sortOrder = 4;
        $entityId = 12;
        $adminOnly = true;
        $secondaryCategory = CustomAttributeCategory::USER;
        $secondaryEntityId = '828';
        $isPrivate = true;

        $attribute = CustomAttribute::Create(
            $label,
            $type,
            $category,
            $regex,
            $required,
            $possibleValues,
            $sortOrder,
            [$entityId],
            $adminOnly
        );

        $attribute->WithSecondaryEntities($secondaryCategory, $secondaryEntityId);
        $attribute->WithIsPrivate($isPrivate);

        $this->db->_ExpectedInsertId = 31;
        $this->repository->Add($attribute);
        // Admin only wins over private; a reservation attribute ignores entity ids.
        $this->assertTrue($this->db->ContainsCommand(new AddAttributeCommand(
            label: $label,
            type: $type,
            category: $category,
            regex: $regex,
            required: $required,
            possibleValues: null,
            sortOrder: $sortOrder,
            viewLevel: 'admin',
            editLevel: 'admin'
        )));
        $this->assertTrue($this->db->ContainsCommand(new AddAttributeScopeCommand(attributeId: 31, caseNo: 0, dimension: 'user', entityId: 828)));
        $this->assertCount(2, $this->db->_Commands);
    }

    public function testLoadsAttributeById()
    {
        $id = 12098;
        $label = 'label';
        $type = CustomAttributeTypes::SINGLE_LINE_TEXTBOX;
        $category = CustomAttributeCategory::RESERVATION;
        $regex = '/regex/';
        $required = false;
        $possibleValues = 'val1,val2,val3';
        $sortOrder = '4';
        $entityId = '12';
        $adminOnly = true;

        $row1 = $this->GetAttributeRow(
            $id,
            $label,
            $type,
            $category,
            $regex,
            $required,
            $possibleValues,
            $sortOrder,
            '0:user:1!sep!0:user:2!sep!0:user:3',
            '1!sep!2!sep!3',
            'admin',
            'admin'
        );

        $this->db->SetRows([$row1]);

        $attribute = $this->repository->LoadById($id);

        $expectedFirstAttribute = new CustomAttribute($id, $label, $type, $category, $regex, $required, $possibleValues, 4, [12], $adminOnly);
        $expectedFirstAttribute->WithSecondaryEntities(CustomAttributeCategory::USER, [1, 2, 3], '1!sep!2!sep!3');

        $this->assertEquals($expectedFirstAttribute, $attribute);
        // assertEquals() compares loosely, so check the IDs are integers.
        $this->assertSame([1, 2, 3], $attribute->SecondaryEntityIds());
        $this->assertEquals(new GetAttributeByIdCommand($id), $this->db->_LastCommand);
    }

    public function testLoadsEntityIdsAsIntegers()
    {
        // Entity IDs are kept only for non-reservation categories.
        $id = 12099;
        $row = $this->GetAttributeRow(
            id: $id,
            category: CustomAttributeCategory::RESOURCE,
            scope: '0:resource:12!sep!0:resource:13'
        );

        $this->db->SetRows([$row]);

        $attribute = $this->repository->LoadById($id);

        $this->assertSame([12, 13], $attribute->EntityIds());
    }

    public function testUpdatesAttribute()
    {
        $id = 12098;
        $label = 'label';
        $type = CustomAttributeTypes::SINGLE_LINE_TEXTBOX;
        $category = CustomAttributeCategory::RESERVATION;
        $regex = '/regex/';
        $required = false;
        $possibleValues = 'val1,val2,val3';
        $sortOrder = 4;
        $entityId = 10;
        $adminOnly = true;
        $secondaryCategory = CustomAttributeCategory::USER;
        $secondaryEntityIds = '828,829';
        $isPrivate = true;

        $attribute = new CustomAttribute($id, $label, $type, $category, $regex, $required, $possibleValues, $sortOrder, [$entityId], $adminOnly);
        $attribute->WithSecondaryEntities($secondaryCategory, $secondaryEntityIds);
        $attribute->WithIsPrivate($isPrivate);

        $this->repository->Update($attribute);

        $this->assertEquals(
            [
                new UpdateAttributeCommand(
                    attributeId: $id,
                    label: $label,
                    type: $type,
                    category: $category,
                    regex: $regex,
                    required: $required,
                    possibleValues: $possibleValues,
                    sortOrder: $sortOrder,
                    viewLevel: 'admin',
                    editLevel: 'admin'
                ),
                new DeleteAttributeScopeCommand(attributeId: $id),
                new AddAttributeScopeCommand(attributeId: $id, caseNo: 0, dimension: 'user', entityId: 828),
                new AddAttributeScopeCommand(attributeId: $id, caseNo: 0, dimension: 'user', entityId: 829),
            ],
            $this->db->_Commands
        );
    }

    /**
     * An update without limits clears the stored ones (testUpdatesAttribute writes new ones).
     */
    public function testUpdateReplacesTheEntityIds(): void
    {
        $unlimited = new CustomAttribute(id: 5, label: 'Badge', type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX, category: CustomAttributeCategory::USER, regex: null, required: false, possibleValues: null, sortOrder: 1);
        $this->repository->Update(attribute: $unlimited);

        $this->assertEquals([new DeleteAttributeScopeCommand(attributeId: 5)], array_slice(array: $this->db->_Commands, offset: 1));
    }

    public function testTheRepositoryWritesCaseNumbers(): void
    {
        $attribute = new CustomAttribute(id: 5, label: 'Room setup', type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX, category: CustomAttributeCategory::RESERVATION, regex: null, required: false, possibleValues: null, sortOrder: 1);
        $attribute->ChangeScope(scope: new AttributeScope(cases: [
            new ScopeCase(conditions: [
                new ScopeCondition(dimension: ScopeDimension::User, ids: [3, 4]),
                new ScopeCondition(dimension: ScopeDimension::Schedule, ids: [2]),
            ]),
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [7])]),
        ]));

        $this->repository->Update(attribute: $attribute);

        $this->assertEquals(
            [
                new DeleteAttributeScopeCommand(attributeId: 5),
                new AddAttributeScopeCommand(attributeId: 5, caseNo: 0, dimension: 'user', entityId: 3),
                new AddAttributeScopeCommand(attributeId: 5, caseNo: 0, dimension: 'user', entityId: 4),
                new AddAttributeScopeCommand(attributeId: 5, caseNo: 0, dimension: 'schedule', entityId: 2),
                new AddAttributeScopeCommand(attributeId: 5, caseNo: 1, dimension: 'resource', entityId: 7),
            ],
            array_slice(array: $this->db->_Commands, offset: 1)
        );
    }

    public function testDeletesAttributeById()
    {
        $id = 12098;

        $this->repository->DeleteById($id);
        $this->assertEquals(new DeleteAttributeCommand($id), $this->db->_Commands[0]);
        $this->assertEquals(new DeleteAttributeValuesCommand($id), $this->db->_Commands[1]);
    }

    public function testLoadsAttributesByCategory()
    {
        $id = 12098;
        $label = 'label';
        $type = CustomAttributeTypes::SINGLE_LINE_TEXTBOX;
        $category = CustomAttributeCategory::USER;
        $regex = '/regex/';
        $required = false;
        $possibleValues = 'val1,val2,val3';
        $sortOrder = '4';
        $scope = '0:user:12';
        $entityDescriptions = 'entity desc';

        $row1 = $this->GetAttributeRow(
            $id,
            $label,
            $type,
            $category,
            $regex,
            $required,
            $possibleValues,
            $sortOrder,
            $scope,
            $entityDescriptions
        );
        $row2 = $this->GetAttributeRow(id: 2, category: $category);

        $this->db->SetRows([$row1, $row2]);

        $attributes = $this->repository->GetByCategory(CustomAttributeCategory::USER);

        $expectedFirstAttribute = new CustomAttribute($id, $label, $type, $category, $regex, $required, $possibleValues, 4, [12]);
        $expectedFirstAttribute->WithEntityDescriptions([$entityDescriptions]);

        $this->assertEquals(2, count($attributes));
        $this->assertEquals($expectedFirstAttribute, $attributes[0]);
        $this->assertEquals(new GetAttributesByCategoryCommand(CustomAttributeCategory::USER), $this->db->_LastCommand);
    }

    public function testGetsAttributeEntityValues()
    {
        $a1 = 1;
        $a2 = 2;
        $e1 = 10;
        $v1 = '13';
        $v2 = '222';

        $category = CustomAttributeCategory::USER;
        $entityIds = [1, 4, 6, $e1];

        $row1 = $this->GetAttributeValueRow($a1, $e1, $v1);
        $row2 = $this->GetAttributeValueRow($a2, $e1, $v2);

        $this->db->SetRows([$row1, $row2]);

        $values = $this->repository->GetEntityValues($category, $entityIds);

        $this->assertEquals(new GetAttributeMultipleValuesCommand($category, $entityIds), $this->db->_LastCommand);
        $this->assertEquals($a1, $values[0]->AttributeId);
        $this->assertEquals($e1, $values[0]->EntityId);
        $this->assertEquals($v1, $values[0]->Value);
        $this->assertEquals($a2, $values[1]->AttributeId);
        $this->assertEquals($e1, $values[1]->EntityId);
        $this->assertEquals($v2, $values[1]->Value);
    }

    private function GetAttributeRow(
        $id,
        $label = '',
        $type = CustomAttributeTypes::SINGLE_LINE_TEXTBOX,
        $category = CustomAttributeCategory::RESERVATION,
        $regex = null,
        $required = true,
        $possibleValues = null,
        $sortOrder = null,
        $scope = null,
        $scopeDescriptions = null,
        $viewLevel = 'everyone',
        $editLevel = 'owner'
    ) {
        return [
            ColumnNames::ATTRIBUTE_ID => $id,
            ColumnNames::ATTRIBUTE_LABEL => $label,
            ColumnNames::ATTRIBUTE_TYPE => $type,
            ColumnNames::ATTRIBUTE_CATEGORY => $category,
            ColumnNames::ATTRIBUTE_CONSTRAINT => $regex,
            ColumnNames::ATTRIBUTE_REQUIRED => $required,
            ColumnNames::ATTRIBUTE_POSSIBLE_VALUES => $possibleValues,
            ColumnNames::ATTRIBUTE_SORT_ORDER => $sortOrder,
            ColumnNames::ATTRIBUTE_SCOPE => $scope,
            ColumnNames::ATTRIBUTE_SCOPE_DESCRIPTIONS => $scopeDescriptions,
            ColumnNames::ATTRIBUTE_VIEW_LEVEL => $viewLevel,
            ColumnNames::ATTRIBUTE_EDIT_LEVEL => $editLevel,
        ];
    }

    private function GetAttributeValueRow($attributeid, $entityId, $value)
    {
        return [
            ColumnNames::ATTRIBUTE_ID => $attributeid,
            ColumnNames::ATTRIBUTE_ENTITY_ID => $entityId,
            ColumnNames::ATTRIBUTE_VALUE => $value];
    }
}
