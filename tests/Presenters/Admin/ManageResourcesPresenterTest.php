<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/Admin/ManageResourcesPresenter.php');
require_once(ROOT_DIR . 'Pages/Admin/ManageResourcesPage.php');

use LibreBooking\Domain\Attribute\SubmittedAttributeValues;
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

class ManageResourcesPresenterTest extends TestBase
{
    private IManageResourcesPage&\PHPUnit\Framework\MockObject\MockObject $page;

    private IResourceRepository&\PHPUnit\Framework\MockObject\MockObject $resourceRepository;

    private ManageResourcesPresenter $presenter;

    private FakeAttributeService $attributeService;

    private ResourceFilterValues $filterValues;

    public function setUp(): void
    {
        parent::setup();

        $this->page = $this->createMock(IManageResourcesPage::class);
        $this->resourceRepository = $this->createMock(IResourceRepository::class);

        $scheduleRepository = $this->createMock(IScheduleRepository::class);
        $scheduleRepository->method('GetAll')->willReturn([]);
        $groupRepository = $this->createMock(IGroupViewRepository::class);
        $groupRepository->method('GetGroupsByRole')->willReturn([]);
        $this->attributeService = new FakeAttributeService();

        $this->page->method('GetPageNumber')->willReturn(3);
        $this->page->method('GetPageSize')->willReturn(20);
        $this->filterValues = new ResourceFilterValues();
        $this->page->method('GetFilterValues')->willReturn($this->filterValues);
        $this->resourceRepository->method('GetResourceTypes')->willReturn([]);
        $this->resourceRepository->method('GetStatusReasons')->willReturn([]);
        $this->resourceRepository->method('GetResourceGroups')->willReturn(new ResourceGroupTree());

        $this->presenter = new ManageResourcesPresenter(
            $this->page,
            $this->resourceRepository,
            $scheduleRepository,
            $this->createMock(IImageFactory::class),
            $groupRepository,
            $this->attributeService,
            $this->createMock(IReservationViewRepository::class)
        );
    }

    public function testAnInvalidImportedValueIsNotStoredAndIsReported(): void
    {
        $this->attributeService->_ByCategory[AttributeCategory::Resource->value] = [
            new CustomAttribute(
                id: 7,
                label: 'Colour',
                type: AttributeType::Select->value,
                category: AttributeCategory::Resource->value,
                regex: null,
                required: false,
                possibleValues: 'a,b',
                sortOrder: 0
            ),
        ];
        $importFile = new FakeUploadedFile();
        $importFile->Contents = "name,Colour\n" .
            ",a\n" .
            "r1,a\n" .
            'r2,c';
        $updated = [];

        $this->page->method('GetImportFile')->willReturn($importFile);
        $this->resourceRepository->method('Update')->willReturnCallback(function (BookableResource $resource) use (&$updated): void {
            $updated[$resource->GetName()] = $resource;
        });
        $this->page->expects($this->once())->method('SetImportResult')->with($this->callback(function (CsvImportResult $result): bool {
            $this->assertSame(2, $result->importCount);
            $this->assertSame([1], $result->skippedRows);
            $this->assertSame(['Invalid value for Colour in row 3'], $result->messages);

            return true;
        }));

        $this->presenter->ImportResource();

        $this->assertSame('a', $updated['r1']->GetAttributeValue(7));
        $this->assertNull($updated['r2']->GetAttributeValue(7));
    }

    public function testPageLoadRequestsCurrentPage(): void
    {
        $this->ExpectGetListPaging(expectedPageNumber: 3, expectedPageSize: 20);

        $this->presenter->PageLoad();
    }

    public function testExportResourcesLoadsAllResources(): void
    {
        $this->ExpectGetListPaging(expectedPageNumber: null, expectedPageSize: null);
        $this->page->expects($this->once())->method('ShowExportCsv');

        $this->presenter->ExportResources();
    }

