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
        );

        $attribute = CustomAttribute::FromDefinition(definition: $definition, entityIds: [5], adminOnly: true);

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
}
