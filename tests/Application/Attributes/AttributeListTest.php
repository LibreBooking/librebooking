<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');

use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeSubject;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeValues;
use LibreBooking\Domain\Attribute\ScopeCase;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;

class AttributeListTest extends TestBase
{
    public function testCanGetLabelsOfAllAttributes()
    {
        $attribute1 = new TestCustomAttribute(1, 'a1');
        $attribute2 = new TestCustomAttribute(2, 'a2');
        $attribute3 = new TestCustomAttribute(3, 'a3');

        $list = new AttributeList();
        $list->AddDefinition($attribute1);
        $list->AddDefinition($attribute2);
        $list->AddDefinition($attribute3);

        $labels = $list->GetLabels();

        $this->assertEquals(['a1', 'a2', 'a3'], $labels);
        $this->assertEquals([1 => $attribute1, 2 => $attribute2, 3 => $attribute3], $list->GetDefinitions());
    }

    public function testGetsAttributeValuesForEntity()
    {
        $entityId = 400;
        $attribute1 = new TestCustomAttribute(1, 'a1');
        $attribute2 = new TestCustomAttribute(2, 'a2');
        $attribute3 = new TestCustomAttribute(3, 'a3');

        $list = new AttributeList();
        $list->AddDefinition($attribute1);
        $list->AddDefinition($attribute2);
        $list->AddDefinition($attribute3);
        $list->AddValues(entityId: $entityId, values: AttributeValues::fromArray(values: [1 => 'att1', 3 => 'att3', 4 => 'att2']));

        $values = $list->GetAttributes(entityId: $entityId, viewer: self::Anyone());

        $this->assertEquals([['definition' => $attribute1, 'value' => 'att1'], ['definition' => $attribute2, 'value' => null], ['definition' => $attribute3, 'value' => 'att3']], $values);
    }

    public function testWhenAttributeAppliesToSubsetOfEntities()
    {
        $entityId = 400;
        $attribute1 = new TestCustomAttribute(1, 'a1', $entityId);

        $list = new AttributeList();
        $list->AddDefinition($attribute1);
        $list->AddValues(entityId: $entityId, values: AttributeValues::fromArray(values: [1 => 'att1']));
        $list->AddValues(entityId: 2, values: AttributeValues::fromArray(values: [1 => 'att2']));

        $values = $list->GetAttributes(entityId: $entityId, viewer: self::Anyone());

        $this->assertEquals([['definition' => $attribute1, 'value' => 'att1']], $values);
    }

    public function testATwoCaseAttributeAppliesOnlyWhereOneOfItsCasesApplies(): void
    {
        // the user 400, or a member of group 7
        $attribute = CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 1,
            label: 'a1',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::User,
            scope: new AttributeScope(cases: [
                new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [400])]),
                new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [7])]),
            ]),
        ));
        $list = new AttributeList();
        $list->AddDefinition($attribute);
        $list->AddValues(entityId: 500, values: AttributeValues::fromArray(values: [1 => 'v']));

        $this->assertEquals([['definition' => $attribute, 'value' => null]], $list->GetAttributes(entityId: 400, viewer: self::Anyone()));
        $this->assertSame([], $list->GetAttributes(entityId: 500, viewer: self::Anyone()));
        $this->assertSame([], $list->GetAttributes(entityId: null, viewer: self::Anyone()));
        $this->assertEquals([['definition' => $attribute, 'value' => 'v']], $list->GetAttributes(entityId: 500, viewer: self::Anyone(), subject: AttributeSubject::forUser(userId: 500, groupIds: [7])));
        $this->assertSame([], $list->GetDefinitions(500, AttributeSubject::forUser(userId: 500, groupIds: [8])));
    }

    public function testTheViewLevelHidesValuesFromViewersWhoMayNotSeeThem(): void
    {
        $list = new AttributeList();
        $values = [];
        foreach (AttributeAccessLevel::cases() as $i => $level) {
            $list->AddDefinition(CustomAttribute::FromDefinition(definition: new AttributeDefinition(
                id: $i + 1,
                label: $level->value,
                type: AttributeType::SingleLineText,
                category: AttributeCategory::User,
                access: new AttributeAccess(viewLevel: $level, editLevel: AttributeAccessLevel::Admin),
            )));
            $values[$i + 1] = $level->value;
        }
        $list->AddValues(entityId: 400, values: AttributeValues::fromArray(values: $values));

        $seenBy = static fn (AccessContext $viewer): array => array_map(
            callback: static fn (array $attribute): ?string => $attribute['value'],
            array: $list->GetAttributes(entityId: 400, viewer: $viewer),
        );

        $this->assertSame(['everyone'], $seenBy(self::Anyone()));
        $this->assertSame(['everyone', 'owner'], $seenBy(AccessContext::owner()));
        $this->assertSame(['everyone', 'owner', 'admin'], $seenBy(AccessContext::admin()));
    }

    private static function Anyone(): AccessContext
    {
        return AccessContext::nobody();
    }
}
