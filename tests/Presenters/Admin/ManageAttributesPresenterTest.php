<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'Pages/Admin/ManageAttributesPage.php');

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\ScopeCase;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use PHPUnit\Framework\Attributes\DataProvider;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeCategory;

class ManageAttributesPresenterTest extends TestBase
{
    /**
     * @var FakeAttributePage
     */
    private $page;

    /**
     * @var IAttributeRepository|PHPUnit\Framework\MockObject\MockObject
     */
    private $attributeRepository;

    /**
     * @var ManageAttributesPresenter
     */
    private $presenter;

    public function setUp(): void
    {
        parent::setup();

        $this->page = new FakeAttributePage();
        $this->attributeRepository = $this->createMock('IAttributeRepository');

        $this->presenter = new ManageAttributesPresenter($this->page, $this->attributeRepository);
    }

    public function testAnUnknownRequestedCategoryListsTheReservationAttributes(): void
    {
        $this->page->_requestedCategoryId = '99';

        $this->attributeRepository->expects($this->once())
                ->method('GetByCategory')
                ->with($this->equalTo(AttributeCategory::Reservation))
                ->willReturn([]);

        $this->presenter->HandleDataRequest('');

        $this->assertSame(AttributeCategory::Reservation->value, $this->page->_boundCategory);
    }

    public function testBindsAttributesForRequestedCategory()
    {
        $categoryId = AttributeCategory::Reservation->value;
        $this->page->_requestedCategoryId = $categoryId;

        $attributes = [CustomAttribute::Create('abc', AttributeType::SingleLineText->value, AttributeCategory::Reservation->value, null, false, null, 0, [])];

        $this->attributeRepository->expects($this->once())
                ->method('GetByCategory')
                ->with($this->equalTo(AttributeCategory::Reservation))
                ->willReturn($attributes);

        $this->presenter->HandleDataRequest('');

        $this->assertSame($attributes, $this->page->_boundAttributes);
    }

    public function testAddsNewAttribute()
    {
        $this->page->_label = 'new label';
        $this->page->_type = AttributeType::SingleLineText->value;
        $this->page->_category = AttributeCategory::Reservation->value;
        $this->page->_required = true;
        $this->page->_regex = '/$\d^/';
        $this->page->_possibleValues = '1,2,3';
        $this->page->_sortOrder = 5;
        $this->page->_description = 'Help';

        $expected = CustomAttribute::Create(
            label: 'new label',
            type: AttributeType::SingleLineText->value,
            category: AttributeCategory::Reservation->value,
            regex: '/$\d^/',
            required: true,
            possibleValues: '1,2,3',
            sortOrder: 5
        );
        $expected->WithDescription('Help');

        $this->attributeRepository->expects($this->once())
                ->method('Add')
                ->with($this->equalTo($expected))
                ->willReturn(1);

        $this->presenter->AddAttribute();
    }

