<?php

declare(strict_types=1);

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\ScopeCase;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use PHPUnit\Framework\Attributes\DataProvider;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeCategory;

require_once(ROOT_DIR . 'WebServices/Requests/CustomAttributes/CustomAttributeRequest.php');
require_once(ROOT_DIR . 'WebServices/Controllers/AttributeSaveController.php');

class AttributeSaveControllerTest extends TestBase
{
    /**
     * @var AttributeSaveController
     */
    private $controller;

    /**
     * @var FakeAttributeRepository
     */
    private $attributeRepository;
    private $session;

    public function setUp(): void
    {
        parent::setup();

        $this->attributeRepository = new FakeAttributeRepository();
        $this->controller = new AttributeSaveController($this->attributeRepository);
        $this->session = new FakeWebServiceUserSession(1);
    }

    public function testAddsAttribute()
    {
        $request = new CustomAttributeRequest();
        $request->label = 'attributename';
        $request->type = AttributeType::Select->value;
        $request->categoryId = AttributeCategory::User->value;
        $request->regex = 'regex';
        $request->required = true;
        $request->possibleValues = '1,2,3';
        $request->sortOrder = 9;
        $request->appliesToIds = [100];

        $result = $this->controller->Create($request, $this->session);

        $this->assertEquals(true, $result->WasSuccessful());
        $this->assertEquals($this->attributeRepository->_LastCreateId, $result->AttributeId());

        $expected = CustomAttribute::Create(
            $request->label,
            $request->type,
            $request->categoryId,
            $request->regex,
            $request->required,
            $request->possibleValues,
            $request->sortOrder,
            $request->appliesToIds,
            $request->adminOnly
        );
        LegacyAttributeFields::SetPrivate(attribute: $expected, isPrivate: $request->isPrivate);
        $this->assertEquals($expected, $this->attributeRepository->_Added);
    }

    public function testAddsDateAttribute()
    {
        $request = new CustomAttributeRequest();
        $request->label = 'attributename';
        $request->type = AttributeType::DateTime->value;
        $request->categoryId = AttributeCategory::User->value;

        $result = $this->controller->Create(request: $request, session: $this->session);

        $this->assertEquals(true, $result->WasSuccessful());
        $this->assertEquals(AttributeType::DateTime->value, $this->attributeRepository->_Added->Type());
    }

    public function testWhenAddRequestIsInvalid()
    {
        $request = new CustomAttributeRequest();

        $result = $this->controller->Create($request, $this->session);

        $this->assertEquals(false, $result->WasSuccessful());
    }

    public function testUpdatesAttribute()
    {
        $attributeId = 123;
        $this->Stored(type: AttributeType::Select->value, category: AttributeCategory::User->value, id: $attributeId, possibleValues: '1,2');
        $request = new CustomAttributeRequest();
        $request->label = 'attributename';
        $request->type = AttributeType::Select->value;
        $request->categoryId = AttributeCategory::User->value;
        $request->regex = 'regex';
        $request->required = true;
        $request->possibleValues = '1,2,3';
        $request->sortOrder = 9;
        $request->appliesToIds = [100];

        $result = $this->controller->Update($attributeId, $request, $this->session);

        $this->assertEquals(true, $result->WasSuccessful());
        $this->assertEquals($attributeId, $result->AttributeId());

        $expected = new CustomAttribute(
            $attributeId,
            $request->label,
            $request->type,
            $request->categoryId,
            $request->regex,
            $request->required,
            $request->possibleValues,
            $request->sortOrder,
            $request->appliesToIds
        );

        $this->assertEquals($expected, $this->attributeRepository->_Updated);
    }

    public function testUpdateAcceptsOptionsAsAnArray(): void
    {
        $this->Stored(type: AttributeType::Select->value, category: AttributeCategory::User->value, possibleValues: '1,2');
        $request = new CustomAttributeRequest();
        $request->label = 'attributename';
        $request->type = AttributeType::Select->value;
        $request->categoryId = AttributeCategory::User->value;
        $request->possibleValues = ['a', 'b'];

        $result = $this->controller->Update(1, $request, $this->session);

        $this->assertTrue($result->WasSuccessful());
        $this->assertSame('a,b', $this->attributeRepository->_Updated->PossibleValues());
    }

