<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Domain/namespace.php');

class CustomAttributeTest extends TestBase
{
    public function testChecksForRequiredValues()
    {
        $customAttributeRequired = CustomAttribute::Create('', 1, 1, null, true, null, 0);
        $customAttributeNotRequired = CustomAttribute::Create('', 1, 1, null, false, null, 0);

        $this->assertFalse($customAttributeRequired->SatisfiesRequired(''));
        $this->assertFalse($customAttributeRequired->SatisfiesRequired(' '));
        $this->assertFalse($customAttributeRequired->SatisfiesRequired("\t"));
        $this->assertFalse($customAttributeRequired->SatisfiesRequired(null));

        // "0" should satisfy required: empty('0') is true, but it is numeric.
        $this->assertTrue($customAttributeRequired->SatisfiesRequired('0'));
        $this->assertTrue($customAttributeRequired->SatisfiesRequired(0));

        $this->assertTrue($customAttributeRequired->SatisfiesRequired('  something  '));
        $this->assertTrue($customAttributeNotRequired->SatisfiesRequired(''));
        $this->assertTrue($customAttributeNotRequired->SatisfiesRequired('something'));
    }

    public function testChecksForRegexValues()
    {
        $regex = '/^\d+$/';

        $customAttributeRequired = CustomAttribute::Create('', 1, 1, $regex, false, null, 0);
        $customAttributeNotRequired = CustomAttribute::Create('', 1, 1, null, false, null, 0);

        $this->assertFalse($customAttributeRequired->SatisfiesConstraint(''));
        $this->assertFalse($customAttributeRequired->SatisfiesConstraint(' '));
        $this->assertFalse($customAttributeRequired->SatisfiesConstraint(null));
        $this->assertFalse($customAttributeRequired->SatisfiesConstraint('a1'));
        $this->assertFalse($customAttributeRequired->SatisfiesConstraint('1a'));

        $this->assertTrue($customAttributeRequired->SatisfiesConstraint('1'));
        $this->assertTrue($customAttributeRequired->SatisfiesConstraint('11'));

        $this->assertTrue($customAttributeNotRequired->SatisfiesConstraint('abc'));
        $this->assertTrue($customAttributeNotRequired->SatisfiesConstraint(''));
    }

    public function testChecksForPossibleValues()
    {
        $customAttributeRequired = CustomAttribute::Create('', 1, 1, null, true, '1,abc,1abc3', 0);
        $customAttributeNotRequired = CustomAttribute::Create('', 1, 1, null, false, 'something', 0);

        $this->assertFalse($customAttributeRequired->SatisfiesConstraint(''));
        $this->assertFalse($customAttributeRequired->SatisfiesConstraint(' '));
        $this->assertFalse($customAttributeRequired->SatisfiesConstraint(null));
        $this->assertFalse($customAttributeRequired->SatisfiesConstraint('2'));
        $this->assertFalse($customAttributeRequired->SatisfiesConstraint('abcd'));
        $this->assertFalse($customAttributeRequired->SatisfiesConstraint('ab'));

        $this->assertTrue($customAttributeRequired->SatisfiesConstraint('1'));
        $this->assertTrue($customAttributeRequired->SatisfiesConstraint('abc'));
        $this->assertTrue($customAttributeRequired->SatisfiesConstraint('1abc3'));

        $this->assertTrue($customAttributeNotRequired->SatisfiesConstraint(''));
        $this->assertTrue($customAttributeNotRequired->SatisfiesConstraint('something'));
    }

    public function testReturnsTypedValuesFromADatabaseRow(): void
    {
        $attribute = new CustomAttribute(
            id: '7',
            label: 'Colour',
            type: '3',
            category: '4',
            regex: null,
            required: '1',
            possibleValues: 'red, green',
            sortOrder: '2',
            entityIds: [],
            adminOnly: '0'
        );

        $this->assertSame(7, $attribute->Id());
        $this->assertSame(CustomAttributeTypes::SELECT_LIST, $attribute->Type());
        $this->assertSame(CustomAttributeCategory::RESOURCE, $attribute->Category());
        $this->assertTrue($attribute->Required());
        $this->assertSame('red,green', $attribute->PossibleValues());
        $this->assertSame(['red', 'green'], $attribute->PossibleValueList());
        $this->assertSame(2, $attribute->SortOrder());
    }