    public function testAddStoresCasesAndLevels(): void
    {
        $this->page->_label = 'Badge';
        $this->page->_type = AttributeType::SingleLineText->value;
        $this->page->_category = AttributeCategory::Reservation->value;
        $this->page->_sortOrder = 1;
        $this->page->_ask = 'when';
        $this->page->_scopeCases = [[['dimension' => 'resource', 'ids' => [1, 2]], ['dimension' => 'schedule', 'ids' => [3]]], [['dimension' => 'group', 'ids' => [4]]]];
        $this->page->_viewLevel = 'owner';
        $this->page->_editLevel = 'admin';
        $added = null;
        $this->attributeRepository->expects($this->once())->method('Add')->willReturnCallback(function (CustomAttribute $attribute) use (&$added) {
            $added = $attribute;
            return 1;
        });

        $this->presenter->AddAttribute();

        $this->assertEquals(self::TwoCases(), $added->Scope());
        $this->assertEquals(new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Admin), $added->Access());
    }

    public function testAlwaysClearsTheScope(): void
    {
        $attribute = $this->StoredAttribute();
        $this->PostUnchanged();
        $this->page->_ask = 'always';

        $this->presenter->UpdateAttribute();

        $this->assertTrue($attribute->Scope()->isEmpty());
    }

    public function testUpdateReplacesScopeAndLevels(): void
    {
        $attribute = $this->StoredAttribute();
        $this->PostUnchanged();
        $this->page->_scopeCases = [[['dimension' => 'user', 'ids' => [9]]]];
        $this->page->_viewLevel = 'admin';
        $this->page->_editLevel = 'admin';
        $this->page->_label = 'Colour';
        $this->page->_required = true;
        $this->page->_description = '  Shown as help next to the field  ';

        $this->presenter->UpdateAttribute();

        $this->assertSame('Colour', $attribute->Label());
        $this->assertTrue($attribute->Required());
        $this->assertSame('Shown as help next to the field', $attribute->Description());
        $this->assertEquals(AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [9])]), $attribute->Scope());
        $this->assertEquals(new AttributeAccess(viewLevel: AttributeAccessLevel::Admin, editLevel: AttributeAccessLevel::Admin), $attribute->Access());
    }

    public function testUpdateKeepsScopeAndLevelsWhenNotChanged(): void
    {
        $attribute = $this->StoredAttribute();
        $this->PostUnchanged();
        $this->attributeRepository->expects($this->once())->method('Update')->with($this->identicalTo($attribute));

        $this->presenter->UpdateAttribute();

        $this->assertEquals(self::TwoCases(), $attribute->Scope());
        $this->assertEquals(new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Admin), $attribute->Access());
        $this->assertSame('Badge', $attribute->Label());
    }

    public function testRejectsAnInvalidLevelPair(): void
    {
        $this->StoredAttribute();
        $this->PostUnchanged();
        $this->page->_action = ManageAttributesActions::UpdateAttribute;
        $this->page->_viewLevel = 'admin';
        $this->page->_editLevel = 'owner';
        $this->attributeRepository->expects($this->never())->method('Update');

        $this->presenter->ProcessAction();

        $validator = $this->page->_Validators['attributeLevelsValidator'];
        $validator->Validate();
        $this->assertFalse($validator->IsValid());
        $this->assertSame(['AttributeLevelsInvalid'], $validator->Messages());
        $this->assertTrue($this->Validated('attributeScopeValidator')->IsValid());
    }

    /**
     * @return array<string, array{int, string, list<list<array{dimension: string, ids: list<int>}>>, bool}>
     */
    public static function invalidScopes(): array
    {
        // the presenter refuses the first two itself; for the third, the
        // real page reports the failed validator
        return [
            'a dimension the category does not have' => [AttributeCategory::ResourceType->value, 'when', [[['dimension' => 'schedule', 'ids' => [3]]]], true],
            'when without a chosen entity' => [AttributeCategory::Reservation->value, 'when', [], true],
            'an unknown category' => [3, 'always', [], false],
        ];
    }

    /**
     * @param list<list<array{dimension: string, ids: list<int>}>> $cases
     */
    #[DataProvider('invalidScopes')]
    public function testRejectsAnInvalidScope(int $category, string $ask, array $cases, bool $pageIsValid): void
    {
        $this->page->_action = ManageAttributesActions::AddAttribute;
        $this->page->_label = 'Badge';
        $this->page->_type = AttributeType::SingleLineText->value;
        $this->page->_category = $category;
        $this->page->_sortOrder = 1;
        $this->page->_ask = $ask;
        $this->page->_scopeCases = $cases;
        $this->page->_IsValid = $pageIsValid;
        $this->attributeRepository->expects($this->never())->method('Add');

        $this->presenter->ProcessAction();

        $validator = $this->Validated('attributeScopeValidator');
        $this->assertFalse($validator->IsValid());
        $this->assertSame(['AttributeScopeInvalid'], $validator->Messages());
        $this->assertTrue($this->Validated('attributeLevelsValidator')->IsValid());
    }

    public function testDeletesAttributeById()
    {
        $attributeId = 1091;
        $this->page->_attributeId = $attributeId;

        $this->attributeRepository->expects($this->once())
                        ->method('DeleteById')
                        ->with($this->equalTo($attributeId));

        $this->presenter->DeleteAttribute();
    }

    public function testUpdateKeepsTypeAndCategory(): void
    {
        $this->page->_attributeId = 12;
        $this->page->_label = 'Colour';
        $this->page->_type = AttributeType::Checkbox->value;
        $this->page->_category = AttributeCategory::User->value;
        $this->page->_sortOrder = 1;
        $attribute = CustomAttribute::Create(
            label: 'Colour',
            type: AttributeType::Select->value,
            category: AttributeCategory::Resource->value,
            regex: null,
            required: false,
            possibleValues: 'red,green',
            sortOrder: 1
        );
        $this->attributeRepository->method('LoadById')->willReturn($attribute);

        $this->presenter->UpdateAttribute();

        $this->assertSame(AttributeType::Select->value, $attribute->Type());
        $this->assertSame(AttributeCategory::Resource->value, $attribute->Category());
    }

    private function Validated(string $id): IValidator
    {
        $validator = $this->page->_Validators[$id];
        $validator->Validate();

        return $validator;
    }

    private static function TwoCases(): AttributeScope
    {
        return new AttributeScope(cases: [
            new ScopeCase(conditions: [
                new ScopeCondition(dimension: ScopeDimension::Resource, ids: [1, 2]),
                new ScopeCondition(dimension: ScopeDimension::Schedule, ids: [3]),
            ]),
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [4])]),
        ]);
    }

    /**
     * A reservation attribute with two cases, seen by the person booking and changed by admins.
     */
    private function StoredAttribute(): CustomAttribute
    {
        $attribute = new CustomAttribute(
            id: 12,
            label: 'Badge',
            type: AttributeType::SingleLineText->value,
            category: AttributeCategory::Reservation->value,
            regex: null,
            required: false,
            possibleValues: null,
            sortOrder: 1
        );
        $attribute->ChangeScope(scope: self::TwoCases());
        $attribute->ChangeAccess(access: new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Admin));
        $this->attributeRepository->method('LoadById')->with($this->equalTo(12))->willReturn($attribute);

        return $attribute;
    }

    /**
     * What the edit dialog posts for StoredAttribute() when nothing is changed.
     */
    private function PostUnchanged(): void
    {
        $this->page->_attributeId = 12;
        $this->page->_label = 'Badge';
        $this->page->_sortOrder = 1;
        $this->page->_ask = 'when';
        $this->page->_scopeCases = [[['dimension' => 'resource', 'ids' => [1, 2]], ['dimension' => 'schedule', 'ids' => [3]]], [['dimension' => 'group', 'ids' => [4]]]];
        $this->page->_viewLevel = 'owner';
        $this->page->_editLevel = 'admin';
    }
}

