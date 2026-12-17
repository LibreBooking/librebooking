<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Email/Messages/ReservationEmailTemplateContext.php');

use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeValues;
use LibreBooking\Domain\Attribute\ScopeCase;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use LibreBooking\Domain\Attribute\AttributeValue;

class ReservationEmailTemplateContextTest extends TestBase
{
    public function testReservationAttributesIncludeGlobalAndAllSelectedResourceMatches(): void
    {
        $owner = new FakeUser(10);
        $primaryResource = new FakeBookableResource(100, 'Primary');
        $additionalResource = new FakeBookableResource(200, 'Additional');

        $series = new TestReservationSeries();
        $series->WithOwnerId($owner->Id());
        $series->WithResource($primaryResource);
        $series->AddResource($additionalResource);
        $series->WithAttributeValue(new AttributeValue(1, 'primary match'));
        $series->WithAttributeValue(new AttributeValue(2, 'no secondary entities'));
        $series->WithAttributeValue(new AttributeValue(3, 'additional resource only'));
        $series->WithAttributeValue(new AttributeValue(4, 'unrelated resource'));

        $matchingPrimary = (new ReservationEmailTemplateTestAttribute(1))
            ->ForResourceIds([$primaryResource->GetResourceId()]);
        $noSecondaryEntities = new ReservationEmailTemplateTestAttribute(2);
        $matchingAdditionalOnly = (new ReservationEmailTemplateTestAttribute(3))
            ->ForResourceIds([$additionalResource->GetResourceId()]);
        $unrelatedResource = (new ReservationEmailTemplateTestAttribute(4))
            ->ForResourceIds([999]);

        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [
            $matchingPrimary,
            $noSecondaryEntities,
            $matchingAdditionalOnly,
            $unrelatedResource,
        ];

        $context = new ReservationEmailTemplateContext($series, $owner, $attributeRepository);

        $attributes = $context->ReservationAttributes(recipient: self::Owner());

        $this->assertCount(3, $attributes);
        $this->assertEquals(1, $attributes[0]['definition']->Id());
        $this->assertEquals('primary match', $attributes[0]['value']);
        $this->assertEquals(2, $attributes[1]['definition']->Id());
        $this->assertEquals('no secondary entities', $attributes[1]['value']);
        $this->assertEquals(3, $attributes[2]['definition']->Id());
        $this->assertEquals('additional resource only', $attributes[2]['value']);
        $this->assertNotContains(4, array_map(static fn (array $attribute): int => $attribute['definition']->Id(), $attributes));
    }