    /**
     * Create and update read "required" the same way, also when it comes as a string.
     */
    public function testCreateAndUpdateReadRequiredFalseAsAStringTheSameWay(): void
    {
        $request = new CustomAttributeRequest();
        $request->label = 'attributename';
        $request->type = AttributeType::SingleLineText->value;
        $request->categoryId = AttributeCategory::User->value;
        // The API copies the JSON without checking types, so a client can send a string
        $request->required = 'false'; // @phpstan-ignore assign.propertyType

        $this->assertSame([], $this->controller->Create(request: $request, session: $this->session)->Errors());
        // An update changes only the fields it sends
        $update = new CustomAttributeRequest();
        $update->required = 'false'; // @phpstan-ignore assign.propertyType
        $this->assertSame([], $this->controller->Update(attributeId: 1, request: $update, session: $this->session)->Errors());

        $this->assertFalse($this->attributeRepository->_Added->Required());
        $this->assertFalse($this->attributeRepository->_Updated->Required());
    }

    public function testWhenUpdateRequestIsInvalid()
    {
        $request = new CustomAttributeRequest();
        $request->label = '';

        $result = $this->controller->Update(1, $request, $this->session);

        $this->assertEquals(false, $result->WasSuccessful());
    }

    public function testUpdateNeedsAnAttributeId(): void
    {
        $result = $this->controller->Update(0, new CustomAttributeRequest(), $this->session);

        $this->assertFalse($result->WasSuccessful());
        $this->assertSame(['attributeId is required'], $result->Errors());
    }

    public function testRejectsAnUnknownSecondaryCategory(): void
    {
        $this->Stored(type: AttributeType::SingleLineText->value, category: AttributeCategory::Reservation->value);
        $request = new CustomAttributeRequest();
        $request->label = 'attributename';
        $request->type = AttributeType::SingleLineText->value;
        $request->categoryId = AttributeCategory::Reservation->value;
        $request->secondaryCategoryId = 3;
        $request->secondaryEntityIds = [1];

        $result = $this->controller->Update(1, $request, $this->session);

        $this->assertFalse($result->WasSuccessful());
        $this->assertStringStartsWith('secondaryCategoryId is invalid', implode(separator: "\n", array: $result->Errors()));
        $this->assertNull($this->attributeRepository->_Updated);
    }

    /**
     * @return array<string, array{string, array<int|string>|string}>
     */
    public static function invalidIdLists(): array
    {
        return [
            'negative scope id' => ['appliesToIds', [-1, 4]],
            'scope id above the column maximum' => ['appliesToIds', [16777216]],
            'zero scope id' => ['appliesToIds', [0]],
            'comma list for the entity ids' => ['appliesToIds', '3,4'],
            'negative secondary id' => ['secondaryEntityIds', [-1, 4]],
            'secondary id above the column maximum' => ['secondaryEntityIds', [16777216]],
            'text instead of an id' => ['secondaryEntityIds', ['abc']],
        ];
    }

    /**
     * @param array<int|string>|string $ids
     */
    #[DataProvider('invalidIdLists')]
    public function testRejectsAnInvalidScopeId(string $property, array|string $ids): void
    {
        $this->Stored(type: AttributeType::SingleLineText->value, category: $property === 'appliesToIds' ? AttributeCategory::User->value : AttributeCategory::Reservation->value);
        $request = new CustomAttributeRequest();
        $request->label = 'attributename';
        $request->type = AttributeType::SingleLineText->value;
        $request->categoryId = $property === 'appliesToIds' ? AttributeCategory::User->value : AttributeCategory::Reservation->value;
        $request->secondaryCategoryId = AttributeCategory::Resource->value;
        $request->$property = $ids;

        $update = $this->controller->Update(1, $request, $this->session);
        $create = $this->controller->Create($request, $this->session);

        $this->assertFalse($update->WasSuccessful());
        $this->assertFalse($create->WasSuccessful());
        $this->assertStringStartsWith($property . ' is invalid', implode(separator: "\n", array: $update->Errors()));
        $this->assertNull($this->attributeRepository->_Updated);
        $this->assertNull($this->attributeRepository->_Added);
    }

