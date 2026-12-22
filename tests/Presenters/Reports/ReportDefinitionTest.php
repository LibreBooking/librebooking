<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/Reports/GenerateReportPresenter.php');

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;

class ReportDefinitionTest extends TestBase
{
    /**
     * @var FakeAttributeRepository
     */
    private $attributeRepository;

    private UserSession $admin;

    public function setUp(): void
    {
        $this->attributeRepository = new FakeAttributeRepository();
        parent::setup();
        $this->admin = new FakeUserSession(isAdmin: true);
    }

    public function testAReportHidesValuesTheViewerMayNotSee(): void
    {
        $authorization = new FakeAuthorizationService();
        $this->fakePluginManager->authorizationPlugin = $authorization;
        $resourceRepository = new FakeResourceRepository();
        $resourceRepository->_Resource = new FakeBookableResource(10);
        $userRepository = new FakeUserRepository();
        $attribute = static fn (int $id, AttributeAccessLevel $viewLevel, AttributeScope $scope = new AttributeScope()): CustomAttribute => CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: $id,
            label: "a$id",
            type: AttributeType::SingleLineText,
            category: AttributeCategory::Reservation,
            scope: $scope,
            access: new AttributeAccess(viewLevel: $viewLevel, editLevel: AttributeAccessLevel::Admin),
        ));
        $this->attributeRepository->_CustomAttributes = [
            $attribute(id: 1, viewLevel: AttributeAccessLevel::Everyone),
            $attribute(id: 2, viewLevel: AttributeAccessLevel::Owner),
            $attribute(id: 3, viewLevel: AttributeAccessLevel::Admin),
            $attribute(id: 4, viewLevel: AttributeAccessLevel::Everyone, scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [99])])),
        ];
        $viewer = new FakeUserSession(userId: 1);
        $rows = [
            [ColumnNames::OWNER_USER_ID => 1, ColumnNames::RESOURCE_ID => 10, ColumnNames::ATTRIBUTE_LIST => '1=e1!sep!2=o1!sep!3=a1!sep!4=s1!sep!5=gone'],
            [ColumnNames::OWNER_USER_ID => 2, ColumnNames::RESOURCE_ID => 10, ColumnNames::ATTRIBUTE_LIST => '1=e2!sep!2=o2!sep!3=a2!sep!4=s2'],
        ];
        $cells = function (UserSession $viewer) use ($rows, $resourceRepository, $userRepository): array {
            $report = new CustomReport(rows: $rows, attributeRepository: $this->attributeRepository, viewer: $viewer, resourceRepository: $resourceRepository, userRepository: $userRepository);
            $definition = new ReportDefinition($report, null);

            return array_map(
                callback: static fn (array $row): array => array_map(callback: static fn (ReportCell $cell): ?string => $cell->Value(), array: $definition->GetRow($row)),
                array: $report->GetData()->Rows(),
            );
        };

        // the id columns are not shown; the cells are attributes 1 to 4
        $this->assertSame([['e1', 'o1', null, null], ['e2', null, null, null]], $cells($viewer), 'the owner of the first');

        $authorization->_IsAdminFor = true;
        $this->assertSame([['e1', 'o1', 'a1', null], ['e2', 'o2', 'a2', null]], $cells($viewer), 'their admin');

        $authorization->_IsAdminFor = false;
        $this->assertSame([['e1', 'o1', 'a1', 's1'], ['e2', 'o2', 'a2', 's2']], $cells($this->admin), 'an application admin sees everything');
    }

    public function testAnApplicationAdminWithoutAdminRightsSeesOnlyWhatTheirOtherRolesAllow(): void
    {
        $this->fakePluginManager->authorizationPlugin = new FakeAuthorizationService();
        $resourceRepository = new FakeResourceRepository();
        $resourceRepository->_Resource = new FakeBookableResource(10);
        $this->attributeRepository->_CustomAttributes = [
            self::ViewableBy(id: 1, viewLevel: AttributeAccessLevel::Owner),
            self::ViewableBy(id: 2, viewLevel: AttributeAccessLevel::Admin),
        ];
        $admin = new FakeUserSession(isAdmin: true, userId: 1);
        $admin->AllowAdminPrivileges = false;
        $rows = [[ColumnNames::OWNER_USER_ID => 1, ColumnNames::RESOURCE_ID => 10, ColumnNames::ATTRIBUTE_LIST => '1=o!sep!2=a']];

        $report = new CustomReport(rows: $rows, attributeRepository: $this->attributeRepository, viewer: $admin, resourceRepository: $resourceRepository, userRepository: new FakeUserRepository());

        $this->assertSame('1=o', $report->GetData()->Rows()[0][ColumnNames::ATTRIBUTE_LIST]);
    }

    public function testAnAttributeForAGroupAppliesToItsMembers(): void
    {
        $this->fakePluginManager->authorizationPlugin = new FakeAuthorizationService();
        $resourceRepository = new FakeResourceRepository();
        $resourceRepository->_Resource = new FakeBookableResource(10);
        $userRepository = new FakeUserRepository();
        $userRepository->_GroupsByUserId[2] = [new UserGroup(groupId: 7, groupName: 'g')];
        $this->attributeRepository->_CustomAttributes = [CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 1,
            label: 'a1',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::Reservation,
            scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [7])]),
        ))];
        $rows = [
            [ColumnNames::OWNER_USER_ID => 2, ColumnNames::RESOURCE_ID => 10, ColumnNames::ATTRIBUTE_LIST => '1=member'],
            [ColumnNames::OWNER_USER_ID => 3, ColumnNames::RESOURCE_ID => 10, ColumnNames::ATTRIBUTE_LIST => '1=other'],
        ];

        $report = new CustomReport(rows: $rows, attributeRepository: $this->attributeRepository, viewer: new FakeUserSession(userId: 1), resourceRepository: $resourceRepository, userRepository: $userRepository);

        $this->assertSame(['1=member', ''], array_column(array: $report->GetData()->Rows(), column_key: ColumnNames::ATTRIBUTE_LIST));
    }

    public function testTheUserResourceAndResourceTypeColumnsAreCheckedForTheirOwnSubject(): void
    {
        $authorization = new class () extends FakeAuthorizationService {
            public int $isAdminForCalls = 0;
            public int $canEditForResourceCalls = 0;

            public function IsAdminFor(UserSession $userSession, $otherUserId)
            {
                $this->isAdminForCalls++;

                return parent::IsAdminFor($userSession, $otherUserId);
            }

            public function CanEditForResource(UserSession $userSession, IResource $resource)
            {
                $this->canEditForResourceCalls++;

                return $resource->GetId() == 10;
            }
        };
        $authorization->_IsAdminFor = true;
        $this->fakePluginManager->authorizationPlugin = $authorization;
        $resourceRepository = $this->createStub(IResourceRepository::class);
        $resourceRepository->method('LoadById')->willReturnCallback(static fn ($id): BookableResource => new FakeBookableResource($id));
        $this->attributeRepository->_CustomAttributes = [self::ViewableBy(id: 1, viewLevel: AttributeAccessLevel::Admin)];
        // an admin for the owner and for resource 10, and a resource admin
        $viewer = new FakeUserSession(userId: 5);
        $row = static fn (int $resourceId): array => [
            ColumnNames::OWNER_USER_ID => 1,
            ColumnNames::RESOURCE_ID => $resourceId,
            ColumnNames::USER_ATTRIBUTE_LIST => '1=u',
            ColumnNames::RESOURCE_ATTRIBUTE_LIST => '1=r',
            ColumnNames::RESOURCE_TYPE_ATTRIBUTE_LIST => '1=t',
        ];

        $report = new CustomReport(rows: [$row(resourceId: 10), $row(resourceId: 11)], attributeRepository: $this->attributeRepository, viewer: $viewer, resourceRepository: $resourceRepository, userRepository: new FakeUserRepository());

        $lists = array_map(
            callback: static fn (array $row): array => [$row[ColumnNames::USER_ATTRIBUTE_LIST], $row[ColumnNames::RESOURCE_ATTRIBUTE_LIST], $row[ColumnNames::RESOURCE_TYPE_ATTRIBUTE_LIST]],
            array: $report->GetData()->Rows(),
        );
        $this->assertSame([['1=u', '1=r', '1=t'], ['1=u', '', '1=t']], $lists);
        $this->assertSame(1, $authorization->isAdminForCalls, 'the user column is decided once per owner');
        $this->assertSame(2, $authorization->canEditForResourceCalls, 'the resource column once per resource');
    }

    private static function ViewableBy(int $id, AttributeAccessLevel $viewLevel): CustomAttribute
    {
        return CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: $id,
            label: "a$id",
            type: AttributeType::SingleLineText,
            category: AttributeCategory::Reservation,
            access: new AttributeAccess(viewLevel: $viewLevel, editLevel: AttributeAccessLevel::Admin),
        ));
    }

    public function testGetsColumns()
    {
        $rows = [[ColumnNames::ACCESSORY_NAME => 'an', ColumnNames::RESOURCE_NAME_ALIAS => 'rn', 'unknown' => 'unknown']];
        $report = new CustomReport($rows, $this->attributeRepository, $this->admin);

        $definition = new ReportDefinition($report, null);

        $headerKeys = $definition->GetColumnHeaders();

        $this->assertEquals(2, count($headerKeys));
    }

    public function testGetsColumnsWithCustomAttributes()
    {
        $rows = [[ColumnNames::ACCESSORY_NAME => 'an', 'unknown' => 'unknown', ColumnNames::ATTRIBUTE_LIST => '1=1!sep!2=!sep!3=']];
        $report = new CustomReport($rows, $this->attributeRepository, $this->admin);

        $definition = new ReportDefinition($report, null);

        $headerKeys = $definition->GetColumnHeaders();

        $this->assertEquals(3, count($headerKeys));
        $this->assertEquals('test attribute', $headerKeys['1attribute1']->Title());
        $this->assertEquals('test attribute2', $headerKeys['1attribute2']->Title());
    }

    public function testGetsColumnsWithUserCustomAttributes()
    {
        $rows = [[ColumnNames::ACCESSORY_NAME => 'an', 'unknown' => 'unknown', ColumnNames::USER_ATTRIBUTE_LIST => '1=1!sep!2=!sep!3=']];
        $report = new CustomReport($rows, $this->attributeRepository, $this->admin);

        $definition = new ReportDefinition($report, null);

        $headerKeys = $definition->GetColumnHeaders();

        $this->assertEquals(3, count($headerKeys));
        $this->assertEquals('test attribute', $headerKeys['2attribute1']->Title());
        $this->assertEquals('test attribute2', $headerKeys['2attribute2']->Title());
    }

    public function testGetsColumnsWithResourceCustomAttributes()
    {
        $rows = [[ColumnNames::ACCESSORY_NAME => 'an', 'unknown' => 'unknown', ColumnNames::RESOURCE_ATTRIBUTE_LIST => '1=1!sep!2=!sep!3=']];
        $report = new CustomReport($rows, $this->attributeRepository, $this->admin);

        $definition = new ReportDefinition($report, null);

        $headerKeys = $definition->GetColumnHeaders();

        $this->assertEquals(3, count($headerKeys));
        $this->assertEquals('test attribute', $headerKeys['4attribute1']->Title());
        $this->assertEquals('test attribute2', $headerKeys['4attribute2']->Title());
    }

    public function testGetsColumnsWithResourceTypeCustomAttributes()
    {
        $rows = [[ColumnNames::ACCESSORY_NAME => 'an', 'unknown' => 'unknown', ColumnNames::RESOURCE_TYPE_ATTRIBUTE_LIST => '1=1!sep!2=!sep!3=']];
        $report = new CustomReport($rows, $this->attributeRepository, $this->admin);

        $definition = new ReportDefinition($report, null);

        $headerKeys = $definition->GetColumnHeaders();

        $this->assertEquals(3, count($headerKeys));
        $this->assertEquals('test attribute', $headerKeys['5attribute1']->Title());
        $this->assertEquals('test attribute2', $headerKeys['5attribute2']->Title());
    }

    public function testOrdersAndFormatsData()
    {
        $timezone = 'America/Chicago';
        $date = '2012-02-14 08:12:31';
        $oneHourThirtyMinutes = TimeInterval::Parse('1h30m');
        $userId = 100;

        $rows = [[
            ColumnNames::RESERVATION_START => $date,
            ColumnNames::OWNER_FULL_NAME_ALIAS => 'un',
            ColumnNames::OWNER_USER_ID => $userId,
            ColumnNames::ACCESSORY_NAME => 'an',
            'unknown' => 'unknown',
            ColumnNames::TOTAL_TIME => $oneHourThirtyMinutes->TotalSeconds(),
            ColumnNames::ACCESSORY_ID => 1,
        ]];
        $report = new CustomReport($rows, $this->attributeRepository, $this->admin);

        $definition = new ReportDefinition($report, $timezone);

        /** @var ReportCell[] $row */
        $row = $definition->GetRow($rows[0]);

        $this->assertEquals(4, count($row));
        $this->assertEquals('an', $row[0]->Value());

        $format = Resources::GetInstance()->ShortDateTimeFormat();
        $systemFormat = Resources::GetInstance()->GeneralDateFormat();

        $this->assertEquals(Date::FromDatabase($date)->ToTimezone($timezone)->Format($format), $row[1]->Value());
        $this->assertEquals(Date::FromDatabase($date)->ToTimezone($timezone)->GetDate()->ToIso(), $row[1]->ChartValue());
        $this->assertEquals(ChartColumnType::Date, $row[1]->GetChartColumnType());
        $this->assertNull($row[1]->GetChartGroup());

        $this->assertEquals('un', $row[2]->Value());
        $this->assertEquals($userId, $row[2]->ChartValue());
        $this->assertEquals(ChartColumnType::Label, $row[2]->GetChartColumnType());
        $this->assertEmpty($row[2]->GetChartGroup());

        $this->assertEquals($oneHourThirtyMinutes->ToString(true), $row[3]->Value());
        $this->assertEquals($oneHourThirtyMinutes->TotalSeconds(), $row[3]->ChartValue());
        $this->assertEquals(ChartColumnType::Total, $row[3]->GetChartColumnType());
    }

    public function testGetChartTypeBasedOnReportData()
    {
        $timezone = 'UTC';
        $totalReport = new CustomReport([[ColumnNames::TOTAL => 1]], $this->attributeRepository, $this->admin);
        $timeReport = new CustomReport([[ColumnNames::TOTAL_TIME => 1]], $this->attributeRepository, $this->admin);
        $reservationReport = new CustomReport([[ColumnNames::RESERVATION_START => 1]], $this->attributeRepository, $this->admin);

        $totalDefinition = new ReportDefinition($totalReport, $timezone);
        $timeDefinition = new ReportDefinition($timeReport, $timezone);
        $reservationDefinition = new ReportDefinition($reservationReport, $timezone);

        $this->assertEquals(ChartType::Total, $totalDefinition->GetChartType());
        $this->assertEquals(ChartType::TotalTime, $timeDefinition->GetChartType());
        $this->assertEquals(ChartType::Date, $reservationDefinition->GetChartType());
    }

    public function testGetsRowDataForCustomAttributes()
    {
        $rows = [[
            ColumnNames::ACCESSORY_NAME => 'an',
            ColumnNames::ACCESSORY_ID => 1,
            ColumnNames::ATTRIBUTE_LIST => '1=1!sep!2=!sep!3=3']];

        $report = new CustomReport($rows, $this->attributeRepository, $this->admin);

        $definition = new ReportDefinition($report, null);

        /** @var ReportCell[] $row */
        $row = $definition->GetRow($rows[0]);

        $this->assertEquals(3, count($row));
        $this->assertEquals('an', $row[0]->Value());
        $this->assertEquals('1', $row[1]->Value());
        $this->assertEquals(null, $row[2]->Value(), 'there is no 3rd attribute in the fake');
    }

    public function testGetsRowDataForUserCustomAttributes()
    {
        $rows = [[
            ColumnNames::ACCESSORY_NAME => 'an',
            ColumnNames::ACCESSORY_ID => 1,
            ColumnNames::USER_ATTRIBUTE_LIST => '1=1!sep!2=!sep!3=3']];

        $report = new CustomReport($rows, $this->attributeRepository, $this->admin);

        $definition = new ReportDefinition($report, null);

        /** @var ReportCell[] $row */
        $row = $definition->GetRow($rows[0]);

        $this->assertEquals(3, count($row));
        $this->assertEquals('an', $row[0]->Value());
        $this->assertEquals('1', $row[1]->Value());
        $this->assertEquals(null, $row[2]->Value(), 'there is no 3rd attribute in the fake');
    }

    public function testGetsRowDataForResourceCustomAttributes()
    {
        $rows = [[
            ColumnNames::ACCESSORY_NAME => 'an',
            ColumnNames::ACCESSORY_ID => 1,
            ColumnNames::RESOURCE_ATTRIBUTE_LIST => '1=1!sep!2=!sep!3=3']];

        $report = new CustomReport($rows, $this->attributeRepository, $this->admin);

        $definition = new ReportDefinition($report, null);

        /** @var ReportCell[] $row */
        $row = $definition->GetRow($rows[0]);

        $this->assertEquals(3, count($row));
        $this->assertEquals('an', $row[0]->Value());
        $this->assertEquals('1', $row[1]->Value());
        $this->assertEquals(null, $row[2]->Value(), 'there is no 3rd attribute in the fake');
    }

    public function testGetsRowDataForResourceTypeCustomAttributes()
    {
        $rows = [[
            ColumnNames::ACCESSORY_NAME => 'an',
            ColumnNames::ACCESSORY_ID => 1,
            ColumnNames::RESOURCE_TYPE_ATTRIBUTE_LIST => '1=1!sep!2=!sep!3=3']];

        $report = new CustomReport($rows, $this->attributeRepository, $this->admin);

        $definition = new ReportDefinition($report, null);

        /** @var ReportCell[] $row */
        $row = $definition->GetRow($rows[0]);

        $this->assertEquals(3, count($row));
        $this->assertEquals('an', $row[0]->Value());
        $this->assertEquals('1', $row[1]->Value());
        $this->assertEquals(null, $row[2]->Value(), 'there is no 3rd attribute in the fake');
    }
}
