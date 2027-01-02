<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'WebServices/ResourcesWebService.php');

class ResourcesWebServiceTest extends TestBase
{
    /**
     * @var FakeRestServer
     */
    private $server;

    private IResourceRepository&\PHPUnit\Framework\MockObject\Stub $repository;

    private IReservationViewRepository&\PHPUnit\Framework\MockObject\Stub $reservationRepository;

    private IAttributeService&\PHPUnit\Framework\MockObject\Stub $attributeService;

    private IScheduleRepository&\PHPUnit\Framework\MockObject\Stub $scheduleRepository;

    /**
     * @var ResourcesWebService
     */
    private $service;

    public function setUp(): void
    {
        parent::setup();

        $this->server = new FakeRestServer();
        $this->repository = $this->createStub('IResourceRepository');
        $this->reservationRepository = $this->createStub('IReservationViewRepository');
        $this->attributeService = $this->createStub('IAttributeService');
        $this->scheduleRepository = $this->createStub('IScheduleRepository');

        $this->service = $this->createService();
    }

    private function createService(
        ?IResourceRepository $repository = null,
        ?IAttributeService $attributeService = null,
        ?IReservationViewRepository $reservationRepository = null,
        ?IScheduleRepository $scheduleRepository = null
    ): ResourcesWebService {
        return new ResourcesWebService(
            server: $this->server,
            resourceRepository: $repository ?? $this->repository,
            attributeService: $attributeService ?? $this->attributeService,
            reservationRepository: $reservationRepository ?? $this->reservationRepository,
            scheduleRepository: $scheduleRepository ?? $this->scheduleRepository
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('adminGroupIds')]
    public function testGetsResourceById(int|string|null $adminGroupId, ?int $expectedAdminGroupId)
    {
        $repository = $this->createMock(IResourceRepository::class);
        $attributeService = $this->createMock(IAttributeService::class);
        $service = $this->createService(repository: $repository, attributeService: $attributeService);

        $resourceId = 8282;
        $resource = new FakeBookableResource($resourceId);
        $resource->SetBufferTime(3600);
        $resource->SetAdminGroupId($adminGroupId);

        $attributes = new AttributeList();

        $repository->expects($this->once())
                         ->method('LoadById')
                         ->with($this->equalTo($resourceId))
                         ->willReturn($resource);

        $repository->expects($this->once())
                         ->method('GetUserResourceIdList')
                         ->willReturn([$resourceId]);

        $attributeService->expects($this->once())
                               ->method('GetAttributes')
                               ->with(
                                   $this->equalTo(CustomAttributeCategory::RESOURCE),
                                   $this->equalTo([$resourceId])
                               )
                               ->willReturn($attributes);

        $service->GetResource($resourceId);

        $this->assertEquals(new ResourceResponse($this->server, $resource, $attributes), $this->server->_LastResponse);
        $response = json_decode(json_encode($this->server->_LastResponse), true);
        $this->assertArrayHasKey('adminGroupId', $response);
        $this->assertSame($expectedAdminGroupId, $response['adminGroupId']);
    }

    public static function adminGroupIds(): array
    {
        return [
            'assigned group' => [42, 42],
            'database string ID' => ['42', 42],
            'unassigned' => [null, null],
        ];
    }

    public function testWhenNotFound()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $service = $this->createService(repository: $repository);

        $resourceId = 8282;
        $repository->expects($this->once())
                         ->method('LoadById')
                         ->with($this->equalTo($resourceId))
                         ->willReturn(BookableResource::Null());

        $repository->expects($this->once())
                         ->method('GetUserResourceIdList')
                         ->willReturn([$resourceId]);

        $service->GetResource($resourceId);

        $this->assertEquals(RestResponse::NotFound(), $this->server->_LastResponse);
    }

    public function testGetsResourceList()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $attributeService = $this->createMock(IAttributeService::class);
        $service = $this->createService(repository: $repository, attributeService: $attributeService);

