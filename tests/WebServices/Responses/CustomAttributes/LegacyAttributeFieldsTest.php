<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Domain/namespace.php');
require_once(ROOT_DIR . 'WebServices/Responses/CustomAttributes/LegacyAttributeFields.php');

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\ScopeCase;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeCategory;

class LegacyAttributeFieldsTest extends TestBase
{
    public function testMapsEntityIdsAndAdminOnlyOntoScopeAndLevels(): void
    {
        $attribute = $this->attribute(category: AttributeCategory::User->value, entityIds: [4, 2], adminOnly: true);

        $this->assertSame([2, 4], LegacyAttributeFields::EntityIds(attribute: $attribute));
        $this->assertSame(1, LegacyAttributeFields::AdminOnly(attribute: $attribute));

        $attribute->SetAdminOnly(adminOnly: '0');

        $this->assertSame(0, LegacyAttributeFields::AdminOnly(attribute: $attribute));
        $this->assertEquals(new AttributeAccess(), $attribute->Access());
    }

    public function testMapsTheSecondaryScopeAndPrivateOntoScopeAndLevels(): void
    {
        $attribute = $this->attribute(category: AttributeCategory::Reservation->value);
        LegacyAttributeFields::SetSecondaryEntities(attribute: $attribute, category: AttributeCategory::ResourceType->value, entityIds: [3]);
        LegacyAttributeFields::SetPrivate(attribute: $attribute, isPrivate: true);

        $this->assertSame(AttributeCategory::ResourceType->value, LegacyAttributeFields::SecondaryCategory(attribute: $attribute));
        $this->assertSame([3], LegacyAttributeFields::SecondaryEntityIds(attribute: $attribute));
        $this->assertTrue(LegacyAttributeFields::IsPrivate(attribute: $attribute));
        $this->assertSame(AttributeAccessLevel::Owner, $attribute->Access()->viewLevel);

        LegacyAttributeFields::SetSecondaryEntities(attribute: $attribute, category: null, entityIds: null);
        LegacyAttributeFields::SetPrivate(attribute: $attribute, isPrivate: false);

        $this->assertNull(LegacyAttributeFields::SecondaryCategory(attribute: $attribute));
        $this->assertTrue($attribute->Scope()->isEmpty());
        $this->assertFalse(LegacyAttributeFields::IsPrivate(attribute: $attribute));
    }

    public function testAdminOnlyWinsOverPrivate(): void
    {
        $attribute = $this->attribute(category: AttributeCategory::Reservation->value, adminOnly: true);
        LegacyAttributeFields::SetPrivate(attribute: $attribute, isPrivate: true);

        $this->assertSame(1, LegacyAttributeFields::AdminOnly(attribute: $attribute));
        $this->assertFalse(LegacyAttributeFields::IsPrivate(attribute: $attribute));
    }