    public function testBuildsFromADefinition(): void
    {
        $definition = new \LibreBooking\Domain\Attribute\AttributeDefinition(
            id: 3,
            label: 'Badge',
            type: \LibreBooking\Domain\Attribute\AttributeType::SingleLineText,
            category: \LibreBooking\Domain\Attribute\AttributeCategory::User,
            description: 'Shown on the badge',
            scope: new \LibreBooking\Domain\Attribute\AttributeScope(conditions: [
                new \LibreBooking\Domain\Attribute\ScopeCondition(dimension: \LibreBooking\Domain\Attribute\ScopeDimension::User, ids: [5]),
            ]),
            access: new \LibreBooking\Domain\Attribute\AttributeAccess(
                viewLevel: \LibreBooking\Domain\Attribute\AttributeAccessLevel::Admin,
                editLevel: \LibreBooking\Domain\Attribute\AttributeAccessLevel::Admin,
            ),
        );

        $attribute = CustomAttribute::FromDefinition(definition: $definition);

        $this->assertSame(3, $attribute->Id());
        $this->assertSame('Badge', $attribute->Label());
        $this->assertSame('Shown on the badge', $attribute->Description());
        $this->assertSame([5], $attribute->EntityIds());
        $this->assertSame(1, $attribute->AdminOnly());
    }

    public function testUpdateCanRemoveAllOptions(): void
    {
        $attribute = CustomAttribute::Create(
            label: 'Colour',
            type: CustomAttributeTypes::SELECT_LIST,
            category: CustomAttributeCategory::USER,
            regex: null,
            required: false,
            possibleValues: 'red,green',
            sortOrder: 1
        );

        $attribute->Update(
            label: 'Colour',
            regex: null,
            required: false,
            possibleValues: '',
            sortOrder: 1,
            entityIds: [],
            adminOnly: false
        );

        $this->assertSame([], $attribute->PossibleValueList());
        $this->assertNull($attribute->PossibleValues());
    }

    public function testMapsEntityIdsAndAdminOnlyOntoScopeAndLevels(): void
    {
        $attribute = CustomAttribute::Create(label: 'Badge', type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX, category: CustomAttributeCategory::USER, regex: null, required: false, possibleValues: null, sortOrder: 1, entityIds: [4, 2], adminOnly: true);

        $definition = $attribute->Definition();
        $this->assertSame([2, 4], $definition->scope->condition(dimension: \LibreBooking\Domain\Attribute\ScopeDimension::User)?->ids);
        $this->assertSame(\LibreBooking\Domain\Attribute\AttributeAccessLevel::Admin, $definition->access->viewLevel);
        $this->assertSame(\LibreBooking\Domain\Attribute\AttributeAccessLevel::Admin, $definition->access->editLevel);
        $this->assertSame([2, 4], $attribute->EntityIds());
        $this->assertSame(1, $attribute->AdminOnly());
    }

    public function testMapsTheSecondaryScopeAndPrivateOntoScopeAndLevels(): void
    {
        $attribute = CustomAttribute::Create(label: 'Room setup', type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX, category: CustomAttributeCategory::RESERVATION, regex: null, required: false, possibleValues: null, sortOrder: 1);
        $attribute->WithSecondaryEntities(category: CustomAttributeCategory::RESOURCE_TYPE, entityIds: [3]);
        $attribute->WithIsPrivate(isPrivate: true);

        $this->assertSame(CustomAttributeCategory::RESOURCE_TYPE, $attribute->SecondaryCategory());
        $this->assertSame([3], $attribute->SecondaryEntityIds());
        $this->assertTrue($attribute->IsPrivate());
        $this->assertSame(\LibreBooking\Domain\Attribute\AttributeAccessLevel::Owner, $attribute->Definition()->access->viewLevel);

        $attribute->WithSecondaryEntities(category: null, entityIds: null);
        $attribute->WithIsPrivate(isPrivate: false);

        $this->assertFalse($attribute->HasSecondaryEntities());
        $this->assertTrue($attribute->Definition()->scope->isEmpty());
        $this->assertFalse($attribute->IsPrivate());
    }

    public function testAdminOnlyWinsOverPrivate(): void
    {
        $attribute = CustomAttribute::Create(label: 'Cost centre', type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX, category: CustomAttributeCategory::RESERVATION, regex: null, required: false, possibleValues: null, sortOrder: 1, entityIds: [], adminOnly: true);
        $attribute->WithIsPrivate(isPrivate: true);

        $this->assertSame(1, $attribute->AdminOnly());
        $this->assertFalse($attribute->IsPrivate());
    }

    public function testIgnoresAnUnknownSecondaryCategory(): void
    {
        $attribute = CustomAttribute::Create(label: 'Room setup', type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX, category: CustomAttributeCategory::RESERVATION, regex: null, required: false, possibleValues: null, sortOrder: 1);

        $attribute->WithSecondaryEntities(category: 3, entityIds: [1]);

        $this->assertFalse($attribute->HasSecondaryEntities());
        $this->assertTrue($attribute->Definition()->scope->isEmpty());
    }

