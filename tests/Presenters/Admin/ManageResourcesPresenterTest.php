<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/Admin/ManageResourcesPresenter.php');
require_once(ROOT_DIR . 'Pages/Admin/ManageResourcesPage.php');

class ManageResourcesPresenterTest extends TestBase
{
    private IManageResourcesPage&\PHPUnit\Framework\MockObject\Stub $page;

    private IResourceRepository&\PHPUnit\Framework\MockObject\MockObject $resourceRepository;

    private ManageResourcesPresenter $presenter;

    public function setUp(): void
    {
        parent::setup();

        $this->page = $this->createStub(IManageResourcesPage::class);
        $this->resourceRepository = $this->createMock(IResourceRepository::class);

        $this->resourceRepository->method('GetResourceTypes')->willReturn([]);
        $this->resourceRepository->method('GetStatusReasons')->willReturn([]);
        $this->resourceRepository->method('GetResourceGroups')->willReturn(new ResourceGroupTree());

        $this->presenter = $this->CreatePresenter($this->page);
    }

    private function CreatePresenter(
        IManageResourcesPage&\PHPUnit\Framework\MockObject\Stub $page,
    ): ManageResourcesPresenter {
        $scheduleRepository = $this->createStub(IScheduleRepository::class);
        $scheduleRepository->method('GetAll')->willReturn([]);
        $groupRepository = $this->createStub(IGroupViewRepository::class);
        $groupRepository->method('GetGroupsByRole')->willReturn([]);
        $attributeService = $this->createStub(IAttributeService::class);
        $attributeService->method('GetByCategory')->willReturn([]);

        $page->method('GetPageNumber')->willReturn(3);
        $page->method('GetPageSize')->willReturn(20);
        $page->method('GetFilterValues')->willReturn(new ResourceFilterValues());

        return new ManageResourcesPresenter(
            page: $page,
            resourceRepository: $this->resourceRepository,
            scheduleRepository: $scheduleRepository,
            imageFactory: $this->createStub(IImageFactory::class),
            groupRepository: $groupRepository,
            attributeService: $attributeService,
            reservationViewRepository: $this->createStub(IReservationViewRepository::class),
        );
    }

    public function testPageLoadRequestsCurrentPage(): void
    {
        $this->ExpectGetListPaging(expectedPageNumber: 3, expectedPageSize: 20);

        $this->presenter->PageLoad();
    }

    public function testExportResourcesLoadsAllResources(): void
    {
        $this->ExpectGetListPaging(expectedPageNumber: null, expectedPageSize: null);
        $page = $this->createMock(IManageResourcesPage::class);
        $page->expects($this->once())->method('ShowExportCsv');

        $this->CreatePresenter($page)->ExportResources();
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
        $resourceId = 7;
        $resource = new FakeBookableResource($resourceId);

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

        $this->assertSame('value', $resource->GetAttributeValue('5'));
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
        $page = $this->createMock(IManageResourcesPage::class);
        $page->method('GetAction')->willReturn(ManageResourcesActions::ActionChangeAttribute);
        $page->method('GetResourceId')->willReturn(7);
        $page->method('GetName')->willReturn($attributeName);
        $page->method('GetValue')->willReturn('value');

        $validator = null;
        $page->expects($this->once())
            ->method('RegisterValidator')
            ->willReturnCallback(function ($validatorId, $registered) use (&$validator) {
                $validator = $registered;
            });
        $page->method('IsValid')->willReturn(false);

        $this->resourceRepository->expects($this->never())->method('Update');

        $this->CreatePresenter($page)->ProcessAction();

        $this->assertInstanceOf(AttributeValidatorInline::class, $validator);
        $validator->Validate();
        $this->assertFalse($validator->IsValid());
        $this->assertSame(['CustomAttributeInvalidAttribute'], $validator->Messages());
    }

    /**
     * @param int $dropdownValue value for the schedule, resource type, admin group and status dropdowns
     * @param int $yesNoValue value for the multi-day, approval, auto-assign and check-in dropdowns
     */
    private function ConfigureBulkUpdate(BookableResource $resource, int $dropdownValue, int $yesNoValue = -1): void
    {
        $this->page->method('GetBulkUpdateResourceIds')->willReturn([1]);
        $this->page->method('GetAttributes')->willReturn([]);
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