    public function testTheListShowsEachResourceTheAttributesThatApplyToIt(): void
    {
        $everywhere = FakeAttributeService::ResourceAttribute(id: 1);
        $forResource1 = FakeAttributeService::ResourceAttribute(id: 2, resourceIds: [1]);
        // resource 1, or a resource of schedule 9
        $twoCases = CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 3,
            label: 'two cases',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::Resource,
            scope: new AttributeScope(cases: [
                new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [1])]),
                new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Schedule, ids: [9])]),
            ]),
        ));
        $this->attributeService->_ByCategory[AttributeCategory::Resource->value] = [$everywhere, $forResource1, $twoCases];
        $resources = [];
        foreach ([1 => 8, 2 => 9, 3 => 8] as $resourceId => $scheduleId) {
            $resources[] = $resource = new FakeBookableResource($resourceId);
            $resource->SetScheduleId($scheduleId);
        }
        $this->resourceRepository->method('GetList')->willReturn(new PageableData($resources));

        $this->page->expects($this->once())->method('BindAttributeList')->with(
            [$everywhere, $forResource1, $twoCases],
            [
                1 => [1 => ['definition' => $everywhere, 'value' => null], 2 => ['definition' => $forResource1, 'value' => null], 3 => ['definition' => $twoCases, 'value' => null]],
                2 => [1 => ['definition' => $everywhere, 'value' => null], 3 => ['definition' => $twoCases, 'value' => null]],
                3 => [1 => ['definition' => $everywhere, 'value' => null]],
            ]
        );
        $this->page->expects($this->once())->method('BindAttributeFilters')->with(
            [['definition' => $everywhere, 'value' => null], ['definition' => $forResource1, 'value' => null], ['definition' => $twoCases, 'value' => null]],
            [['definition' => $everywhere, 'value' => null], ['definition' => $twoCases, 'value' => null]]
        );

        $this->presenter->PageLoad();
    }

    public function testTheBulkEditorDoesNotTakeTheFilterValues(): void
    {
        $building = FakeAttributeService::ResourceAttribute(id: 1);
        $this->attributeService->_ByCategory[AttributeCategory::Resource->value] = [$building];
        $this->resourceRepository->method('GetList')->willReturn(new PageableData([]));
        $this->filterValues->SetAttributes(values: [1 => 'North']);

        $this->page->expects($this->once())->method('BindAttributeFilters')->with(
            [['definition' => $building, 'value' => 'North']],
            [['definition' => $building, 'value' => null]]
        );

        $this->presenter->PageLoad();
    }

    public function testTheListShowsOnlyTheValuesTheViewerMaySee(): void
    {
        $everyone = FakeAttributeService::ResourceAttribute(id: 1);
        $adminOnly = CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 2,
            label: 'admin only',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::Resource,
            access: new AttributeAccess(viewLevel: AttributeAccessLevel::Admin, editLevel: AttributeAccessLevel::Admin),
        ));
        $this->attributeService->_ByCategory[AttributeCategory::Resource->value] = [$everyone, $adminOnly];
        $resource = new FakeBookableResource(5);
        $resource->ChangeAttributeValues(values: AttributeValues::fromArray(values: [1 => 'open', 2 => 'secret']));
        $this->resourceRepository->method('GetList')->willReturn(new PageableData([$resource]));
        $authorization = new FakeAuthorizationService();
        $this->fakePluginManager->authorizationPlugin = $authorization;
        $bound = new stdClass();
        $this->page->method('BindAttributeList')->willReturnCallback(
            static function (array $attributeList, array $attributesByResource) use ($bound): void {
                $bound->values = array_column(array: $attributesByResource[5], column_key: 'value');
            }
        );

        $this->presenter->PageLoad();
        $this->assertSame(['open'], $bound->values, 'may not edit the resource');

        $authorization->_CanEditForResource = true;
        $this->presenter->PageLoad();
        $this->assertSame(['open', 'secret'], $bound->values, 'may edit the resource');
    }

    public function testAdminLevelFiltersAreOfferedOnlyToWhoMayEditResources(): void
    {
        $everyone = FakeAttributeService::ResourceAttribute(id: 1);
        $adminOnly = CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 2,
            label: 'admin only',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::Resource,
            access: new AttributeAccess(viewLevel: AttributeAccessLevel::Admin, editLevel: AttributeAccessLevel::Admin),
        ));
        $this->attributeService->_ByCategory[AttributeCategory::Resource->value] = [$everyone, $adminOnly];
        $this->resourceRepository->method('GetList')->willReturn(new PageableData([]));
        $offered = new stdClass();
        $this->page->method('BindAttributeFilters')->willReturnCallback(
            static function (array $attributeFilters) use ($offered): void {
                $offered->ids = array_map(callback: static fn (array $filter): int => $filter['definition']->Id(), array: $attributeFilters);
            }
        );
        $viewer = new FakeUserSession();
        $this->fakeServer->SetUserSession($viewer);

        $viewer->IsResourceAdmin = false;
        $viewer->IsGroupAdmin = true;
        $this->presenter->PageLoad();
        $this->assertSame([1], $offered->ids, 'a group admin');

        $viewer->IsScheduleAdmin = true;
        $this->presenter->PageLoad();
        $this->assertSame([1, 2], $offered->ids, 'a schedule admin');
    }

    private function ExpectGetListPaging(?int $expectedPageNumber, ?int $expectedPageSize): void
    {
        $this->resourceRepository->expects($this->once())
            ->method('GetList')
            ->with($this->identicalTo($expectedPageNumber), $this->identicalTo($expectedPageSize))
            ->willReturn(new PageableData([]));
    }

    public function testBulkUpdateLeavesDropdownFieldsUnchangedForMinusOne(): void
    {
        $resource = $this->CreateResourceForBulkUpdate();
        $this->ConfigureBulkUpdate(resource: $resource, dropdownValue: -1);

        $this->presenter->BulkUpdate();

        $this->assertSame(5, $resource->GetScheduleId());
        $this->assertSame(7, $resource->GetResourceTypeId());
        $this->assertSame(9, $resource->GetAdminGroupId());
        $this->assertSame(ResourceStatus::AVAILABLE, $resource->GetStatusId());
    }

    public function testBulkUpdateChangesDropdownFieldsAndKeepsDecimalCredits(): void
    {
        $resource = $this->CreateResourceForBulkUpdate();
        $this->ConfigureBulkUpdate(resource: $resource, dropdownValue: 2);
        $this->page->method('GetCredits')->willReturn(1.5);

        $this->presenter->BulkUpdate();

        $this->assertSame(2, $resource->GetScheduleId());
        $this->assertSame(2, $resource->GetResourceTypeId());
        $this->assertSame(2, $resource->GetAdminGroupId());
        $this->assertSame(2, $resource->GetStatusId());
        $this->assertSame(1.5, $resource->GetCreditsPerSlot());
    }

    public function testBulkUpdateAppliesExplicitZeroCredits(): void
    {
        $resource = $this->CreateResourceForBulkUpdate();
        $this->ConfigureBulkUpdate(resource: $resource, dropdownValue: -1);
        $this->page->method('GetCredits')->willReturn(0.0);
        $this->page->method('GetPeakCredits')->willReturn(0.0);

        $this->presenter->BulkUpdate();

        $this->assertEquals(0, $resource->GetCreditsPerSlot());
        $this->assertEquals(0, $resource->GetPeakCreditsPerSlot());
    }

    public function testBulkUpdateLeavesCreditsUnchangedWhenBlank(): void
    {
        $resource = $this->CreateResourceForBulkUpdate();
        $this->ConfigureBulkUpdate(resource: $resource, dropdownValue: -1);
        $this->page->method('GetCredits')->willReturn(null);
        $this->page->method('GetPeakCredits')->willReturn(null);

        $this->presenter->BulkUpdate();

        $this->assertEquals(3, $resource->GetCreditsPerSlot());
        $this->assertEquals(4, $resource->GetPeakCreditsPerSlot());
    }

    private function CreateResourceForBulkUpdate(): BookableResource
    {
        $resource = BookableResource::CreateNew('Room', 5);
        $resource->SetResourceTypeId(7);
        $resource->SetAdminGroupId(9);
        $resource->ChangeStatus(ResourceStatus::AVAILABLE);
        $resource->SetCreditsPerSlot(3);
        $resource->SetPeakCreditsPerSlot(4);

        return $resource;
    }

    public function testBulkUpdateTurnsYesNoFieldsOn(): void
    {
        $resource = $this->CreateResourceForBulkUpdate();
        $this->ConfigureBulkUpdate(resource: $resource, dropdownValue: -1, yesNoValue: 1);

        $this->presenter->BulkUpdate();

        $this->assertTrue($resource->GetAllowMultiday());
        $this->assertSame(1, $resource->GetRequiresApproval());
        $this->assertSame(1, $resource->GetAutoAssign());
        $this->assertTrue($resource->IsCheckInEnabled());
    }

    public function testBulkUpdateTurnsYesNoFieldsOff(): void
    {
        $resource = $this->CreateResourceForBulkUpdate();
        $resource->SetAllowMultiday(value: true);
        $resource->SetRequiresApproval(value: true);
        $resource->SetAutoAssign(value: true);
        $resource->SetCheckin(enabled: true, autoReleaseMinutes: null);
        $this->ConfigureBulkUpdate(resource: $resource, dropdownValue: -1, yesNoValue: 0);

        $this->presenter->BulkUpdate();

        $this->assertFalse($resource->GetAllowMultiday());
        $this->assertSame(0, $resource->GetRequiresApproval());
        $this->assertSame(0, $resource->GetAutoAssign());
        $this->assertFalse($resource->IsCheckInEnabled());
    }

    public function testChangesAttribute(): void
    {
        $authorization = new FakeAuthorizationService();
        $authorization->_CanEditForResource = true;
        $this->fakePluginManager->authorizationPlugin = $authorization;
        $resourceId = 7;
        $this->attributeService->_ByCategory[AttributeCategory::Resource->value] = [
            FakeAttributeService::ResourceAttribute(id: 5),
            FakeAttributeService::ResourceAttribute(id: 6),
        ];
        $resource = new FakeBookableResource($resourceId);
        $resource->WithAttributeValues(values: AttributeValues::fromArray(values: [5 => 'old', 6 => 'other']));

        $this->page->method('GetResourceId')->willReturn($resourceId);
        $this->page->method('GetName')->willReturn(FormKeys::ATTRIBUTE_PREFIX . '5');
        $this->page->method('GetValue')->willReturn('value');

        $this->resourceRepository->expects($this->once())
            ->method('LoadById')
            ->with($this->equalTo($resourceId))
            ->willReturn($resource);
        $this->resourceRepository->expects($this->once())
            ->method('Update')
            ->with($this->identicalTo($resource));

        $this->presenter->ChangeAttribute();

        $this->assertSame('value', $resource->GetAttributeValue(5));
        $this->assertSame('other', $resource->GetAttributeValue(6));
    }

    public function testTheInlineEditorChangesNothingForWhoMayNotEditTheResource(): void
    {
        $this->fakePluginManager->authorizationPlugin = new FakeAuthorizationService();
        $this->attributeService->_ByCategory[AttributeCategory::Resource->value] = [FakeAttributeService::ResourceAttribute(id: 5)];
        $resource = new FakeBookableResource(7);
        $resource->WithAttributeValues(values: AttributeValues::fromArray(values: [5 => 'old']));
        $this->page->method('GetResourceId')->willReturn(7);
        $this->page->method('GetName')->willReturn(FormKeys::ATTRIBUTE_PREFIX . '5');
        $this->page->method('GetValue')->willReturn('value');
        $this->resourceRepository->method('LoadById')->willReturn($resource);

        $this->presenter->ChangeAttribute();

        $this->assertSame('old', $resource->GetAttributeValue(5));
    }

    public function testBulkUpdateSkipsAResourceOutsideTheScope(): void
    {
        $this->attributeService->_ByCategory[AttributeCategory::Resource->value] = [FakeAttributeService::ResourceAttribute(id: 7, resourceIds: [1])];
        $inside = new FakeBookableResource(1);
        $outside = new FakeBookableResource(2);
        $this->ConfigureBulkUpdateOfResources(resources: [$inside, $outside], attributeValues: [7 => 'x']);

        $this->presenter->BulkUpdate();

        $this->assertSame('x', $inside->GetAttributeValue(7));
        $this->assertNull($outside->GetAttributeValue(7));
    }

    public function testBulkUpdateStoresZero(): void
    {
        $this->attributeService->_ByCategory[AttributeCategory::Resource->value] = [FakeAttributeService::ResourceAttribute(id: 7)];
        $resource = new FakeBookableResource(1);
        $this->ConfigureBulkUpdateOfResources(resources: [$resource], attributeValues: [7 => '0']);

        $this->presenter->BulkUpdate();

        $this->assertSame('0', $resource->GetAttributeValue(7));
    }

    public function testBulkUpdateLeavesBlankFieldsUnchanged(): void
    {
        $this->attributeService->_ByCategory[AttributeCategory::Resource->value] = [
            FakeAttributeService::ResourceAttribute(id: 7),
            FakeAttributeService::ResourceAttribute(id: 8),
        ];
        $resource = new FakeBookableResource(1);
        $resource->WithAttributeValues(values: AttributeValues::fromArray(values: [7 => 'kept']));
        $this->ConfigureBulkUpdateOfResources(resources: [$resource], attributeValues: [7 => '', 8 => 'set']);

        $this->presenter->BulkUpdate();

        $this->assertSame('kept', $resource->GetAttributeValue(7));
        $this->assertSame('set', $resource->GetAttributeValue(8));
    }

    public function testImportStoresZero(): void
    {
        $this->attributeService->_ByCategory[AttributeCategory::Resource->value] = [FakeAttributeService::ResourceAttribute(id: 7)];
        $importFile = new FakeUploadedFile();
        $importFile->Contents = "name,attribute 7\nr1,0";
        $updated = [];
        $this->page->method('GetImportFile')->willReturn($importFile);
        $this->resourceRepository->method('Update')->willReturnCallback(function (BookableResource $resource) use (&$updated): void {
            $updated[$resource->GetName()] = $resource;
        });

        $this->presenter->ImportResource();

        $this->assertSame('0', $updated['r1']->GetAttributeValue(7));
    }

    /**
     * @param BookableResource[] $resources
     * @param array<int, string> $attributeValues the posted attribute values
     */
    private function ConfigureBulkUpdateOfResources(array $resources, array $attributeValues): void
    {
        $this->page->method('GetBulkUpdateResourceIds')->willReturn(array_map(callback: static fn (BookableResource $resource): int => $resource->GetId(), array: $resources));
        $this->page->method('GetAttributeValues')->willReturn(SubmittedAttributeValues::fromArray(values: $attributeValues));
        foreach (['GetScheduleId', 'GetResourceTypeId', 'GetAdminGroupId', 'GetStatusId', 'GetBulkAllowMultiday', 'GetBulkRequiresApproval', 'GetBulkAutoAssign', 'GetBulkEnableCheckin', 'GetBulkAllowConcurrentReservations'] as $method) {
            $this->page->method($method)->willReturn(-1);
        }
        $this->page->method('GetAllowSubscriptions')->willReturn('-1');
        $this->resourceRepository->method('LoadById')->willReturnCallback(static function (int $id) use ($resources): BookableResource {
            foreach ($resources as $resource) {
                if ($resource->GetId() === $id) {
                    return $resource;
                }
            }

            return BookableResource::Null();
        });
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function missingAttributeNameProvider(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'prefix only' => [FormKeys::ATTRIBUTE_PREFIX],
            'no prefix' => ['foo'],
            'submitted as name[]' => [[FormKeys::ATTRIBUTE_PREFIX . '5']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('missingAttributeNameProvider')]
    public function testDoesNotChangeAttributeWithoutAttributeName(mixed $attributeName): void
    {
        $this->page->method('GetResourceId')->willReturn(7);
        $this->page->method('GetName')->willReturn($attributeName);
        $this->page->method('GetValue')->willReturn('value');

        $this->resourceRepository->expects($this->never())->method('Update');

        $this->presenter->ChangeAttribute();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('missingAttributeNameProvider')]
    public function testAttributeChangeWithoutAttributeNameFailsValidation(mixed $attributeName): void
    {
        $this->page->method('GetAction')->willReturn(ManageResourcesActions::ActionChangeAttribute);
        $this->page->method('GetResourceId')->willReturn(7);
        $this->page->method('GetName')->willReturn($attributeName);
        $this->page->method('GetValue')->willReturn('value');

        $validator = null;
        $this->page->expects($this->once())
            ->method('RegisterValidator')
            ->willReturnCallback(function ($validatorId, $registered) use (&$validator) {
                $validator = $registered;
            });
        $this->page->method('IsValid')->willReturn(false);

        $this->resourceRepository->expects($this->never())->method('Update');

        $this->presenter->ProcessAction();

        $this->assertInstanceOf(AttributeValidatorInline::class, $validator);
        $validator->Validate();
        $this->assertFalse($validator->IsValid());
        $this->assertSame(['CustomAttributeInvalidAttribute'], $validator->Messages());
    }

    public function testBulkEditChecksEachResourceWithItsTypeAndNewSchedule(): void
    {
        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [
            FakeAttributeService::ResourceSelectLimitedTo(id: 1, dimension: ScopeDimension::Schedule, entityId: 4),
            FakeAttributeService::ResourceSelectLimitedTo(id: 2, dimension: ScopeDimension::ResourceType, entityId: 2),
        ];
        $presenter = new ManageResourcesPresenter(
            $this->page,
            $this->resourceRepository,
            $this->createMock(IScheduleRepository::class),
            $this->createMock(IImageFactory::class),
            $this->createMock(IGroupViewRepository::class),
            new AttributeService($attributeRepository),
            $this->createMock(IReservationViewRepository::class)
        );
        $resource = BookableResource::CreateNew(resourceName: 'room', scheduleId: 3);
        $resource->SetResourceId(1);
        $resource->SetResourceTypeId(2);
        $this->page->method('GetAction')->willReturn(ManageResourcesActions::ActionBulkUpdate);
        $this->page->method('GetBulkUpdateResourceIds')->willReturn([1]);
        $this->page->method('GetScheduleId')->willReturn(4);
        $this->page->method('GetResourceTypeId')->willReturn(-1);
        $this->page->method('GetAttributeValues')->willReturn(SubmittedAttributeValues::fromArray(values: [1 => 'c', 2 => 'c']));
        $this->resourceRepository->method('LoadById')->willReturn($resource);
        $validator = null;
        $this->page->method('RegisterValidator')->willReturnCallback(function ($validatorId, $registered) use (&$validator) {
            $validator = $registered;
        });
        $this->page->method('IsValid')->willReturn(false);

        $presenter->ProcessAction();
        $validator->Validate();

        $this->assertCount(2, $validator->Messages());
        $this->assertSame(3, $resource->GetScheduleId(), 'the check leaves the loaded resource unchanged');
    }

    /**
     * @param int $dropdownValue value for the schedule, resource type, admin group and status dropdowns
     * @param int $yesNoValue value for the multi-day, approval, auto-assign and check-in dropdowns
     * @param array<int, string> $attributeValues the posted attribute values
     */
    private function ConfigureBulkUpdate(BookableResource $resource, int $dropdownValue, int $yesNoValue = -1, array $attributeValues = []): void
    {
        $this->page->method('GetBulkUpdateResourceIds')->willReturn([1]);
        $this->page->method('GetAttributeValues')->willReturn(SubmittedAttributeValues::fromArray(values: $attributeValues));
        foreach (['GetScheduleId', 'GetResourceTypeId', 'GetAdminGroupId', 'GetStatusId'] as $method) {
            $this->page->method($method)->willReturn($dropdownValue);
        }
        foreach (['GetBulkAllowMultiday', 'GetBulkRequiresApproval', 'GetBulkAutoAssign', 'GetBulkEnableCheckin'] as $method) {
            $this->page->method($method)->willReturn($yesNoValue);
        }
        $this->page->method('GetBulkAllowConcurrentReservations')->willReturn(-1);
        $this->page->method('GetAllowSubscriptions')->willReturn('-1');
        $this->resourceRepository->method('LoadById')->willReturn($resource);
        $this->resourceRepository->expects($this->once())->method('Update')->with($this->identicalTo($resource));
    }
}