    public function testAcceptsTheDateType(): void
    {
        $request = $this->NewRequest(type: AttributeType::DateTime->value);

        $this->assertTrue($this->controller->Create($request, $this->session)->WasSuccessful());
        $this->assertSame(AttributeType::DateTime->value, $this->attributeRepository->_Added->Type());
    }

    public function testUpdateChangesOnlySentFields(): void
    {
        $stored = $this->Stored(type: AttributeType::SingleLineText->value, category: AttributeCategory::Reservation->value, regex: '/a/', required: true, sortOrder: 5);
        $stored->WithDescription('stored description');
        $scope = new AttributeScope(cases: [
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [1]), new ScopeCondition(dimension: ScopeDimension::Resource, ids: [2])]),
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [3])]),
        ]);
        $access = new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Admin);
        $stored->ChangeScope(scope: $scope);
        $stored->ChangeAccess(access: $access);
        $request = new CustomAttributeRequest();
        $request->label = 'new label';

        $result = $this->controller->Update(1, $request, $this->session);

        $this->assertTrue($result->WasSuccessful());
        $updated = $this->attributeRepository->_Updated;
        $this->assertSame('new label', $updated->Label());
        $this->assertSame('/a/', $updated->Regex());
        $this->assertTrue($updated->Required());
        $this->assertSame(5, $updated->SortOrder());
        $this->assertSame('stored description', $updated->Description());
        $this->assertEquals($scope, $updated->Scope());
        $this->assertEquals($access, $updated->Access());
        $this->assertSame(AttributeType::SingleLineText->value, $updated->Type());
        $this->assertSame(AttributeCategory::Reservation->value, $updated->Category());
    }

    public function testUpdateCanClearWhatItSendsEmpty(): void
    {
        $stored = $this->Stored(type: AttributeType::SingleLineText->value, category: AttributeCategory::User->value, regex: '/a/');
        $stored->WithDescription('stored description');
        $stored->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [1])]));
        $request = new CustomAttributeRequest();
        $request->regex = '';
        $request->description = '';
        $request->scope = [];

        $result = $this->controller->Update(1, $request, $this->session);

        $this->assertTrue($result->WasSuccessful());
        $this->assertNull($this->attributeRepository->_Updated->Regex());
        $this->assertNull($this->attributeRepository->_Updated->Description());
        $this->assertTrue($this->attributeRepository->_Updated->Scope()->isEmpty());
    }

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function fixedFields(): array
    {
        return [
            'a different type' => ['type', AttributeType::MultiLineText->value, 'type cannot be changed'],
            'a different category' => ['categoryId', AttributeCategory::Resource->value, 'categoryId cannot be changed'],
        ];
    }

    #[DataProvider('fixedFields')]
    public function testUpdateRejectsAChangeOfAFixedField(string $field, int $value, string $error): void
    {
        $this->Stored(type: AttributeType::SingleLineText->value, category: AttributeCategory::User->value);
        $request = new CustomAttributeRequest();
        $request->{$field} = $value;

        $result = $this->controller->Update(1, $request, $this->session);

        $this->assertFalse($result->WasSuccessful());
        $this->assertSame([$error], $result->Errors());
        $this->assertNull($this->attributeRepository->_Updated);
    }

    public function testUpdateAcceptsTheSameTypeAndCategory(): void
    {
        $this->Stored(type: AttributeType::SingleLineText->value, category: AttributeCategory::User->value);
        $request = new CustomAttributeRequest();
        $request->type = (string)AttributeType::SingleLineText->value;
        $request->categoryId = AttributeCategory::User->value;

        $this->assertTrue($this->controller->Update(1, $request, $this->session)->WasSuccessful());
    }

    public function testUpdateOfAMissingAttributeFails(): void
    {
        $this->attributeRepository->_CustomAttribute = null;
        $request = new CustomAttributeRequest();
        $request->label = 'label';

        $result = $this->controller->Update(1, $request, $this->session);

        $this->assertFalse($result->WasSuccessful());
        $this->assertTrue($result->IsNotFound());
        $this->assertNull($this->attributeRepository->_Updated);
    }

    public function testUpdateOfAnAttributeWithoutChangesKeepsItAsItIs(): void
    {
        $stored = $this->Stored(type: AttributeType::Select->value, category: AttributeCategory::User->value, possibleValues: 'a,b');

        $result = $this->controller->Update(1, new CustomAttributeRequest(), $this->session);

        $this->assertTrue($result->WasSuccessful());
        $this->assertEquals($stored->Definition(), $this->attributeRepository->_Updated->Definition());
    }

    public function testUpdateOfASelectListCannotEmptyItsOptions(): void
    {
        $this->Stored(type: AttributeType::Select->value, category: AttributeCategory::User->value, possibleValues: 'a,b');
        $request = new CustomAttributeRequest();
        $request->possibleValues = [];

        $result = $this->controller->Update(1, $request, $this->session);

        $this->assertFalse($result->WasSuccessful());
        $this->assertSame(['possibleValues is required when the type is a select list'], $result->Errors());
    }

    public function testCreateWithCasesAndLevels(): void
    {
        $request = $this->NewRequest(category: AttributeCategory::Reservation->value);
        $request->scope = [
            [['dimension' => 'user', 'ids' => [2, 1]], ['dimension' => 'resource', 'ids' => [3]]],
            [['dimension' => 'group', 'ids' => [4]]],
        ];
        $request->viewLevel = 'admin';
        $request->editLevel = 'admin';

        $result = $this->controller->Create($request, $this->session);

        $this->assertTrue($result->WasSuccessful(), implode(separator: "\n", array: $result->Errors()));
        $added = $this->attributeRepository->_Added;
        $this->assertEquals(
            new AttributeScope(cases: [
                new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [1, 2]), new ScopeCondition(dimension: ScopeDimension::Resource, ids: [3])]),
                new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [4])]),
            ]),
            $added->Scope()
        );
        $this->assertEquals(new AttributeAccess(viewLevel: AttributeAccessLevel::Admin, editLevel: AttributeAccessLevel::Admin), $added->Access());
    }

    public function testAFlatScopeIsOneCase(): void
    {
        $request = new CustomAttributeRequest(json_decode(json: json_encode(value: [
            'label' => 'label',
            'type' => 1,
            'categoryId' => AttributeCategory::Reservation->value,
            'scope' => [['dimension' => 'resource_type', 'ids' => [5]], ['dimension' => 'schedule', 'ids' => [6, 7]]],
        ])));

        $result = $this->controller->Create($request, $this->session);

        $this->assertTrue($result->WasSuccessful(), implode(separator: "\n", array: $result->Errors()));
        $this->assertEquals(
            AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::ResourceType, ids: [5]), new ScopeCondition(dimension: ScopeDimension::Schedule, ids: [6, 7])]),
            $this->attributeRepository->_Added->Scope()
        );
    }

    public function testACaseInJsonIsRead(): void
    {
        $request = new CustomAttributeRequest(json_decode(json: '{"scope": [[{"dimension": "user", "ids": [1]}], [{"dimension": "group", "ids": [2]}]]}'));
        $request->label = 'label';
        $request->type = 1;
        $request->categoryId = AttributeCategory::User->value;

        $result = $this->controller->Create($request, $this->session);

        $this->assertTrue($result->WasSuccessful(), implode(separator: "\n", array: $result->Errors()));
        $this->assertEquals(new AttributeScope(cases: [
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [1])]),
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [2])]),
        ]), $this->attributeRepository->_Added->Scope());
    }

    public function testCreateStoresTheDescription(): void
    {
        $request = $this->NewRequest();
        $request->description = '  Shown below the field  ';

        $result = $this->controller->Create($request, $this->session);

        $this->assertTrue($result->WasSuccessful());
        $this->assertSame('Shown below the field', $this->attributeRepository->_Added->Description());
    }

    public function testUpdateStoresTheDescription(): void
    {
        $this->Stored(type: AttributeType::SingleLineText->value, category: AttributeCategory::User->value);
        $request = new CustomAttributeRequest();
        $request->description = 'Shown below the field';

        $this->assertTrue($this->controller->Update(1, $request, $this->session)->WasSuccessful());
        $this->assertSame('Shown below the field', $this->attributeRepository->_Updated->Description());
    }

    public function testUpdateReplacesTheScope(): void
    {
        $stored = $this->Stored(type: AttributeType::SingleLineText->value, category: AttributeCategory::User->value);
        $stored->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [1])]));
        $request = new CustomAttributeRequest();
        $request->scope = [[['dimension' => 'group', 'ids' => [8]]], [['dimension' => 'user', 'ids' => [9]]]];

        $result = $this->controller->Update(1, $request, $this->session);

        $this->assertTrue($result->WasSuccessful(), implode(separator: "\n", array: $result->Errors()));
        $this->assertEquals(
            new AttributeScope(cases: [
                new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [8])]),
                new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [9])]),
            ]),
            $this->attributeRepository->_Updated->Scope()
        );
    }

    /**
     * @return array<string, array{AttributeAccess, string, string, AttributeAccess}>
     */
    public static function singleLevels(): array
    {
        return [
            'only a view level' => [new AttributeAccess(viewLevel: AttributeAccessLevel::Everyone, editLevel: AttributeAccessLevel::Admin), 'viewLevel', 'owner', new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Admin)],
            'only an edit level' => [new AttributeAccess(), 'editLevel', 'admin', new AttributeAccess(viewLevel: AttributeAccessLevel::Everyone, editLevel: AttributeAccessLevel::Admin)],
        ];
    }

    /**
     * A level that is not sent keeps its stored value.
     */
    #[DataProvider('singleLevels')]
    public function testUpdateWithOnlyOneLevel(AttributeAccess $stored, string $field, string $level, AttributeAccess $expected): void
    {
        $this->Stored(type: AttributeType::SingleLineText->value, category: AttributeCategory::Reservation->value)->ChangeAccess(access: $stored);
        $request = new CustomAttributeRequest();
        $request->{$field} = $level;

        $result = $this->controller->Update(1, $request, $this->session);

        $this->assertTrue($result->WasSuccessful());
        $this->assertEquals($expected, $this->attributeRepository->_Updated->Access());
    }

    /**
     * @return array<string, array{mixed, ?string, string}>
     */
    public static function invalidLevels(): array
    {
        return [
            'edit level less strict than view level' => ['admin', 'owner', 'viewLevel or editLevel is invalid: Edit level owner is not allowed with view level admin'],
            'edit level everyone' => [null, 'everyone', 'viewLevel or editLevel is invalid: Edit level everyone is not allowed with view level everyone'],
            'unknown view level' => ['nobody', null, 'viewLevel or editLevel is invalid: Unknown view level. Allowed values: everyone, owner, admin'],
            'unknown edit level' => [null, 'nobody', 'viewLevel or editLevel is invalid: Unknown edit level. Allowed values: everyone, owner, admin'],
            'level of the wrong type' => [['admin'], null, 'viewLevel or editLevel is invalid: Unknown view level. Allowed values: everyone, owner, admin'],
        ];
    }

    #[DataProvider('invalidLevels')]
    public function testRejectsAnInvalidLevelPair(mixed $viewLevel, ?string $editLevel, string $error): void
    {
        $request = $this->NewRequest();
        $request->viewLevel = $viewLevel;
        $request->editLevel = $editLevel;

        $result = $this->controller->Create($request, $this->session);

        $this->assertFalse($result->WasSuccessful());
        $this->assertNull($this->attributeRepository->_Added);
        $this->assertSame([$error], $result->Errors());
    }

    public function testRejectsAViewLevelThatMakesTheStoredEditLevelInvalid(): void
    {
        $this->Stored(type: AttributeType::SingleLineText->value, category: AttributeCategory::Reservation->value);
        $request = new CustomAttributeRequest();
        $request->viewLevel = 'admin';

        $result = $this->controller->Update(1, $request, $this->session);

        $this->assertFalse($result->WasSuccessful());
        $this->assertSame(['viewLevel or editLevel is invalid: Edit level owner is not allowed with view level admin'], $result->Errors());
        $this->assertNull($this->attributeRepository->_Updated);
    }

    /**
     * @return array<string, array{int, mixed}>
     */
    public static function invalidScopes(): array
    {
        $condition = ['dimension' => 'user', 'ids' => [1]];

        return [
            'a dimension the category does not have' => [AttributeCategory::User->value, [[['dimension' => 'schedule', 'ids' => [1]]]]],
            'group on a resource attribute' => [AttributeCategory::Resource->value, [[['dimension' => 'group', 'ids' => [1]]]]],
            'user on a resource type attribute' => [AttributeCategory::ResourceType->value, [[$condition]]],
            'a flat scope with a dimension the category does not have' => [AttributeCategory::User->value, [['dimension' => 'schedule', 'ids' => [1]]]],
            'an empty case' => [AttributeCategory::User->value, [[]]],
            'an empty case next to a good one' => [AttributeCategory::User->value, [[$condition], []]],
            'a dimension twice in a case' => [AttributeCategory::User->value, [[$condition, ['dimension' => 'user', 'ids' => [2]]]]],
            'an unknown dimension' => [AttributeCategory::User->value, [[['dimension' => 'colour', 'ids' => [1]]]]],
            'no dimension' => [AttributeCategory::User->value, [[['ids' => [1]]]]],
            'no ids' => [AttributeCategory::User->value, [[['dimension' => 'user']]]],
            'empty ids' => [AttributeCategory::User->value, [[['dimension' => 'user', 'ids' => []]]]],
            'an id of zero' => [AttributeCategory::User->value, [[['dimension' => 'user', 'ids' => [0]]]]],
            'an id above the column maximum' => [AttributeCategory::User->value, [[['dimension' => 'user', 'ids' => [16777216]]]]],
            'ids as a comma list' => [AttributeCategory::User->value, [[['dimension' => 'user', 'ids' => '1,2']]]],
            'a scope that is not a list' => [AttributeCategory::User->value, 'user'],
            'a condition that is not an object' => [AttributeCategory::User->value, [[5]]],
            'conditions and cases mixed' => [AttributeCategory::User->value, [$condition, [$condition]]],
            'more cases than the column holds' => [AttributeCategory::User->value, array_fill(start_index: 0, count: AttributeScope::MAX_CASES + 1, value: [$condition])],
        ];
    }

    #[DataProvider('invalidScopes')]
    public function testRejectsAnInvalidScope(int $category, mixed $scope): void
    {
        $request = $this->NewRequest(category: $category);
        $request->scope = $scope;
        $this->Stored(type: AttributeType::SingleLineText->value, category: $category);
        $update = new CustomAttributeRequest();
        $update->scope = $scope;

        $create = $this->controller->Create($request, $this->session);
        $updated = $this->controller->Update(1, $update, $this->session);

        $this->assertFalse($create->WasSuccessful());
        $this->assertFalse($updated->WasSuccessful());
        $this->assertStringStartsWith('scope is invalid', implode(separator: "\n", array: $create->Errors()));
        $this->assertNull($this->attributeRepository->_Added);
        $this->assertNull($this->attributeRepository->_Updated);
    }

    public function testAcceptsAsManyCasesAsTheColumnHolds(): void
    {
        $request = $this->NewRequest();
        $request->scope = array_fill(start_index: 0, count: AttributeScope::MAX_CASES, value: [['dimension' => 'user', 'ids' => [1]]]);

        $this->assertTrue($this->controller->Create($request, $this->session)->WasSuccessful());
    }

    /**
     * @return array<string, array{string, mixed, string, mixed}>
     */
    public static function mixedFields(): array
    {
        return [
            'appliesToIds and scope' => ['appliesToIds', [1], 'scope', []],
            'adminOnly and viewLevel' => ['adminOnly', false, 'viewLevel', 'admin'],
            'isPrivate and editLevel' => ['isPrivate', false, 'editLevel', 'admin'],
            'secondaryCategoryId and scope' => ['secondaryCategoryId', AttributeCategory::User->value, 'scope', []],
            'secondaryEntityIds and viewLevel' => ['secondaryEntityIds', [1], 'viewLevel', 'owner'],
        ];
    }

    #[DataProvider('mixedFields')]
    public function testRejectsOldAndNewFieldsTogether(string $old, mixed $oldValue, string $new, mixed $newValue): void
    {
        $this->Stored(type: AttributeType::SingleLineText->value, category: AttributeCategory::Reservation->value);
        $request = $this->NewRequest(category: AttributeCategory::Reservation->value);
        $request->$old = $oldValue;
        $request->$new = $newValue;
        $update = new CustomAttributeRequest();
        $update->$old = $oldValue;
        $update->$new = $newValue;

        $create = $this->controller->Create($request, $this->session);
        $updated = $this->controller->Update(1, $update, $this->session);

        $this->assertFalse($create->WasSuccessful());
        $this->assertFalse($updated->WasSuccessful());
        $this->assertStringContainsString('cannot be combined', implode(separator: "\n", array: $create->Errors()));
        $this->assertNull($this->attributeRepository->_Added);
        $this->assertNull($this->attributeRepository->_Updated);
    }

    public function testOldFieldsStillWork(): void
    {
        $request = $this->NewRequest(category: AttributeCategory::Resource->value);
        $request->appliesToIds = [7, 3];
        $request->adminOnly = true;

        $this->assertTrue($this->controller->Create($request, $this->session)->WasSuccessful());
        $added = $this->attributeRepository->_Added;
        $this->assertEquals(AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [3, 7])]), $added->Scope());
        $this->assertSame([3, 7], LegacyAttributeFields::EntityIds(attribute: $added));
        $this->assertSame(1, LegacyAttributeFields::AdminOnly(attribute: $added));
        $this->assertEquals(new AttributeAccess(viewLevel: AttributeAccessLevel::Admin, editLevel: AttributeAccessLevel::Admin), $added->Access());
    }

    public function testOldFieldsStillWorkForAReservation(): void
    {
        $request = $this->NewRequest(category: AttributeCategory::Reservation->value);
        $request->secondaryCategoryId = AttributeCategory::ResourceType->value;
        $request->secondaryEntityIds = '5,6';
        $request->isPrivate = true;

        $this->assertTrue($this->controller->Create($request, $this->session)->WasSuccessful());
        $added = $this->attributeRepository->_Added;
        $this->assertEquals(AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::ResourceType, ids: [5, 6])]), $added->Scope());
        $this->assertTrue(LegacyAttributeFields::IsPrivate(attribute: $added));
    }

    #[DataProvider('scopesTheOldFieldsCannotExpress')]
    public function testOldFieldsCannotChangeAScopeTheyCannotExpress(int $category, AttributeScope $scope, string $property, array|string|int $value): void
    {
        $stored = $this->Stored(type: AttributeType::SingleLineText->value, category: $category);
        $stored->ChangeScope(scope: $scope);
        $request = new CustomAttributeRequest();
        $request->$property = $value;

        $result = $this->controller->Update(1, $request, $this->session);

        $this->assertFalse($result->WasSuccessful());
        $this->assertStringContainsString('Send it as scope', implode(separator: "\n", array: $result->Errors()));
        $this->assertNull($this->attributeRepository->_Updated);
    }

    public static function scopesTheOldFieldsCannotExpress(): array
    {
        $user = new ScopeCondition(dimension: ScopeDimension::User, ids: [1]);
        $group = new ScopeCondition(dimension: ScopeDimension::Group, ids: [2]);
        $resource = new ScopeCondition(dimension: ScopeDimension::Resource, ids: [3]);

        return [
            'two cases' => [AttributeCategory::User->value, new AttributeScope(cases: [new ScopeCase(conditions: [$user]), new ScopeCase(conditions: [$group])]), 'appliesToIds', [4]],
            'a group rule' => [AttributeCategory::User->value, AttributeScope::single(conditions: [$user, $group]), 'appliesToIds', [4]],
            'only a group' => [AttributeCategory::User->value, AttributeScope::single(conditions: [$group]), 'appliesToIds', [4]],
            'reservation with two rules' => [AttributeCategory::Reservation->value, AttributeScope::single(conditions: [$user, $resource]), 'secondaryEntityIds', '4'],
            'reservation with a group' => [AttributeCategory::Reservation->value, AttributeScope::single(conditions: [$group]), 'secondaryCategoryId', AttributeCategory::User->value],
        ];
    }

    public function testOldFieldsSentBackUnchangedKeepTheScopeAndLevels(): void
    {
        $stored = $this->Stored(type: AttributeType::SingleLineText->value, category: AttributeCategory::Reservation->value);
        $scope = new AttributeScope(cases: [
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [1])]),
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [2]), new ScopeCondition(dimension: ScopeDimension::Schedule, ids: [3])]),
        ]);
        $access = new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Admin);
        $stored->ChangeScope(scope: $scope);
        $stored->ChangeAccess(access: $access);
        // what GET returns for it
        $request = new CustomAttributeRequest(json_decode(json: '{"label": "new", "appliesToIds": [], "adminOnly": 0, "isPrivate": true, "secondaryCategoryId": null, "secondaryEntityIds": []}'));

        $this->assertTrue($this->controller->Update(1, $request, $this->session)->WasSuccessful());
        $this->assertSame('new', $this->attributeRepository->_Updated->Label());
        $this->assertEquals($scope, $this->attributeRepository->_Updated->Scope());
        $this->assertEquals($access, $this->attributeRepository->_Updated->Access());
    }

    public function testAnOldFieldChangesAScopeItCanExpress(): void
    {
        $stored = $this->Stored(type: AttributeType::SingleLineText->value, category: AttributeCategory::Reservation->value);
        $stored->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [1])]));
        $request = new CustomAttributeRequest();
        $request->secondaryEntityIds = [4, 5];

        $this->assertTrue($this->controller->Update(1, $request, $this->session)->WasSuccessful());
        $this->assertEquals(AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [4, 5])]), $this->attributeRepository->_Updated->Scope());
    }

    public function testSecondaryEntityIdsNeedASecondaryCategory(): void
    {
        $this->Stored(type: AttributeType::SingleLineText->value, category: AttributeCategory::Reservation->value);
        $request = new CustomAttributeRequest();
        $request->secondaryEntityIds = [5];

        $result = $this->controller->Update(1, $request, $this->session);

        $this->assertFalse($result->WasSuccessful());
        $this->assertStringContainsString('secondaryEntityIds needs secondaryCategoryId', implode(separator: "\n", array: $result->Errors()));
        $this->assertNull($this->attributeRepository->_Updated);
    }

    public function testEmptyAppliesToIdsGiveAnEmptyScope(): void
    {
        $stored = $this->Stored(type: AttributeType::SingleLineText->value, category: AttributeCategory::User->value);
        $stored->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [1])]));
        $request = new CustomAttributeRequest();
        $request->appliesToIds = [];

        $this->assertTrue($this->controller->Update(1, $request, $this->session)->WasSuccessful());
        $this->assertTrue($this->attributeRepository->_Updated->Scope()->isEmpty());
    }

    public function testAnExplicitEmptyListIsNotAbsent(): void
    {
        $request = new CustomAttributeRequest(json_decode(json: '{"appliesToIds": [], "scope": null}'));

        $this->assertSame([], $request->appliesToIds);
        $this->assertNull($request->scope);
        $this->assertNull((new CustomAttributeRequest())->appliesToIds);
    }

    public function testAnOldAdminOnlyUpdateKeepsTheScope(): void
    {
        $stored = $this->Stored(type: AttributeType::SingleLineText->value, category: AttributeCategory::User->value);
        $scope = new AttributeScope(cases: [
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [1])]),
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [2])]),
        ]);
        $stored->ChangeScope(scope: $scope);
        $request = new CustomAttributeRequest();
        $request->adminOnly = true;

        $this->assertTrue($this->controller->Update(1, $request, $this->session)->WasSuccessful());
        $this->assertEquals($scope, $this->attributeRepository->_Updated->Scope());
        $this->assertSame(1, LegacyAttributeFields::AdminOnly(attribute: $this->attributeRepository->_Updated));
    }

    private function NewRequest(int $type = AttributeType::SingleLineText->value, int $category = AttributeCategory::User->value): CustomAttributeRequest
    {
        $request = new CustomAttributeRequest();
        $request->label = 'label';
        $request->type = $type;
        $request->categoryId = $category;

        return $request;
    }

    private function Stored(int $type, int $category, int $id = 1, ?string $regex = null, bool $required = false, ?string $possibleValues = null, int $sortOrder = 0): CustomAttribute
    {
        $attribute = new CustomAttribute($id, 'stored', $type, $category, $regex, $required, $possibleValues, $sortOrder);
        $this->attributeRepository->_CustomAttribute = $attribute;

        return $attribute;
    }

    public function testDeletesAttribute()
    {
        $result = $this->controller->Delete(1, $this->session);

        $this->assertEquals(true, $result->WasSuccessful());
        $this->assertEquals(1, $result->AttributeId());
    }
}