    public function testResourcesReturnsMultiResourcePayloadAndHonorsAdminOnlyFilter(): void
    {
        $this->fakeConfig->SetKey(ConfigKeys::UPLOAD_IMAGE_URL, 'uploads');

        $owner = new FakeUser(10);
        $primaryResource = new FakeBookableResource(100, 'Primary');
        $primaryResource->SetLocation('Room A');
        $primaryResource->SetContact('owner@example.com');
        $primaryResource->SetScheduleId(1);
        $primaryResource->SetAdminGroupId(501);
        $primaryResource->SetImage('primary.png');
        $primaryResource->WithAttributeValues(values: AttributeValues::fromArray(values: [11 => 'primary-visible', 12 => 'primary-admin']));

        $additionalResource = new FakeBookableResource(200, 'Secondary');
        $additionalResource->SetLocation('Room B');
        $additionalResource->SetContact('secondary@example.com');
        $additionalResource->SetScheduleId(2);
        $additionalResource->SetAdminGroupId(502);
        $additionalResource->WithAttributeValues(values: AttributeValues::fromArray(values: [11 => 'secondary-visible', 12 => 'secondary-admin']));

        $series = new TestReservationSeries();
        $series->WithOwnerId($owner->Id());
        $series->WithResource($primaryResource);
        $series->AddResource($additionalResource);

        $visibleResourceAttribute = $this->createResourceAttribute(11, [100, 200], false);
        $adminOnlyResourceAttribute = $this->createResourceAttribute(12, [100, 200], true);

        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [$visibleResourceAttribute, $adminOnlyResourceAttribute];

        $scheduleRepository = new FakeScheduleRepository();
        $scheduleRepository->_Schedules = [
            new Schedule(1, 'Schedule One', true, 0, 7),
            new Schedule(2, 'Schedule Two', false, 0, 7),
        ];

        $groupRepository = $this->createMock(IGroupViewRepository::class);
        $groupRepository->expects($this->once())
            ->method('GetGroupsByRole')
            ->with(RoleLevel::RESOURCE_ADMIN)
            ->willReturn([
                new GroupItemView(501, 'Resource Admin Group A'),
                new GroupItemView(502, 'Resource Admin Group B'),
            ]);

        $context = new ReservationEmailTemplateContext(
            $series,
            $owner,
            $attributeRepository,
            $scheduleRepository,
            $groupRepository
        );

        $withoutAdminOnly = $context->Resources(recipient: self::Owner());
        $this->assertCount(2, $withoutAdminOnly);
        $this->assertEquals('Primary', $withoutAdminOnly[0]['name']);
        $this->assertEquals('Schedule One', $withoutAdminOnly[0]['scheduleName']);
        $this->assertEquals('Resource Admin Group A', $withoutAdminOnly[0]['resourceAdministrator']);
        $this->assertEquals('Room A', $withoutAdminOnly[0]['location']);
        $this->assertEquals('owner@example.com', $withoutAdminOnly[0]['contact']);
        $this->assertEquals('uploads/primary.png', $withoutAdminOnly[0]['image']);
        $this->assertCount(1, $withoutAdminOnly[0]['attributes']);
        $this->assertEquals(11, $withoutAdminOnly[0]['attributes'][0]['definition']->Id());
        $this->assertEquals('primary-visible', $withoutAdminOnly[0]['attributes'][0]['value']);
        $this->assertEquals('Secondary', $withoutAdminOnly[1]['name']);
        $this->assertEquals('Schedule Two', $withoutAdminOnly[1]['scheduleName']);
        $this->assertEquals('Resource Admin Group B', $withoutAdminOnly[1]['resourceAdministrator']);
        $this->assertCount(1, $withoutAdminOnly[1]['attributes']);
        $this->assertEquals(11, $withoutAdminOnly[1]['attributes'][0]['definition']->Id());
        $this->assertEquals('secondary-visible', $withoutAdminOnly[1]['attributes'][0]['value']);

        $withAdminOnly = $context->Resources(recipient: self::Admin());
        $this->assertCount(2, $withAdminOnly[0]['attributes']);
        $this->assertEquals(12, $withAdminOnly[0]['attributes'][1]['definition']->Id());
        $this->assertEquals('primary-admin', $withAdminOnly[0]['attributes'][1]['value']);
        $this->assertCount(2, $withAdminOnly[1]['attributes']);
        $this->assertEquals(12, $withAdminOnly[1]['attributes'][1]['definition']->Id());
        $this->assertEquals('secondary-admin', $withAdminOnly[1]['attributes'][1]['value']);
    }

    public function testAnAdminSeesAResourcesAdminValuesOnlyWhereAdminForThatResource(): void
    {
        $owner = new FakeUser(userId: 10);
        $primaryResource = new FakeBookableResource(resourceId: 100, name: 'Primary');
        $primaryResource->WithAttributeValues(values: AttributeValues::fromArray(values: [12 => 'primary-admin']));
        $additionalResource = new FakeBookableResource(resourceId: 200, name: 'Secondary');
        $additionalResource->WithAttributeValues(values: AttributeValues::fromArray(values: [12 => 'secondary-admin']));

        $series = new TestReservationSeries();
        $series->WithOwnerId($owner->Id());
        $series->WithResource($primaryResource);
        $series->AddResource($additionalResource);

        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [$this->createResourceAttribute(id: 12, entityIds: [100, 200], adminOnly: true)];
        $groupRepository = $this->createStub(IGroupViewRepository::class);
        $groupRepository->method('GetGroupsByRole')->willReturn([]);

        $context = new ReservationEmailTemplateContext(
            reservationSeries: $series,
            reservationOwner: $owner,
            attributeRepository: $attributeRepository,
            scheduleRepository: new FakeScheduleRepository(),
            groupRepository: $groupRepository,
        );

        // an admin of the primary resource only
        $resourceAdmin = new FakeUser(userId: 20);
        $resourceAdmin->_IsResourceAdmin = false;
        $resourceAdmin->_ResourceAdminResourceIds = [100];
        // a group admin of the owner, admin for no resource
        $groupAdmin = new FakeUser(userId: 30);
        $groupAdmin->_IsResourceAdmin = false;

        $this->assertSame([['primary-admin'], []], self::ResourceValues(resources: $context->ResourcesForAdmin(admin: $resourceAdmin)));
        $this->assertSame([[], []], self::ResourceValues(resources: $context->ResourcesForAdmin(admin: $groupAdmin)));
    }

    /**
     * @param list<array{attributes: list<array{definition: CustomAttribute, value: ?string}>}> $resources
     * @return list<list<?string>>
     */
    private static function ResourceValues(array $resources): array
    {
        return array_map(
            callback: static fn (array $resource): array => array_column(array: $resource['attributes'], column_key: 'value'),
            array: $resources,
        );
    }