    public function testIgnoresTheEmptyEntryOfATrailingCommaInASecondaryEntityList(): void
    {
        $attribute = CustomAttribute::Create(label: 'Room setup', type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX, category: CustomAttributeCategory::RESERVATION, regex: null, required: false, possibleValues: null, sortOrder: 1);

        $attribute->WithSecondaryEntities(category: CustomAttributeCategory::RESOURCE, entityIds: '3,4,');
        $this->assertSame([3, 4], $attribute->SecondaryEntityIds());

        $attribute->WithSecondaryEntities(category: CustomAttributeCategory::RESOURCE, entityIds: ',');
        $this->assertTrue($attribute->Definition()->scope->isEmpty());
    }

    public function testOnlyReservationAttributesCanBePrivate(): void
    {
        $attribute = CustomAttribute::Create(label: 'Badge', type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX, category: CustomAttributeCategory::USER, regex: null, required: false, possibleValues: null, sortOrder: 1);

        $attribute->WithIsPrivate(isPrivate: true);

        $this->assertFalse($attribute->IsPrivate());
        $this->assertSame(\LibreBooking\Domain\Attribute\AttributeAccessLevel::Everyone, $attribute->Definition()->access->viewLevel);
    }

    public function testLoadsAScopeWhoseEntityIsGone(): void
    {
        $row = [
            ColumnNames::ATTRIBUTE_ID => '5', ColumnNames::ATTRIBUTE_LABEL => 'Badge', ColumnNames::ATTRIBUTE_TYPE => '1',
            ColumnNames::ATTRIBUTE_CATEGORY => '2', ColumnNames::ATTRIBUTE_CONSTRAINT => null, ColumnNames::ATTRIBUTE_REQUIRED => '0',
            ColumnNames::ATTRIBUTE_POSSIBLE_VALUES => null, ColumnNames::ATTRIBUTE_SORT_ORDER => '1',
            ColumnNames::ATTRIBUTE_SCOPE => 'user:3!sep!user:8', ColumnNames::ATTRIBUTE_SCOPE_DESCRIPTIONS => '!sep!Ada Lovelace',
            ColumnNames::ATTRIBUTE_VIEW_LEVEL => 'everyone', ColumnNames::ATTRIBUTE_EDIT_LEVEL => 'owner',
        ];

        $attribute = CustomAttribute::FromRow($row);

        $this->assertSame([3, 8], $attribute->EntityIds());
        $this->assertSame(['', 'Ada Lovelace'], $attribute->EntityDescriptions());
    }

    public function testLoadsNoDescriptionForAnEntityIdOfZero(): void
    {
        $row = [
            ColumnNames::ATTRIBUTE_ID => '5', ColumnNames::ATTRIBUTE_LABEL => 'Badge', ColumnNames::ATTRIBUTE_TYPE => '1',
            ColumnNames::ATTRIBUTE_CATEGORY => '2', ColumnNames::ATTRIBUTE_CONSTRAINT => null, ColumnNames::ATTRIBUTE_REQUIRED => '0',
            ColumnNames::ATTRIBUTE_POSSIBLE_VALUES => null, ColumnNames::ATTRIBUTE_SORT_ORDER => '1',
            ColumnNames::ATTRIBUTE_SCOPE => 'user:0!sep!user:5!sep!user:7', ColumnNames::ATTRIBUTE_SCOPE_DESCRIPTIONS => '!sep!Ann!sep!Bob',
            ColumnNames::ATTRIBUTE_VIEW_LEVEL => 'everyone', ColumnNames::ATTRIBUTE_EDIT_LEVEL => 'owner',
        ];

        $attribute = CustomAttribute::FromRow($row);

        $this->assertSame([5, 7], $attribute->EntityIds());
        $this->assertSame(['Ann', 'Bob'], $attribute->EntityDescriptions());
    }

    public function testLoadsNoDescriptionForASecondaryEntityIdOfZero(): void
    {
        $row = [
            ColumnNames::ATTRIBUTE_ID => '5', ColumnNames::ATTRIBUTE_LABEL => 'Badge', ColumnNames::ATTRIBUTE_TYPE => '1',
            ColumnNames::ATTRIBUTE_CATEGORY => '1', ColumnNames::ATTRIBUTE_CONSTRAINT => null, ColumnNames::ATTRIBUTE_REQUIRED => '0',
            ColumnNames::ATTRIBUTE_POSSIBLE_VALUES => null, ColumnNames::ATTRIBUTE_SORT_ORDER => '1',
            ColumnNames::ATTRIBUTE_SCOPE => 'resource:0!sep!resource:4', ColumnNames::ATTRIBUTE_SCOPE_DESCRIPTIONS => '!sep!Room',
            ColumnNames::ATTRIBUTE_VIEW_LEVEL => 'everyone', ColumnNames::ATTRIBUTE_EDIT_LEVEL => 'owner',
        ];

        $attribute = CustomAttribute::FromRow($row);

        $this->assertSame([4], $attribute->SecondaryEntityIds());
        $this->assertSame(['Room'], $attribute->SecondaryEntityDescriptions());
    }
}
