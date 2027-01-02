<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/Schedule/ResourceService.php');

class ResourceServiceTest extends TestBase
{
    private IPermissionService&\PHPUnit\Framework\MockObject\Stub $permissionService;

    private IResourceRepository&\PHPUnit\Framework\MockObject\Stub $resourceRepository;

    private IAttributeService&\PHPUnit\Framework\MockObject\Stub $attributeService;

    private IUserRepository&\PHPUnit\Framework\MockObject\Stub $userRepository;

    private IAccessoryRepository&\PHPUnit\Framework\MockObject\Stub $accessoryRepository;

    public function setUp(): void
    {
        $this->permissionService = $this->createStub('IPermissionService');
        $this->resourceRepository = $this->createStub('IResourceRepository');
        $this->attributeService = $this->createStub('IAttributeService');
        $this->userRepository = $this->createStub('IUserRepository');
        $this->accessoryRepository = $this->createStub('IAccessoryRepository');

        parent::setup();
    }

    private function createResourceService(
        ?IResourceRepository $resourceRepository = null,
        ?IPermissionService $permissionService = null,
        ?IAttributeService $attributeService = null,
        ?IUserRepository $userRepository = null,
        ?IAccessoryRepository $accessoryRepository = null
    ): ResourceService {
        return new ResourceService(
            resourceRepository: $resourceRepository ?? $this->resourceRepository,
            permissionService: $permissionService ?? $this->permissionService,
            attributeService: $attributeService ?? $this->attributeService,
            userRepository: $userRepository ?? $this->userRepository,
            accessoryRepository: $accessoryRepository ?? $this->accessoryRepository
        );
    }

    public function testResourceServiceChecksPermissionForEachResource()
    {
        $scheduleId = 100;
        $user = $this->fakeUser;

        $resource1 = new FakeBookableResource(1, 'resource1');
        $resource2 = new FakeBookableResource(2, 'resource2');
        $resource3 = new FakeBookableResource(3, 'resource3');
        $resource4 = new FakeBookableResource(4, 'resource4');
        $resources = [$resource1, $resource2, $resource3, $resource4];

        $resourceRepository = $this->createMock('IResourceRepository');
        $resourceRepository
                ->expects($this->once())
                ->method('GetScheduleResources')
                ->with($this->equalTo($scheduleId))
                ->willReturn($resources);

        $matcher = $this->exactly(4);
        $permissionService = $this->createMock('IPermissionService');
        $permissionService
                ->expects($matcher)
                ->method('CanAccessResource')
                ->willReturnCallback(function ($res, $u) use ($matcher, $resource1, $resource2, $resource3, $resource4, $user) {
                    $this->assertEquals($u, $user);
                    match ($matcher->numberOfInvocations()) {
                        1 => $this->assertEquals($res, $resource1),
                        2 => $this->assertEquals($res, $resource2),
                        3 => $this->assertEquals($res, $resource3),
                        4 => $this->assertEquals($res, $resource4),
                        default => $this->fail('Unexpected invocation ' . $matcher->numberOfInvocations()),
                    };
                    return $matcher->numberOfInvocations() == 4 ? false : true;
                });

        $permissionService
                ->expects($this->exactly(3))
                ->method('CanBookResource')
                ->willReturn(true);

        $resourceService = $this->createResourceService(
            resourceRepository: $resourceRepository,
            permissionService: $permissionService
        );

        $resourceDto1 = new ResourceDto(
            1,
            'resource1',
            true,
            true,
            $resource1->GetScheduleId(),
            $resource1->GetMinLength(),
            $resource1->GetResourceTypeId(),
            $resource1->GetAdminGroupId(),
            $resource1->GetScheduleAdminGroupId(),
            $resource1->GetStatusId(),
            $resource1->GetRequiresApproval(),
            $resource1->IsCheckInEnabled(),
            $resource1->IsAutoReleased(),
            $resource1->GetAutoReleaseMinutes(),
            $resource1->GetColor(),
            $resource1->GetMaxConcurrentReservations()
        );
        $resourceDto2 = new ResourceDto(
            2,
            'resource2',
            true,
            true,
            $resource2->GetScheduleId(),
            $resource2->GetMinLength(),
            $resource2->GetResourceTypeId(),
            $resource2->GetAdminGroupId(),
            $resource2->GetScheduleAdminGroupId(),
            $resource2->GetStatusId(),
            $resource2->GetRequiresApproval(),
            $resource2->IsCheckInEnabled(),
            $resource2->IsAutoReleased(),
            $resource2->GetAutoReleaseMinutes(),
            $resource2->GetColor(),
            $resource2->GetMaxConcurrentReservations()
        );
        $resourceDto3 = new ResourceDto(
            3,
            'resource3',
            true,
            true,
            $resource3->GetScheduleId(),
            $resource3->GetMinLength(),
            $resource3->GetResourceTypeId(),
            $resource3->GetAdminGroupId(),
            $resource3->GetScheduleAdminGroupId(),
            $resource3->GetStatusId(),
            $resource3->GetRequiresApproval(),
            $resource3->IsCheckInEnabled(),
            $resource3->IsAutoReleased(),
            $resource3->GetAutoReleaseMinutes(),
            $resource3->GetColor(),
            $resource3->GetMaxConcurrentReservations()
        );
        $resourceDto4 = new ResourceDto(
            4,
            'resource4',
            false,
            false,
            $resource4->GetScheduleId(),
            $resource4->GetMinLength(),
            $resource4->GetResourceTypeId(),
            $resource4->GetAdminGroupId(),
            $resource4->GetScheduleAdminGroupId(),
            $resource4->GetStatusId(),
            $resource4->GetRequiresApproval(),
            $resource4->IsCheckInEnabled(),
            $resource4->IsAutoReleased(),
            $resource4->GetAutoReleaseMinutes(),
            $resource4->GetColor(),
            $resource4->GetMaxConcurrentReservations()
        );
        $expected = [$resourceDto1, $resourceDto2, $resourceDto3, $resourceDto4];

        $actual = $resourceService->GetScheduleResources($scheduleId, true, $user);

        $this->assertEquals($expected, $actual);
    }