class FakeAttributePage extends FakeActionPageBase implements IManageAttributesPage
{
    public $_label;
    public $_type;
    public $_category;
    public $_required;
    public $_regex;
    public $_possibleValues;
    public $_requestedCategoryId;
    public $_boundAttributes;
    public $_attributeId;
    public $_sortOrder;
    public $_description;
    public $_action;
    /** @var list<list<array{dimension: string, ids: int[]}>> */
    public array $_scopeCases = [];
    public ?int $_boundCategory = null;
    public string $_ask = 'always';
    public ?string $_viewLevel = null;
    public ?string $_editLevel = null;


    public function GetLabel()
    {
        return $this->_label;
    }

    public function GetType()
    {
        return $this->_type;
    }

    public function GetCategory()
    {
        return $this->_category;
    }

    public function GetValidationExpression()
    {
        return $this->_regex;
    }

    public function GetIsRequired()
    {
        return $this->_required;
    }

    public function GetPossibleValues()
    {
        return $this->_possibleValues;
    }

    public function GetRequestedCategory()
    {
        return $this->_requestedCategoryId;
    }

    public function GetSortOrder(): ?int
    {
        return $this->_sortOrder;
    }

    public function BindAttributes($attributes)
    {
        $this->_boundAttributes = $attributes;
    }

    public function SetCategory($categoryId)
    {
        $this->_boundCategory = $categoryId;
    }

    public function GetAttributeId(): ?int
    {
        return $this->_attributeId;
    }

    public function GetDescription()
    {
        return $this->_description;
    }

    public function GetAction()
    {
        return $this->_action;
    }

    public function GetScopeCases(): array
    {
        return $this->_scopeCases;
    }

    public function GetAsk(): string
    {
        return $this->_ask;
    }

    public function GetViewLevel(): ?string
    {
        return $this->_viewLevel;
    }

    public function GetEditLevel(): ?string
    {
        return $this->_editLevel;
    }
}
