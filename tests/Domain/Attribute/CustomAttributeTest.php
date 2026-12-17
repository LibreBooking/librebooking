<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Domain/namespace.php');

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\ScopeCase;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeCategory;
use PHPUnit\Framework\Attributes\DataProvider;

class CustomAttributeTest extends TestBase
{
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
        $this->assertSame(AttributeType::Select->value, $attribute->Type());
        $this->assertSame(AttributeCategory::Resource->value, $attribute->Category());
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
            scope: \LibreBooking\Domain\Attribute\AttributeScope::single(conditions: [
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
        $this->assertEquals($definition->scope, $attribute->Scope());
        $this->assertEquals($definition->access, $attribute->Access());
    }

    public function testUpdateCanRemoveAllOptions(): void
    {
        $attribute = CustomAttribute::Create(
            label: 'Colour',
            type: AttributeType::Select->value,
            category: AttributeCategory::User->value,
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
            sortOrder: 1
        );

        $this->assertSame([], $attribute->PossibleValueList());
        $this->assertNull($attribute->PossibleValues());
    }

    public function testMapsEntityIdsAndAdminOnlyOntoScopeAndLevels(): void
    {
        $attribute = CustomAttribute::Create(label: 'Badge', type: AttributeType::SingleLineText->value, category: AttributeCategory::User->value, regex: null, required: false, possibleValues: null, sortOrder: 1, entityIds: [4, 2], adminOnly: true);

        $definition = $attribute->Definition();
        $this->assertSame([2, 4], $definition->scope->singleCase()?->condition(dimension: \LibreBooking\Domain\Attribute\ScopeDimension::User)?->ids);
        $this->assertSame(\LibreBooking\Domain\Attribute\AttributeAccessLevel::Admin, $definition->access->viewLevel);
        $this->assertSame(\LibreBooking\Domain\Attribute\AttributeAccessLevel::Admin, $definition->access->editLevel);
    }

    /**
     * @return array<string, array{string, string, string, list<array<string, list<string>>>}>
     */
    public static function scopesWithoutAName(): array
    {
        return [
            'a deleted user' => ['2', '0:user:3!sep!0:user:8', '!sep!Ada Lovelace', [['user' => ['#3', 'Ada Lovelace']]]],
            'a deleted user in two cases' => ['2', '0:user:3!sep!0:user:8!sep!1:user:9', '!sep!Ada Lovelace!sep!', [['user' => ['#3', 'Ada Lovelace']], ['user' => ['#9']]]],
            'a deleted resource' => ['1', '0:resource:4!sep!0:resource:6', 'Room!sep!', [['resource' => ['Room', '#6']]]],
        ];
    }

    /**
     * @param list<array<string, list<string>>> $expected
     */
    #[DataProvider('scopesWithoutAName')]
    public function testAnEntityWithoutANameIsShownById(string $category, string $scope, string $descriptions, array $expected): void
    {
        $attribute = CustomAttribute::FromRow($this->row(category: $category, scope: $scope, descriptions: $descriptions));

        $this->assertSame($expected, $attribute->ScopeDescriptions());
    }

    public function testChangeScopeRejectsADimensionTheCategoryDoesNotHave(): void
    {
        $attribute = CustomAttribute::Create(label: 'Badge', type: AttributeType::SingleLineText->value, category: AttributeCategory::User->value, regex: null, required: false, possibleValues: null, sortOrder: 1);

        $this->expectException(InvalidArgumentException::class);

        $attribute->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [1])]));
    }

    public function testChangeScopeCannotTakeMoreCasesThanTheColumnNumbers(): void
    {
        $attribute = CustomAttribute::Create(label: 'Badge', type: AttributeType::SingleLineText->value, category: AttributeCategory::User->value, regex: null, required: false, possibleValues: null, sortOrder: 1);
        $case = new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [1])]);

        $this->expectException(InvalidArgumentException::class);

        $attribute->ChangeScope(scope: new AttributeScope(cases: array_fill(start_index: 0, count: AttributeScope::MAX_CASES + 1, value: $case)));
    }

    public function testChangeScopeAndAccessReplaceThem(): void
    {
        $attribute = CustomAttribute::Create(label: 'Room setup', type: AttributeType::SingleLineText->value, category: AttributeCategory::Reservation->value, regex: null, required: false, possibleValues: null, sortOrder: 1);
        $scope = $this->twoCases();
        $access = new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Admin);

        $attribute->ChangeScope(scope: $scope);
        $attribute->ChangeAccess(access: $access);

        $this->assertSame($scope, $attribute->Scope());
        $this->assertSame($access, $attribute->Access());
    }

    public function testAnAttributeIsLimitedToEntitiesWhenEveryCaseNamesThem(): void
    {
        $user = CustomAttribute::Create(label: 'Badge', type: AttributeType::SingleLineText->value, category: AttributeCategory::User->value, regex: null, required: false, possibleValues: null, sortOrder: 1);
        $this->assertFalse($user->LimitedToEntities(), 'no limit');
        $user->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [3])]));
        $this->assertTrue($user->LimitedToEntities(), 'single users');
        $user->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [3])]));
        $this->assertFalse($user->LimitedToEntities(), 'a group');
        $user->ChangeScope(scope: new AttributeScope(cases: [
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [3])]),
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [4])]),
        ]));
        $this->assertFalse($user->LimitedToEntities(), 'single users or a group');

        $reservation = CustomAttribute::Create(label: 'Room setup', type: AttributeType::SingleLineText->value, category: AttributeCategory::Reservation->value, regex: null, required: false, possibleValues: null, sortOrder: 1);
        $reservation->ChangeScope(scope: $this->twoCases());
        $this->assertTrue($reservation->LimitedToEntities(), 'a user, or a resource');
        $reservation->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Schedule, ids: [1])]));
        $this->assertFalse($reservation->LimitedToEntities(), 'a schedule');
    }

    private function twoCases(): AttributeScope
    {
        return new AttributeScope(cases: [
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [3])]),
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [4])]),
        ]);
    }

    /**
     * @return array<string, mixed> a custom_attributes row with its scope columns
     */
    private function row(string $category, string $scope, string $descriptions): array
    {
        return [
            ColumnNames::ATTRIBUTE_ID => '5', ColumnNames::ATTRIBUTE_LABEL => 'Badge', ColumnNames::ATTRIBUTE_TYPE => '1',
            ColumnNames::ATTRIBUTE_CATEGORY => $category, ColumnNames::ATTRIBUTE_CONSTRAINT => null, ColumnNames::ATTRIBUTE_REQUIRED => '0',
            ColumnNames::ATTRIBUTE_POSSIBLE_VALUES => null, ColumnNames::ATTRIBUTE_SORT_ORDER => '1',
            ColumnNames::ATTRIBUTE_SCOPE => $scope, ColumnNames::ATTRIBUTE_SCOPE_DESCRIPTIONS => $descriptions,
            ColumnNames::ATTRIBUTE_VIEW_LEVEL => 'everyone', ColumnNames::ATTRIBUTE_EDIT_LEVEL => 'owner',
        ];
    }
}