    public function testGetAllChecksPermissionForEachResource()
    {
        $session = $this->fakeUser;

        $resource1 = new FakeBookableResource(1, 'resource1');
        $resource2 = new FakeBookableResource(2, 'resource2');
        $resources = [$resource1, $resource2];

        $user = new FakeUser();
        $user->_IsResourceAdmin = true;

        $resourceRepository = $this->createMock('IResourceRepository');
        $resourceRepository
                ->expects($this->once())
                ->method('GetResourceList')
                ->willReturn($resources);

        $matcher = $this->exactly(2);
        $permissionService = $this->createMock('IPermissionService');
        $permissionService
                ->expects($matcher)
                ->method('CanAccessResource')
                ->willReturnCallback(function ($res, $ses) use ($resource1, $resource2, $session, $matcher) {
                    $this->assertEquals($ses, $session);
                    match ($matcher->numberOfInvocations()) {
                        1 => $this->assertEquals($res, $resource1),
                        2 => $this->assertEquals($res, $resource2),
                        default => $this->fail('Unexpected invocation ' . $matcher->numberOfInvocations()),
                    };
                    return $matcher->numberOfInvocations() == 2;
                });

        $permissionService
                ->expects($this->once())
                ->method('CanBookResource')
                ->with(
                    $this->equalTo($resource2),
                    $this->equalTo($session)
                )
                ->willReturn(true);


        $userRepository = $this->createMock('IUserRepository');
        $userRepository->method('LoadById')
                             ->with($this->equalTo($session->UserId))
                             ->willReturn($user);

        $resourceService = $this->createResourceService(
            resourceRepository: $resourceRepository,
            permissionService: $permissionService,
            userRepository: $userRepository
        );

        $resourceDto1 = new ResourceDto(
            1,
            'resource1',
            false,
            false,
            $resource1->GetScheduleId(),
            $resource1->GetMinLength(),
            $resource1->GetResourceTypeId(),
            $resource1->GetAdminGroupId(),
            $resource1->GetScheduleAdminGroupId(),
            $resource1->GetStatusId(),
            $resource1->GetRequiresApproval(),
            $resource1->IsCheckInEnabled(),
            $resource1->IsAutoReleased(),
            $resource1->GetAutoReleaseMinutes(),
            $resource1->GetColor(),
            $resource1->GetMaxConcurrentReservations()
        );
        $resourceDto2 = new ResourceDto(
            2,
            'resource2',
            true,
            true,
            $resource2->GetScheduleId(),
            $resource2->GetMinLength(),
            $resource2->GetResourceTypeId(),
            $resource2->GetAdminGroupId(),
            $resource2->GetScheduleAdminGroupId(),
            $resource2->GetStatusId(),
            $resource2->GetRequiresApproval(),
            $resource2->IsCheckInEnabled(),
            $resource2->IsAutoReleased(),
            $resource2->GetAutoReleaseMinutes(),
            $resource2->GetColor(),
            $resource2->GetMaxConcurrentReservations()
        );

        $expected = [$resourceDto1, $resourceDto2];

        $actual = $resourceService->GetAllResources(true, $session);

        $this->assertEquals($expected, $actual);
    }