    public function testMakingAnAttributePrivateKeepsAStricterEditLevel(): void
    {
        $attribute = $this->attribute(category: AttributeCategory::Reservation->value);
        $attribute->ChangeAccess(access: new AttributeAccess(viewLevel: AttributeAccessLevel::Everyone, editLevel: AttributeAccessLevel::Admin));

        LegacyAttributeFields::SetPrivate(attribute: $attribute, isPrivate: true);

        $this->assertEquals(new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Admin), $attribute->Access());
    }

    public function testMakingAnAttributePublicKeepsItsEditLevel(): void
    {
        $attribute = $this->attribute(category: AttributeCategory::Reservation->value);
        $attribute->ChangeAccess(access: new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Admin));

        LegacyAttributeFields::SetPrivate(attribute: $attribute, isPrivate: false);

        $this->assertEquals(new AttributeAccess(viewLevel: AttributeAccessLevel::Everyone, editLevel: AttributeAccessLevel::Admin), $attribute->Access());
    }

    public function testOnlyReservationAttributesCanBePrivate(): void
    {
        $attribute = $this->attribute(category: AttributeCategory::User->value);

        LegacyAttributeFields::SetPrivate(attribute: $attribute, isPrivate: true);

        $this->assertFalse(LegacyAttributeFields::IsPrivate(attribute: $attribute));
        $this->assertSame(AttributeAccessLevel::Everyone, $attribute->Access()->viewLevel);
    }

    public function testIgnoresAnUnknownSecondaryCategory(): void
    {
        $attribute = $this->attribute(category: AttributeCategory::Reservation->value);

        LegacyAttributeFields::SetSecondaryEntities(attribute: $attribute, category: 3, entityIds: [1]);

        $this->assertNull(LegacyAttributeFields::SecondaryCategory(attribute: $attribute));
        $this->assertTrue($attribute->Scope()->isEmpty());
    }

    public function testIgnoresTheEmptyEntryOfATrailingCommaInASecondaryEntityList(): void
    {
        $attribute = $this->attribute(category: AttributeCategory::Reservation->value);

        LegacyAttributeFields::SetSecondaryEntities(attribute: $attribute, category: AttributeCategory::Resource->value, entityIds: '3,4,');
        $this->assertSame([3, 4], LegacyAttributeFields::SecondaryEntityIds(attribute: $attribute));

        LegacyAttributeFields::SetSecondaryEntities(attribute: $attribute, category: AttributeCategory::Resource->value, entityIds: ',');
        $this->assertTrue($attribute->Scope()->isEmpty());
    }

    public function testTheSecondaryEntitiesReplaceTheScopeWithOneCase(): void
    {
        $attribute = $this->attribute(category: AttributeCategory::Reservation->value);
        $attribute->ChangeScope(scope: $this->twoCases());

        LegacyAttributeFields::SetSecondaryEntities(attribute: $attribute, category: AttributeCategory::User->value, entityIds: [5]);

        $this->assertCount(1, $attribute->Scope()->cases);
        $this->assertSame([5], $attribute->Scope()->singleCase()?->condition(dimension: ScopeDimension::User)?->ids);
    }

    public function testTheOldFieldsReadOnlyASingleCase(): void
    {
        $reservation = $this->attribute(category: AttributeCategory::Reservation->value);
        $reservation->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [4])]));
        $this->assertSame(AttributeCategory::Resource->value, LegacyAttributeFields::SecondaryCategory(attribute: $reservation));
        $this->assertSame([4], LegacyAttributeFields::SecondaryEntityIds(attribute: $reservation));

        $reservation->ChangeScope(scope: $this->twoCases());
        $this->assertNull(LegacyAttributeFields::SecondaryCategory(attribute: $reservation));
        $this->assertSame([], LegacyAttributeFields::SecondaryEntityIds(attribute: $reservation));

        // One case with two conditions has no secondary pair either.
        $reservation->ChangeScope(scope: AttributeScope::single(conditions: [
            new ScopeCondition(dimension: ScopeDimension::User, ids: [3]),
            new ScopeCondition(dimension: ScopeDimension::Resource, ids: [4]),
        ]));
        $this->assertNull(LegacyAttributeFields::SecondaryCategory(attribute: $reservation));

        $user = $this->attribute(category: AttributeCategory::User->value, entityIds: [3]);
        $this->assertSame([3], LegacyAttributeFields::EntityIds(attribute: $user));
        // the user condition of one case, also next to another condition
        $user->ChangeScope(scope: AttributeScope::single(conditions: [
            new ScopeCondition(dimension: ScopeDimension::User, ids: [7]),
            new ScopeCondition(dimension: ScopeDimension::Group, ids: [2]),
        ]));
        $this->assertSame([7], LegacyAttributeFields::EntityIds(attribute: $user));
        $user->ChangeScope(scope: new AttributeScope(cases: [
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [3])]),
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [4])]),
        ]));
        $this->assertSame([], LegacyAttributeFields::EntityIds(attribute: $user));
    }

    /**
     * @param int[] $entityIds
     */
    private function attribute(int $category, array $entityIds = [], bool $adminOnly = false): CustomAttribute
    {
        return CustomAttribute::Create(
            label: 'Room setup',
            type: AttributeType::SingleLineText->value,
            category: $category,
            regex: null,
            required: false,
            possibleValues: null,
            sortOrder: 1,
            entityIds: $entityIds,
            adminOnly: $adminOnly
        );
    }

    private function twoCases(): AttributeScope
    {
        return new AttributeScope(cases: [
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [3])]),
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [4])]),
        ]);
    }
}
