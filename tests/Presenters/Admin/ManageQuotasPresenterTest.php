<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Admin/ManageQuotasPage.php');

class ManageQuotasPresenterTest extends TestBase
{
    /**
     * @var IManageQuotasPage|PHPUnit\Framework\MockObject\MockObject
     */
    private $page;

    /**
     * @var ManageQuotasPresenter
     */
    private $presenter;

    public IResourceRepository&\PHPUnit\Framework\MockObject\Stub $resourceRepository;

    public IGroupViewRepository&\PHPUnit\Framework\MockObject\Stub $groupRepository;

    public IScheduleRepository&\PHPUnit\Framework\MockObject\Stub $scheduleRepository;

    /**
     * @var QuotaRepository|PHPUnit\Framework\MockObject\MockObject
     */
    public $quotaRepository;

    public function setUp(): void
    {
        parent::setup();

        $this->page = $this->createMock('IManageQuotasPage');
        $this->resourceRepository = $this->createStub('IResourceRepository');
        $this->groupRepository = $this->createStub('IGroupViewRepository');
        $this->scheduleRepository = $this->createStub('IScheduleRepository');
        $this->quotaRepository = $this->createMock('QuotaRepository');

        $this->presenter = $this->CreatePresenter();
    }

    public function teardown(): void
    {
        parent::teardown();
    }

    private function CreatePresenter(
        ?IResourceRepository $resourceRepository = null,
        ?IGroupViewRepository $groupRepository = null,
        ?IScheduleRepository $scheduleRepository = null,
    ): ManageQuotasPresenter {
        return new ManageQuotasPresenter(
            page: $this->page,
            resourceRepository: $resourceRepository ?? $this->resourceRepository,
            groupRepository: $groupRepository ?? $this->groupRepository,
            scheduleRepository: $scheduleRepository ?? $this->scheduleRepository,
            quotaRepository: $this->quotaRepository,
        );
    }

    public function testWhenInitializing()
    {
        $groups = [];
        $bookableResources = [];
        $schedules = [];

        $groupResult = new PageableData($groups);

        $quotaList = [];

        $resourceRepository = $this->createMock('IResourceRepository');
        $resourceRepository->expects($this->once())
                           ->method('GetResourceList')
                           ->willReturn($bookableResources);

        $this->page->expects($this->once())
                   ->method('BindResources')
                   ->with($this->equalTo($bookableResources));

        $groupRepository = $this->createMock('IGroupViewRepository');
        $groupRepository->expects($this->once())
                        ->method('GetList')
                        ->willReturn($groupResult);

        $this->page->expects($this->once())
                   ->method('BindGroups')
                   ->with($this->equalTo($groups));

        $scheduleRepository = $this->createMock('IScheduleRepository');
        $scheduleRepository->expects($this->once())
                           ->method('GetAll')
                           ->willReturn($schedules);

        $this->page->expects($this->once())
                   ->method('BindSchedules')
                   ->with($this->equalTo($schedules));

        $this->quotaRepository->expects($this->once())
                              ->method('GetAll')
                              ->willReturn($quotaList);

        $presenter = $this->CreatePresenter(
            resourceRepository: $resourceRepository,
            groupRepository: $groupRepository,
            scheduleRepository: $scheduleRepository,
        );
        $presenter->PageLoad();
    }

    public function testWhenAdding()
    {
        $duration = QuotaDuration::Day;
        $limit = 2.0;
        $unit = QuotaUnit::Hours;
        $resourceId = 987;
        $groupId = 8287;
        $scheduleId = 400;
        $enforcedStartTime = '10:00am';
        $enforcedEndTime = '4:30pm';
        $enforcedDays = [1, 3, 5];
        $scope = QuotaScope::ExcludeCompleted;

        $this->page->expects($this->atLeastOnce())
                   ->method('GetDuration')
                   ->willReturn($duration);

        $this->page->expects($this->atLeastOnce())
                   ->method('GetLimit')
                   ->willReturn($limit);

        $this->page->expects($this->atLeastOnce())
                   ->method('GetUnit')
                   ->willReturn($unit);

        $this->page->expects($this->atLeastOnce())
                   ->method('GetResourceId')
                   ->willReturn($resourceId);

        $this->page->expects($this->atLeastOnce())
                   ->method('GetGroupId')
                   ->willReturn($groupId);

        $this->page->expects($this->atLeastOnce())
                   ->method('GetScheduleId')
                   ->willReturn($scheduleId);

        $this->page->expects($this->atLeastOnce())
                   ->method('GetEnforcedAllDay')
                   ->willReturn(false);

        $this->page->expects($this->atLeastOnce())
                   ->method('GetEnforcedStartTime')
                   ->willReturn($enforcedStartTime);

        $this->page->expects($this->atLeastOnce())
                   ->method('GetEnforcedEndTime')
                   ->willReturn($enforcedEndTime);

        $this->page->expects($this->atLeastOnce())
                   ->method('GetEnforcedEveryDay')
                   ->willReturn(false);

        $this->page->expects($this->atLeastOnce())
                   ->method('GetEnforcedDays')
                   ->willReturn($enforcedDays);

        $this->page->expects($this->atLeastOnce())
                        ->method('GetScope')
                        ->willReturn($scope);

        $expectedQuota = Quota::Create($duration, $limit, $unit, $resourceId, $groupId, $scheduleId, $enforcedStartTime, $enforcedEndTime, $enforcedDays, $scope);

        $this->quotaRepository->expects($this->once())
                              ->method('Add')
                              ->with($this->equalTo($expectedQuota));

        $this->presenter->AddQuota();
    }
}