    public function testChecksStatusOfEachResourceWhenGettingAll()
    {
        $scheduleId = 100;
        $session = $this->fakeUser;

        $user = new FakeUser();
        $user->_IsResourceAdmin = false;

        $resource1 = new FakeBookableResource(1, 'resource1');
        $resource1->ChangeStatus(ResourceStatus::UNAVAILABLE);
        $resources = [$resource1];

        $resourceRepository = $this->createMock('IResourceRepository');
        $resourceRepository
                ->method('GetScheduleResources')
                ->with($this->equalTo($scheduleId))
                ->willReturn($resources);

        $permissionService = $this->createMock('IPermissionService');
        $permissionService
                ->method('CanAccessResource')
                ->with(
                    $this->equalTo($resource1),
                    $this->equalTo($session)
                )
                ->willReturn(true);

        $userRepository = $this->createMock('IUserRepository');
        $userRepository->method('LoadById')
                             ->with($this->equalTo($session->UserId))
                             ->willReturn($user);

        $resourceService = $this->createResourceService(
            resourceRepository: $resourceRepository,
            permissionService: $permissionService,
            userRepository: $userRepository
        );

        $resourceDto1 = new ResourceDto(
            1,
            'resource1',
            false,
            false,
            $resource1->GetScheduleId(),
            $resource1->GetMinLength(),
            $resource1->GetResourceTypeId(),
            $resource1->GetAdminGroupId(),
            $resource1->GetScheduleAdminGroupId(),
            $resource1->GetStatusId(),
            $resource1->GetRequiresApproval(),
            $resource1->IsCheckInEnabled(),
            $resource1->IsAutoReleased(),
            $resource1->GetAutoReleaseMinutes(),
            $resource1->GetColor(),
            $resource1->GetMaxConcurrentReservations()
        );

        $expected = [$resourceDto1];

        $actualInclusive = $resourceService->GetScheduleResources($scheduleId, true, $session);

        $this->assertEquals($expected, $actualInclusive);

        $actualExcluded = $resourceService->GetScheduleResources($scheduleId, false, $session);
        $this->assertEquals([], $actualExcluded);
    }

    public function testResourcesAreNotReturnedIfNotIncludingInaccessibleResources()
    {
        $scheduleId = 100;
        $user = $this->fakeUser;

        $resource1 = new FakeBookableResource(1, 'resource1');

        $resourceRepository = $this->createMock('IResourceRepository');
        $resourceRepository
                ->expects($this->once())
                ->method('GetScheduleResources')
                ->with($this->equalTo($scheduleId))
                ->willReturn([$resource1]);

        $permissionService = $this->createMock('IPermissionService');
        $permissionService
                ->expects($this->once())
                ->method('CanAccessResource')
                ->with($this->equalTo($resource1))
                ->willReturn(false);

        $resourceService = $this->createResourceService(
            resourceRepository: $resourceRepository,
            permissionService: $permissionService
        );

        $includeInaccessibleResources = false;
        $actual = $resourceService->GetScheduleResources($scheduleId, $includeInaccessibleResources, $user);

        $this->assertEquals(0, count($actual));
    }