    public function testReservationAttributesRespectSecondaryCategoryWhenScoped(): void
    {
        $owner = new FakeUser(10);
        $primaryResource = new FakeBookableResource(100, 'Primary');
        $primaryResource->SetResourceTypeId(55);
        $additionalResource = new FakeBookableResource(200, 'Additional');
        $additionalResource->SetResourceTypeId(66);

        $series = new TestReservationSeries();
        $series->WithOwnerId($owner->Id());
        $series->WithResource($primaryResource);
        $series->AddResource($additionalResource);
        $series->WithAttributeValue(new AttributeValue(11, 'resource type match'));
        $series->WithAttributeValue(new AttributeValue(12, 'resource type id collides with resource id'));
        $series->WithAttributeValue(new AttributeValue(13, 'user match'));
        $series->WithAttributeValue(new AttributeValue(14, 'user id collides with resource id'));
        $series->WithAttributeValue(new AttributeValue(15, 'resource match'));
        $series->WithAttributeValue(new AttributeValue(16, 'resource no match'));
        $series->WithAttributeValue(new AttributeValue(17, 'global'));

        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [
            (new ReservationEmailTemplateTestAttribute(11))->ForResourceTypeIds([55]),
            (new ReservationEmailTemplateTestAttribute(12))->ForResourceTypeIds([100]),
            (new ReservationEmailTemplateTestAttribute(13))->ForUserIds([$owner->Id()]),
            (new ReservationEmailTemplateTestAttribute(14))->ForUserIds([100]),
            (new ReservationEmailTemplateTestAttribute(15))->ForResourceIds([$additionalResource->GetResourceId()]),
            (new ReservationEmailTemplateTestAttribute(16))->ForResourceIds([999]),
            new ReservationEmailTemplateTestAttribute(17),
        ];

        $context = new ReservationEmailTemplateContext($series, $owner, $attributeRepository);

        $attributes = $context->ReservationAttributes(recipient: self::Owner());
        $attributeIds = array_map(static fn (array $attribute): int => $attribute['definition']->Id(), $attributes);

        $this->assertSame([11, 13, 15, 17], $attributeIds);
    }

    public function testResourcesBuildsAttributeRowsWithBlankCheckboxAndDatetimeValues(): void
    {
        $owner = new FakeUser(10);
        $primaryResource = new FakeBookableResource(100, 'Primary');
        $primaryResource->SetScheduleId(1);
        $primaryResource->SetAdminGroupId(501);

        $dateObject = Date::Parse('2026-03-01 10:30:00', 'UTC');
        $dateString = '2026-03-01 11:45:00';

        $primaryResource->WithAttributeValues(values: AttributeValues::fromArray(values: [
            21 => '',
            22 => '1',
            23 => '0',
            24 => $dateObject->ToDatabase(),
            25 => $dateString,
        ]));

        $series = new TestReservationSeries();
        $series->WithOwnerId($owner->Id());
        $series->WithResource($primaryResource);

        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [
            $this->createResourceAttribute(21, [100], false, CustomAttributeTypes::SINGLE_LINE_TEXTBOX, 'Blank Value'),
            $this->createResourceAttribute(22, [100], false, CustomAttributeTypes::CHECKBOX, 'Checkbox True'),
            $this->createResourceAttribute(23, [100], false, CustomAttributeTypes::CHECKBOX, 'Checkbox False'),
            $this->createResourceAttribute(24, [100], false, CustomAttributeTypes::DATETIME, 'Date Object'),
            $this->createResourceAttribute(25, [100], false, CustomAttributeTypes::DATETIME, 'Date String'),
        ];

        $scheduleRepository = new FakeScheduleRepository();
        $scheduleRepository->_Schedules = [new Schedule(1, 'Schedule One', true, 0, 7)];

        $groupRepository = $this->createMock(IGroupViewRepository::class);
        $groupRepository->expects($this->once())
            ->method('GetGroupsByRole')
            ->with(RoleLevel::RESOURCE_ADMIN)
            ->willReturn([new GroupItemView(501, 'Resource Admin Group A')]);

        $context = new ReservationEmailTemplateContext(
            $series,
            $owner,
            $attributeRepository,
            $scheduleRepository,
            $groupRepository
        );

        $resources = $context->Resources(recipient: self::Owner());

        $this->assertCount(1, $resources);
        $rowsByLabel = [];
        foreach ($resources[0]['attributeRows'] as $row) {
            $rowsByLabel[$row['label']] = $row['displayValue'];
        }

        $localized = Resources::GetInstance();
        $dateFormat = $localized->GetDateFormat('general_datetime');

        $this->assertSame('', $rowsByLabel['Blank Value']);
        $this->assertSame($localized->GetString('True'), $rowsByLabel['Checkbox True']);
        $this->assertSame($localized->GetString('False'), $rowsByLabel['Checkbox False']);
        $this->assertSame($dateObject->Format($dateFormat), $rowsByLabel['Date Object']);
        $this->assertSame(Date::Parse($dateString)->Format($dateFormat), $rowsByLabel['Date String']);
    }