        $resourceId = 123;
        $assignedResource = new FakeBookableResource($resourceId);
        $assignedResource->SetAdminGroupId(42);
        $unassignedResourceId = 456;
        $resources = [$assignedResource, new FakeBookableResource($unassignedResourceId)];
        $attributes = new AttributeList();

        $repository->expects($this->once())
                         ->method('GetUserResourceList')
                         ->willReturn($resources);

        $attributeService->expects($this->once())
                               ->method('GetAttributes')
                               ->with(
                                   $this->equalTo(CustomAttributeCategory::RESOURCE),
                                   $this->equalTo([$resourceId, $unassignedResourceId])
                               )
                               ->willReturn($attributes);

        $service->GetAll();

        $response = $this->server->_LastResponse;
        $this->assertInstanceOf(ResourcesResponse::class, $response);
        $this->assertSame(42, $response->resources[0]->adminGroupId);
        $this->assertNull($response->resources[1]->adminGroupId);

        $this->assertEquals(
            new ResourcesResponse($this->server, $resources, $attributes),
            $this->server->_LastResponse
        );
    }

    public function testFiltersResourceListByScheduleId()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $attributeService = $this->createMock(IAttributeService::class);
        $scheduleRepository = $this->createMock(IScheduleRepository::class);
        $service = $this->createService(
            repository: $repository,
            attributeService: $attributeService,
            scheduleRepository: $scheduleRepository
        );

        $scheduleId = 5;
        $matchingResourceId = 123;
        $otherResourceId = 456;

        $matchingResource = new FakeBookableResource($matchingResourceId);
        $matchingResource->SetScheduleId($scheduleId);

        $otherResource = new FakeBookableResource($otherResourceId);
        $otherResource->SetScheduleId(99);

        $this->server->SetQueryString(WebServiceQueryStringKeys::SCHEDULE_ID, $scheduleId);

        $scheduleRepository->expects($this->once())
                                 ->method('LoadById')
                                 ->with($scheduleId)
                                 ->willReturn(new Schedule(id: $scheduleId, name: null, isDefault: false, weekdayStart: null, daysVisible: null));

        $repository->expects($this->once())
                         ->method('GetUserResourceList')
                         ->willReturn([$matchingResource, $otherResource]);

        $attributes = new AttributeList();
        $attributeService->expects($this->once())
                               ->method('GetAttributes')
                               ->with(
                                   $this->equalTo(CustomAttributeCategory::RESOURCE),
                                   $this->equalTo([$matchingResourceId])
                               )
                               ->willReturn($attributes);

        $service->GetAll();

        $this->assertEquals(
            new ResourcesResponse($this->server, [$matchingResource], $attributes),
            $this->server->_LastResponse
        );
    }

    public function testFiltersResourceListByMultipleScheduleIds()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $attributeService = $this->createMock(IAttributeService::class);
        $scheduleRepository = $this->createMock(IScheduleRepository::class);
        $service = $this->createService(
            repository: $repository,
            attributeService: $attributeService,
            scheduleRepository: $scheduleRepository
        );

        $scheduleId1 = 5;
        $scheduleId2 = 7;
        $resourceId1 = 123;
        $resourceId2 = 456;
        $otherResourceId = 789;

        $resource1 = new FakeBookableResource($resourceId1);
        $resource1->SetScheduleId($scheduleId1);

        $resource2 = new FakeBookableResource($resourceId2);
        $resource2->SetScheduleId($scheduleId2);

        $otherResource = new FakeBookableResource($otherResourceId);
        $otherResource->SetScheduleId(99);

        $this->server->SetQueryString(WebServiceQueryStringKeys::SCHEDULE_ID, "$scheduleId1,$scheduleId2");

        $scheduleRepository->expects($this->exactly(2))
                                 ->method('LoadById')
                                 ->willReturnMap([
                                     [$scheduleId1, new Schedule(id: $scheduleId1, name: null, isDefault: false, weekdayStart: null, daysVisible: null)],
                                     [$scheduleId2, new Schedule(id: $scheduleId2, name: null, isDefault: false, weekdayStart: null, daysVisible: null)],
                                 ]);

        $repository->expects($this->once())
                         ->method('GetUserResourceList')
                         ->willReturn([$resource1, $resource2, $otherResource]);

        $attributes = new AttributeList();
        $attributeService->expects($this->once())
                               ->method('GetAttributes')
                               ->with(
                                   $this->equalTo(CustomAttributeCategory::RESOURCE),
                                   $this->equalTo([$resourceId1, $resourceId2])
                               )
                               ->willReturn($attributes);

        $service->GetAll();

        $this->assertEquals(
            new ResourcesResponse($this->server, [$resource1, $resource2], $attributes),
            $this->server->_LastResponse
        );
    }

    public function testReturns404ForNonExistentScheduleId()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $scheduleRepository = $this->createMock(IScheduleRepository::class);
        $service = $this->createService(repository: $repository, scheduleRepository: $scheduleRepository);

        $this->server->SetQueryString(WebServiceQueryStringKeys::SCHEDULE_ID, '999');

        $scheduleRepository->expects($this->once())
                                 ->method('LoadById')
                                 ->with(999)
                                 ->willReturn(null);

        $repository->expects($this->never())
                         ->method('GetUserResourceList');

        $service->GetAll();

        $this->assertEquals(RestResponse::NOT_FOUND_CODE, $this->server->_LastResponseCode);
        $this->assertEquals(RestResponse::NotFound(), $this->server->_LastResponse);
    }

    public function testReturns404WhenOneOfMultipleScheduleIdsDoesNotExist()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $scheduleRepository = $this->createMock(IScheduleRepository::class);
        $service = $this->createService(repository: $repository, scheduleRepository: $scheduleRepository);

        // ID 1 exists, ID 999 does not — the endpoint must return 404 regardless.
        $this->server->SetQueryString(WebServiceQueryStringKeys::SCHEDULE_ID, '1,999');

        $scheduleRepository->expects($this->exactly(2))
                                 ->method('LoadById')
                                 ->willReturnMap([
                                     [1, new Schedule(id: 1, name: null, isDefault: false, weekdayStart: null, daysVisible: null)],
                                     [999, null],
                                 ]);

        $repository->expects($this->never())
                         ->method('GetUserResourceList');

        $service->GetAll();

        $this->assertEquals(RestResponse::NOT_FOUND_CODE, $this->server->_LastResponseCode);
        $this->assertEquals(RestResponse::NotFound(), $this->server->_LastResponse);
    }

    public function testDeduplicatesScheduleIds()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $scheduleRepository = $this->createMock(IScheduleRepository::class);
        $service = $this->createService(repository: $repository, scheduleRepository: $scheduleRepository);

        $scheduleId = 1;
        $resource = new FakeBookableResource(resourceId: 1, name: 'resource-1');
        $resource->SetScheduleId($scheduleId);

        // Three duplicate IDs — parsePositiveIntegerIds should reduce these to one.
        $this->server->SetQueryString(WebServiceQueryStringKeys::SCHEDULE_ID, '1,1,1');

        // The core assertion: LoadById must be called exactly once, not three times,
        // proving de-duplication happened before the existence-check loop.
        $scheduleRepository->expects($this->once())
                                 ->method('LoadById')
                                 ->with($scheduleId)
                                 ->willReturn(new Schedule(id: $scheduleId, name: null, isDefault: false, weekdayStart: null, daysVisible: null));

        $repository->expects($this->once())
                         ->method('GetUserResourceList')
                         ->willReturn([$resource]);

        // Stub with an empty AttributeList so the response can be built; content is not under test here.
        $this->attributeService->method('GetAttributes')->willReturn(new AttributeList());

        $service->GetAll();
    }

    public function testReturns400ForNonIntegerScheduleId()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $service = $this->createService(repository: $repository);

        $this->server->SetQueryString(WebServiceQueryStringKeys::SCHEDULE_ID, '1,abc,2');

        $repository->expects($this->never())
                         ->method('GetUserResourceList');

        $service->GetAll();

        $this->assertEquals(RestResponse::BAD_REQUEST_CODE, $this->server->_LastResponseCode);
        $this->assertEquals(
            RestResponse::BadRequest("Invalid scheduleId 'abc': must be a positive integer"),
            $this->server->_LastResponse
        );
    }

    public function testReturns400ForZeroScheduleId()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $service = $this->createService(repository: $repository);

        $this->server->SetQueryString(WebServiceQueryStringKeys::SCHEDULE_ID, '1,0,2');

        $repository->expects($this->never())
                         ->method('GetUserResourceList');

        $service->GetAll();

        $this->assertEquals(RestResponse::BAD_REQUEST_CODE, $this->server->_LastResponseCode);
        $this->assertEquals(
            RestResponse::BadRequest("Invalid scheduleId '0': must be a positive integer"),
            $this->server->_LastResponse
        );
    }

    public function testReturns400ForZeroScheduleIdAlone()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $service = $this->createService(repository: $repository);

        $this->server->SetQueryString(WebServiceQueryStringKeys::SCHEDULE_ID, '0');

        $repository->expects($this->never())
                         ->method('GetUserResourceList');

        $service->GetAll();

        $this->assertEquals(RestResponse::BAD_REQUEST_CODE, $this->server->_LastResponseCode);
        $this->assertEquals(
            RestResponse::BadRequest("Invalid scheduleId '0': must be a positive integer"),
            $this->server->_LastResponse
        );
    }

    private function buildGroupTree(int $groupId, array $resourceIds): ResourceGroupTree
    {
        $tree = new ResourceGroupTree();
        $tree->AddGroup(new ResourceGroup($groupId, "Group $groupId"));
        foreach ($resourceIds as $resourceId) {
            $tree->AddAssignment(new ResourceGroupAssignment(
                group_id: $groupId,
                resource_name: "Resource $resourceId",
                resource_id: $resourceId,
                resourceAdminGroupId: null,
                scheduleId: 1,
                statusId: ResourceStatus::AVAILABLE,
                scheduleAdminGroupId: null,
                requiresApproval: false,
                isCheckInEnabled: false,
                isAutoReleased: false,
                autoReleaseMinutes: null,
                minLength: null,
                resourceTypeId: null,
                color: null,
                maxConcurrentReservations: null
            ));
        }
        return $tree;
    }

    public function testFiltersResourceListByGroupId()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $attributeService = $this->createMock(IAttributeService::class);
        $service = $this->createService(repository: $repository, attributeService: $attributeService);

        $groupId = 3;
        $matchingResourceId = 123;
        $otherResourceId = 456;

        $matchingResource = new FakeBookableResource($matchingResourceId);
        $otherResource = new FakeBookableResource($otherResourceId);

        $this->server->SetQueryString(WebServiceQueryStringKeys::GROUP_ID, $groupId);

        $repository->expects($this->once())
                         ->method('GetUserResourceList')
                         ->willReturn([$matchingResource, $otherResource]);

        $groupTree = $this->buildGroupTree($groupId, [$matchingResourceId]);
        $repository->expects($this->once())
                         ->method('GetResourceGroups')
                         ->willReturn($groupTree);

        $attributes = new AttributeList();
        $attributeService->expects($this->once())
                               ->method('GetAttributes')
                               ->with(
                                   $this->equalTo(CustomAttributeCategory::RESOURCE),
                                   $this->equalTo([$matchingResourceId])
                               )
                               ->willReturn($attributes);

        $service->GetAll();

        $this->assertEquals(
            new ResourcesResponse($this->server, [$matchingResource], $attributes),
            $this->server->_LastResponse
        );
    }

    public function testFiltersResourceListByMultipleGroupIds()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $attributeService = $this->createMock(IAttributeService::class);
        $service = $this->createService(repository: $repository, attributeService: $attributeService);

        $groupId1 = 3;
        $groupId2 = 7;
        $resourceId1 = 123;
        $resourceId2 = 456;
        $otherResourceId = 789;

        $resource1 = new FakeBookableResource($resourceId1);
        $resource2 = new FakeBookableResource($resourceId2);
        $otherResource = new FakeBookableResource($otherResourceId);

        $this->server->SetQueryString(WebServiceQueryStringKeys::GROUP_ID, "$groupId1,$groupId2");

        $repository->expects($this->once())
                         ->method('GetUserResourceList')
                         ->willReturn([$resource1, $resource2, $otherResource]);

        $tree = new ResourceGroupTree();
        $tree->AddGroup(new ResourceGroup($groupId1, "Group $groupId1"));
        $tree->AddGroup(new ResourceGroup($groupId2, "Group $groupId2"));
        $tree->AddAssignment(new ResourceGroupAssignment(
            group_id: $groupId1,
            resource_name: "Resource $resourceId1",
            resource_id: $resourceId1,
            resourceAdminGroupId: null,
            scheduleId: 1,
            statusId: ResourceStatus::AVAILABLE,
            scheduleAdminGroupId: null,
            requiresApproval: false,
            isCheckInEnabled: false,
            isAutoReleased: false,
            autoReleaseMinutes: null,
            minLength: null,
            resourceTypeId: null,
            color: null,
            maxConcurrentReservations: null
        ));
        $tree->AddAssignment(new ResourceGroupAssignment(
            group_id: $groupId2,
            resource_name: "Resource $resourceId2",
            resource_id: $resourceId2,
            resourceAdminGroupId: null,
            scheduleId: 1,
            statusId: ResourceStatus::AVAILABLE,
            scheduleAdminGroupId: null,
            requiresApproval: false,
            isCheckInEnabled: false,
            isAutoReleased: false,
            autoReleaseMinutes: null,
            minLength: null,
            resourceTypeId: null,
            color: null,
            maxConcurrentReservations: null
        ));

        $repository->expects($this->once())
                         ->method('GetResourceGroups')
                         ->willReturn($tree);

        $attributes = new AttributeList();
        $attributeService->expects($this->once())
                               ->method('GetAttributes')
                               ->with(
                                   $this->equalTo(CustomAttributeCategory::RESOURCE),
                                   $this->equalTo([$resourceId1, $resourceId2])
                               )
                               ->willReturn($attributes);

        $service->GetAll();

        $this->assertEquals(
            new ResourcesResponse($this->server, [$resource1, $resource2], $attributes),
            $this->server->_LastResponse
        );
    }

    public function testFiltersResourceListByGroupIdIncludesSubGroups()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $attributeService = $this->createMock(IAttributeService::class);
        $service = $this->createService(repository: $repository, attributeService: $attributeService);

        $parentGroupId = 3;
        $childGroupId = 5;
        $matchingResourceId = 123;
        $otherResourceId = 456;

        $matchingResource = new FakeBookableResource($matchingResourceId);
        $otherResource = new FakeBookableResource($otherResourceId);

        $this->server->SetQueryString(WebServiceQueryStringKeys::GROUP_ID, $parentGroupId);

        $repository->expects($this->once())
                         ->method('GetUserResourceList')
                         ->willReturn([$matchingResource, $otherResource]);

        $tree = new ResourceGroupTree();
        $tree->AddGroup(new ResourceGroup($parentGroupId, 'Parent'));
        $tree->AddGroup(new ResourceGroup($childGroupId, 'Child', $parentGroupId));
        $tree->AddAssignment(new ResourceGroupAssignment(
            group_id: $childGroupId,
            resource_name: "Resource $matchingResourceId",
            resource_id: $matchingResourceId,
            resourceAdminGroupId: null,
            scheduleId: 1,
            statusId: ResourceStatus::AVAILABLE,
            scheduleAdminGroupId: null,
            requiresApproval: false,
            isCheckInEnabled: false,
            isAutoReleased: false,
            autoReleaseMinutes: null,
            minLength: null,
            resourceTypeId: null,
            color: null,
            maxConcurrentReservations: null
        ));

        $repository->expects($this->once())
                         ->method('GetResourceGroups')
                         ->willReturn($tree);

        $attributes = new AttributeList();
        $attributeService->expects($this->once())
                               ->method('GetAttributes')
                               ->with(
                                   $this->equalTo(CustomAttributeCategory::RESOURCE),
                                   $this->equalTo([$matchingResourceId])
                               )
                               ->willReturn($attributes);

        $service->GetAll();

        $this->assertEquals(
            new ResourcesResponse($this->server, [$matchingResource], $attributes),
            $this->server->_LastResponse
        );
    }

    public function testReturns400ForNonIntegerGroupId()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $service = $this->createService(repository: $repository);

        $this->server->SetQueryString(WebServiceQueryStringKeys::GROUP_ID, '1,abc,2');

        $repository->expects($this->never())
                         ->method('GetUserResourceList');

        $service->GetAll();

        $this->assertEquals(RestResponse::BAD_REQUEST_CODE, $this->server->_LastResponseCode);
        $this->assertEquals(
            RestResponse::BadRequest("Invalid groupId 'abc': must be a positive integer"),
            $this->server->_LastResponse
        );
    }

    public function testReturns400ForZeroGroupId()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $service = $this->createService(repository: $repository);

        $this->server->SetQueryString(WebServiceQueryStringKeys::GROUP_ID, '0');

        $repository->expects($this->never())
                         ->method('GetUserResourceList');

        $service->GetAll();

        $this->assertEquals(RestResponse::BAD_REQUEST_CODE, $this->server->_LastResponseCode);
        $this->assertEquals(
            RestResponse::BadRequest("Invalid groupId '0': must be a positive integer"),
            $this->server->_LastResponse
        );
    }

    public function testReturns404ForNonExistentGroupId()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $service = $this->createService(repository: $repository);

        $this->server->SetQueryString(WebServiceQueryStringKeys::GROUP_ID, '999');

        $repository->expects($this->once())
                         ->method('GetUserResourceList')
                         ->willReturn([]);

        $groupTree = new ResourceGroupTree();
        $repository->expects($this->once())
                         ->method('GetResourceGroups')
                         ->willReturn($groupTree);

        $service->GetAll();

        $this->assertEquals(RestResponse::NOT_FOUND_CODE, $this->server->_LastResponseCode);
        $this->assertEquals(RestResponse::NotFound(), $this->server->_LastResponse);
    }

    public function testGetsStatuses()
    {
        $this->service->GetStatuses();

        $this->assertEquals(new ResourceStatusResponse(), $this->server->_LastResponse);
    }

    public function testGetsStatusReasons()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $service = $this->createService(repository: $repository);

        $reasons = [new ResourceStatusReason(1, ResourceStatus::AVAILABLE)];

        $repository->expects($this->once())
                         ->method('GetStatusReasons')
                         ->willReturn($reasons);

        $service->GetStatusReasons();

        $this->assertEquals(new ResourceStatusReasonsResponse($reasons), $this->server->_LastResponse);
    }

    public function testGetsAllResourceAvailability()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $reservationRepository = $this->createMock(IReservationViewRepository::class);
        $service = $this->createService(repository: $repository, reservationRepository: $reservationRepository);

        $resourceId1 = 1;
        $resourceId2 = 2;
        $resourceId3 = 3;

        $startTime = Date::Now()->AddHours(-1);
        $endTime = Date::Now()->AddHours(1);
        $resources = [new FakeBookableResource($resourceId1), new FakeBookableResource($resourceId2), new FakeBookableResource($resourceId3)];

        $repository->expects($this->once())
                         ->method('GetUserResourceList')
                         ->willReturn($resources);

        $conflicting = new TestReservationItemView(1, $startTime, $endTime, $resourceId1);
        $upcoming = new TestReservationItemView(2, $endTime, $endTime->AddHours(3), $resourceId1);
        $upcoming2 = new TestReservationItemView(3, $endTime->AddHours(3), $endTime->AddHours(4), $resourceId1);
        $upcoming3 = new TestReservationItemView(4, $endTime->AddHours(5), $endTime->AddHours(6), $resourceId1);
        $upcoming4 = new TestReservationItemView(5, $endTime->AddHours(3), $endTime->AddHours(3), $resourceId2);
        $upcoming5 = new TestReservationItemView(6, $startTime, $endTime->AddHours(2), $resourceId3);
        $reservations = [$conflicting, $upcoming, $upcoming2, $upcoming3, $upcoming4, $upcoming5];

        $endDate = Date::Now()->AddDays(7);
        $reservationRepository->expects($this->once())
                                    ->method('GetReservations')
                                    ->willReturn($reservations);

        $service->GetAvailability();

        $resources = [
            new ResourceAvailabilityResponse($this->server, $resources[0], $conflicting, null, $upcoming2->EndDate, $endDate),
            new ResourceAvailabilityResponse($this->server, $resources[1], null, $upcoming4, $upcoming4->StartDate, $endDate),
            new ResourceAvailabilityResponse($this->server, $resources[2], $upcoming5, null, $upcoming5->EndDate, $endDate),
        ];

        $this->assertEquals(new ResourcesAvailabilityResponse($resources), $this->server->_LastResponse);
    }

    public function testGetsAllResourceAvailabilityForARequestTime()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $reservationRepository = $this->createMock(IReservationViewRepository::class);
        $service = $this->createService(repository: $repository, reservationRepository: $reservationRepository);

        $date = Date::Parse('2014-01-01 04:30:00', 'America/Chicago');
        $this->server->SetQueryString(WebServiceQueryStringKeys::DATE_TIME, $date->ToIso());

        $resources = [new FakeBookableResource(1)];

        $repository->expects($this->once())
                         ->method('GetUserResourceList')
                         ->willReturn($resources);

        $reservations = [];

        $endDate = $date->AddDays(7);
        $reservationRepository->expects($this->once())
                                    ->method('GetReservations')
                                    ->with(
                                        $this->equalTo($date->ToUtc()),
                                        $this->equalTo($endDate->ToUtc())
                                    )
                                    ->willReturn($reservations);

        $service->GetAvailability();
    }

    public function testGetsSingleResourceAvailability()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $reservationRepository = $this->createMock(IReservationViewRepository::class);
        $service = $this->createService(repository: $repository, reservationRepository: $reservationRepository);

        $resourceId1 = 1;
        $resource = new FakeBookableResource($resourceId1);
        $this->server->SetQueryString(WebServiceQueryStringKeys::RESOURCE_ID, $resourceId1);

        $repository->expects($this->once())
                         ->method('LoadById')
                         ->with($this->equalTo($resourceId1))
                         ->willReturn($resource);

        $repository->expects($this->once())
                         ->method('GetUserResourceIdList')
                         ->willReturn([$resourceId1]);

        $reservations = [];

        $endDate = Date::Now()->AddDays(7);
        $reservationRepository->expects($this->once())
                                    ->method('GetReservations')
                                    ->with(
                                        $this->equalTo(Date::Now()),
                                        $this->equalTo($endDate),
                                        $this->isEmpty(),
                                        $this->isEmpty(),
                                        $this->isEmpty(),
                                        $this->equalTo($resourceId1)
                                    )
                                    ->willReturn($reservations);

        $service->GetAvailability();
    }

    public function testGetsSingleResourceAvailabilityFromRoute()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $reservationRepository = $this->createMock(IReservationViewRepository::class);
        $service = $this->createService(repository: $repository, reservationRepository: $reservationRepository);

        $resourceId = 1;
        $resource = new FakeBookableResource($resourceId);

        $repository->expects($this->never())
                         ->method('GetUserResourceList');

        $repository->expects($this->once())
                         ->method('GetUserResourceIdList')
                         ->willReturn([$resourceId]);

        $repository->expects($this->once())
                         ->method('LoadById')
                         ->with($this->identicalTo($resourceId))
                         ->willReturn($resource);

        $endDate = Date::Now()->AddDays(7);
        $reservationRepository->expects($this->once())
                                    ->method('GetReservations')
                                    ->with(
                                        $this->equalTo(Date::Now()),
                                        $this->equalTo($endDate),
                                        $this->isEmpty(),
                                        $this->isEmpty(),
                                        $this->isEmpty(),
                                        $this->identicalTo($resourceId)
                                    )
                                    ->willReturn([]);

        $service->GetAvailability(resourceId: $resourceId);

        $expected = new ResourcesAvailabilityResponse([
            new ResourceAvailabilityResponse($this->server, $resource, null, null, null, $endDate),
        ]);
        $this->assertEquals($expected, $this->server->_LastResponse);
    }

    public function testRouteResourceIdTakesPrecedenceOverQueryString()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $reservationRepository = $this->createMock(IReservationViewRepository::class);
        $service = $this->createService(repository: $repository, reservationRepository: $reservationRepository);

        $routeResourceId = 1;
        $this->server->SetQueryString(WebServiceQueryStringKeys::RESOURCE_ID, '2');

        $repository->expects($this->once())
                         ->method('GetUserResourceIdList')
                         ->willReturn([1, 2]);

        $repository->expects($this->once())
                         ->method('LoadById')
                         ->with($this->identicalTo($routeResourceId))
                         ->willReturn(new FakeBookableResource($routeResourceId));

        $reservationRepository->expects($this->once())
                                    ->method('GetReservations')
                                    ->willReturn([]);

        $service->GetAvailability(resourceId: $routeResourceId);
    }

    public function testRouteResourceIdZeroDoesNotReturnAllResources()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $service = $this->createService(repository: $repository);

        $repository->expects($this->never())
                         ->method('GetUserResourceList');

        $repository->expects($this->once())
                         ->method('GetUserResourceIdList')
                         ->willReturn([1, 2]);

        $repository->expects($this->never())
                         ->method('LoadById');

        $this->reservationRepository->method('GetReservations')
                                    ->willReturn([]);

        $service->GetAvailability(resourceId: 0);

        $this->assertEquals(new ResourcesAvailabilityResponse([]), $this->server->_LastResponse);
    }

    public function testRouteResourceIdNotAvailableToUserReturnsNoResources()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $service = $this->createService(repository: $repository);

        $repository->expects($this->once())
                         ->method('GetUserResourceIdList')
                         ->willReturn([2]);

        $repository->expects($this->never())
                         ->method('LoadById');

        $this->reservationRepository->method('GetReservations')
                                    ->willReturn([]);

        $service->GetAvailability(resourceId: 1);

        $this->assertEquals(new ResourcesAvailabilityResponse([]), $this->server->_LastResponse);
    }

    public function testGetsSingleResourceAvailabilityForARequestTime()
    {
        $repository = $this->createMock(IResourceRepository::class);
        $reservationRepository = $this->createMock(IReservationViewRepository::class);
        $service = $this->createService(repository: $repository, reservationRepository: $reservationRepository);

        $date = Date::Parse('2014-01-01 04:30:00', 'America/Chicago');
        $this->server->SetQueryString(WebServiceQueryStringKeys::DATE_TIME, $date->ToIso());
        $resourceId1 = 1;
        $resource = new FakeBookableResource($resourceId1);
        $this->server->SetQueryString(WebServiceQueryStringKeys::RESOURCE_ID, $resourceId1);

        $repository->expects($this->once())
                         ->method('LoadById')
                         ->with($this->equalTo($resourceId1))
                         ->willReturn($resource);

        $repository->expects($this->once())
                         ->method('GetUserResourceIdList')
                         ->willReturn([$resourceId1]);

        $reservations = [];

        $endDate = $date->AddDays(7);
        $reservationRepository->expects($this->once())
                                    ->method('GetReservations')
                                    ->with(
                                        $this->equalTo($date->ToUtc()),
                                        $this->equalTo($endDate->ToUtc()),
                                        $this->isEmpty(),
                                        $this->isEmpty(),
                                        $this->isEmpty(),
                                        $this->equalTo($resourceId1)
                                    )
                                    ->willReturn($reservations);

        $service->GetAvailability();
    }
}