    public function testGetsAccessoriesFromRepository()
    {
        $accessories = [new Accessory(4, 'lksjdf', 23)];

        $accessoryRepository = $this->createMock('IAccessoryRepository');
        $accessoryRepository
                ->expects($this->once())
                ->method('LoadAll')
                ->willReturn($accessories);
        $resourceService = $this->createResourceService(accessoryRepository: $accessoryRepository);

        $actualAccessories = $resourceService->GetAccessories();

        $this->assertEquals($accessories, $actualAccessories);
    }

    public function testFiltersResources()
    {
        $scheduleId = 122;
        $resourceId = 4;

        $resource1 = new FakeBookableResource(1, 'resource1');
        $resource2 = new FakeBookableResource(2, 'resource2');
        $resource3 = new FakeBookableResource(3, 'resource3');
        $resource4 = new FakeBookableResource(4, 'resource4');
        $resources = [$resource1, $resource2, $resource3, $resource4];

        $resourceRepository = $this->createMock('IResourceRepository');
        $resourceRepository
                ->expects($this->once())
                ->method('GetScheduleResources')
                ->with($this->equalTo($scheduleId))
                ->willReturn($resources);

        $this->permissionService
                ->method('CanAccessResource')
                ->willReturn(true);

        $filter = $this->createMock('IScheduleResourceFilter');

        $filter->expects($this->once())
               ->method('FilterResources')
               ->with($this->equalTo($resources), $this->equalTo($resourceRepository))
               ->willReturn([$resourceId]);

        $resourceService = $this->createResourceService(resourceRepository: $resourceRepository);

        $resources = $resourceService->GetScheduleResources($scheduleId, true, $this->fakeUser, $filter);

        $this->assertEquals(1, count($resources));
        $this->assertEquals(4, $resources[0]->GetId());
    }

    public function testGetsResourceCustomAttributes()
    {
        $customAttributes = [new FakeCustomAttribute(1)];

        $attributeService = $this->createMock('IAttributeService');
        $attributeService->expects($this->once())
                               ->method('GetByCategory')
                               ->with($this->equalTo(CustomAttributeCategory::RESOURCE))
                               ->willReturn($customAttributes);
        $resourceService = $this->createResourceService(attributeService: $attributeService);

        $attributes = $resourceService->GetResourceAttributes();

        $this->assertEquals(1, count($attributes));
        $this->assertEquals($customAttributes[0]->Id(), $attributes[0]->Id());
    }

    public function testGetsResourceTypeCustomAttributes()
    {
        $customAttributes = [new FakeCustomAttribute(1)];

        $attributeService = $this->createMock('IAttributeService');
        $attributeService->expects($this->once())
                               ->method('GetByCategory')
                               ->with($this->equalTo(CustomAttributeCategory::RESOURCE_TYPE))
                               ->willReturn($customAttributes);
        $resourceService = $this->createResourceService(attributeService: $attributeService);

        $attributes = $resourceService->GetResourceTypeAttributes();

        $this->assertEquals(1, count($attributes));
        $this->assertEquals($customAttributes[0]->Id(), $attributes[0]->Id());
    }

    public function testFiltersResourcesWhenGettingResourceGroups()
    {
        $scheduleId = 18;
        $expectedGroups = new FakeResourceGroupTree();
        $expectedGroups->AddGroup(new ResourceGroup(1, 'g'));

        $resourceRepository = $this->createMock('IResourceRepository');
        $resourceRepository->expects($this->once())
                                 ->method('GetResourceGroups')
                                 ->with($this->equalTo($scheduleId), $this->anything())
                                 ->willReturn($expectedGroups);
        $resourceService = $this->createResourceService(resourceRepository: $resourceRepository);

        $groups = $resourceService->GetResourceGroups($scheduleId, $this->fakeUser);

        $this->assertEquals($expectedGroups, $groups);
    }
}