    public function testRepeatVariablesReturnsEmptyListsForNonRecurringSeries(): void
    {
        $owner = new FakeUser(10);
        $primaryResource = new FakeBookableResource(100, 'Primary');

        $series = new TestReservationSeries();
        $series->WithOwnerId($owner->Id());
        $series->WithResource($primaryResource);
        $series->WithCurrentInstance(new TestReservation());

        $context = new ReservationEmailTemplateContext($series, $owner, new FakeAttributeRepository());
        $repeatVariables = $context->GetRecurrenceInstances('UTC');

        $this->assertEmpty($repeatVariables['RepeatDates']);
        $this->assertEmpty($repeatVariables['RepeatRanges']);
    }

    public function testRepeatVariablesExpandsRecurringSeriesUsingRequestedTimezone(): void
    {
        $owner = new FakeUser(10);
        $primaryResource = new FakeBookableResource(100, 'Primary');

        $series = new TestReservationSeries();
        $series->WithOwnerId($owner->Id());
        $series->WithBookedBy(new FakeUserSession(false, 'UTC', 20));
        $series->WithResource($primaryResource);

        $start = Date::Parse('2026-03-01 10:00:00', 'UTC');
        $end = Date::Parse('2026-03-01 11:00:00', 'UTC');
        $series->WithCurrentInstance(new TestReservation('ref-1', new DateRange($start, $end), 1));
        $series->WithRepeatOptions(new RepeatDaily(1, Date::Parse('2026-03-03', 'UTC')));

        $context = new ReservationEmailTemplateContext($series, $owner, new FakeAttributeRepository());
        $repeatVariables = $context->GetRecurrenceInstances('America/Chicago');

        $this->assertCount(3, $repeatVariables['RepeatDates']);
        $this->assertCount(3, $repeatVariables['RepeatRanges']);
        $this->assertEquals('America/Chicago', $repeatVariables['RepeatDates'][0]->Timezone());
        $this->assertEquals('America/Chicago', $repeatVariables['RepeatRanges'][0]->GetBegin()->Timezone());
    }

    public function testCreatedByReturnsNullWhenBookedByMatchesOwner(): void
    {
        $owner = new FakeUser(10);
        $primaryResource = new FakeBookableResource(100, 'Primary');

        $series = new TestReservationSeries();
        $series->WithOwnerId($owner->Id());
        $series->WithBookedBy(new FakeUserSession(false, 'UTC', $owner->Id()));
        $series->WithResource($primaryResource);

        $context = new ReservationEmailTemplateContext($series, $owner, new FakeAttributeRepository());

        $this->assertNull($context->CreatedBy());
    }

    public function testCreatedByReturnsNameWhenBookedByDiffersFromOwner(): void
    {
        $owner = new FakeUser(10);
        $primaryResource = new FakeBookableResource(100, 'Primary');

        $series = new TestReservationSeries();
        $series->WithOwnerId($owner->Id());
        $series->WithBookedBy(new FakeUserSession(false, 'UTC', 99));
        $series->WithResource($primaryResource);

        $context = new ReservationEmailTemplateContext($series, $owner, new FakeAttributeRepository());
        $createdBy = $context->CreatedBy();

        $this->assertNotNull($createdBy);
        $this->assertEquals('first last', (string)$createdBy);
    }

    public function testATwoCaseReservationAttributeAppliesOnlyWhereOneOfItsCasesApplies(): void
    {
        $series = new TestReservationSeries();
        $series->WithOwnerId(10);
        $series->WithResource(new FakeBookableResource(100, 'Primary'));
        $attributeRepository = new FakeAttributeRepository();
        // resource 999, or an owner in group 4
        $attributeRepository->_CustomAttributes = [self::TwoCaseAttribute(
            category: AttributeCategory::Reservation,
            first: new ScopeCondition(dimension: ScopeDimension::Resource, ids: [999]),
            second: new ScopeCondition(dimension: ScopeDimension::Group, ids: [4]),
        )];
        $member = new FakeUser(10);
        $member->WithGroups([new UserGroup(groupId: 4, groupName: 'members')]);
        $other = new FakeUser(10);
        $other->WithGroups([new UserGroup(groupId: 5, groupName: 'others')]);

        $this->assertCount(1, (new ReservationEmailTemplateContext($series, $member, $attributeRepository))->ReservationAttributes(recipient: self::Owner()));
        $this->assertSame([], (new ReservationEmailTemplateContext($series, $other, $attributeRepository))->ReservationAttributes(recipient: self::Owner()));
    }

    public function testReservationAttributesShowEachRecipientWhatTheirRoleMaySee(): void
    {
        $owner = new FakeUser(10);
        $series = new TestReservationSeries();
        $series->WithOwnerId($owner->Id());
        $series->WithResource(new FakeBookableResource(100, 'Primary'));
        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [];
        foreach (AttributeAccessLevel::cases() as $i => $viewLevel) {
            $attributeRepository->_CustomAttributes[] = CustomAttribute::FromDefinition(definition: new AttributeDefinition(
                id: $i + 1,
                label: $viewLevel->value,
                type: AttributeType::SingleLineText,
                category: AttributeCategory::Reservation,
                access: new AttributeAccess(viewLevel: $viewLevel, editLevel: AttributeAccessLevel::Admin),
            ));
            $series->WithAttributeValue(new AttributeValue(attributeId: $i + 1, value: $viewLevel->value));
        }
        $context = new ReservationEmailTemplateContext($series, $owner, $attributeRepository);
        $values = static fn (AccessContext $recipient): array => array_map(
            callback: static fn (array $attribute): ?string => $attribute['value'],
            array: $context->ReservationAttributes(recipient: $recipient),
        );

        $this->assertSame(['everyone'], $values(AccessContext::nobody()));
        $this->assertSame(['everyone', 'owner'], $values(self::Owner()));
        $this->assertSame(['everyone', 'owner', 'admin'], $values(self::Admin()));
    }

    public function testAResourceHasNoOwner(): void
    {
        $resource = new FakeBookableResource(100, 'Primary');
        $resource->WithAttributeValues(values: AttributeValues::fromArray(values: [1 => 'owner level']));
        $series = new TestReservationSeries();
        $series->WithOwnerId(10);
        $series->WithResource($resource);
        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 1,
            label: 'owner level',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::Resource,
            access: new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Admin),
        ))];
        $groupRepository = $this->createStub(IGroupViewRepository::class);
        $groupRepository->method('GetGroupsByRole')->willReturn([]);
        $context = new ReservationEmailTemplateContext($series, new FakeUser(10), $attributeRepository, new FakeScheduleRepository(), $groupRepository);

        $this->assertSame([], $context->Resources(recipient: self::Owner())[0]['attributes'], 'the reservation owner');
        $this->assertCount(1, $context->Resources(recipient: self::Admin())[0]['attributes'], 'an admin');
    }

    private static function Owner(): AccessContext
    {
        return AccessContext::owner();
    }

    private static function Admin(): AccessContext
    {
        return AccessContext::admin();
    }

    private static function TwoCaseAttribute(AttributeCategory $category, ScopeCondition $first, ScopeCondition $second): CustomAttribute
    {
        return CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 1,
            label: 'two cases',
            type: AttributeType::SingleLineText,
            category: $category,
            scope: new AttributeScope(cases: [new ScopeCase(conditions: [$first]), new ScopeCase(conditions: [$second])]),
        ));
    }

    private function createResourceAttribute(
        int $id,
        array $entityIds,
        bool $adminOnly,
        int $type = CustomAttributeTypes::SINGLE_LINE_TEXTBOX,
        ?string $label = null
    ): CustomAttribute {
        return new CustomAttribute(
            id: $id,
            label: $label ?? ('resource attribute ' . $id),
            type: $type,
            category: CustomAttributeCategory::RESOURCE,
            regex: null,
            required: false,
            possibleValues: null,
            sortOrder: 1,
            entityIds: $entityIds,
            adminOnly: $adminOnly
        );
    }
}

class ReservationEmailTemplateTestAttribute extends FakeCustomAttribute
{
    public function __construct(int $id)
    {
        parent::__construct($id);
    }

    public function ForResourceIds(array $entityIds): self
    {
        $this->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: $entityIds)]));

        return $this;
    }

    public function ForResourceTypeIds(array $entityIds): self
    {
        $this->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::ResourceType, ids: $entityIds)]));

        return $this;
    }

    public function ForUserIds(array $entityIds): self
    {
        $this->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: $entityIds)]));

        return $this;
    }
}
