<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'WebServices/Controllers/ResourceSaveController.php');

class ResourceSaveControllerTest extends TestBase
{
    /**
     * @var WebServiceUserSession
     */
    private $session;

    private IResourceRepository&\PHPUnit\Framework\MockObject\Stub $repository;

    private IResourceRequestValidator&\PHPUnit\Framework\MockObject\Stub $validator;

    public function setUp(): void
    {
        $this->validator = $this->createStub('IResourceRequestValidator');
        $this->repository = $this->createStub('IResourceRepository');
        $this->session = new FakeWebServiceUserSession(1);

        parent::setup();
    }

    private function createController(
        ?IResourceRepository $repository = null,
        ?IResourceRequestValidator $validator = null
    ): ResourceSaveController {
        return new ResourceSaveController(
            repository: $repository ?? $this->repository,
            validator: $validator ?? $this->validator
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('adminGroupAssignments')]
    public function testCreatesResourceWithAdminGroup(bool $provided, ?int $adminGroupId): void
    {
        $resourceId = 122;
        $request = new ResourceRequest(jsonObject: ResourceRequest::Example());
        unset($request->adminGroupId);
        if ($provided) {
            $request->adminGroupId = $adminGroupId;
        }
        $this->validator->method('ValidateCreateRequest')->willReturn([]);
        $repository = $this->createMock(IResourceRepository::class);
        $repository->expects($this->once())->method('Add')->willReturn($resourceId);
        $repository->expects($this->once())->method('Update')
            ->with($this->callback(fn (BookableResource $resource) => $resource->GetAdminGroupId() === $adminGroupId));
        $controller = $this->createController(repository: $repository);

        $result = $controller->Create(request: $request, session: $this->session);

        $this->assertTrue($result->WasSuccessful());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('adminGroupAssignments')]
    public function testUpdatesResourceAdminGroup(bool $provided, ?int $adminGroupId): void
    {
        $resourceId = 122;
        $oldAdminGroupId = 99;
        $oldResource = new FakeBookableResource($resourceId);
        $oldResource->SetAdminGroupId($oldAdminGroupId);
        $request = new ResourceRequest(jsonObject: ResourceRequest::Example());
        unset($request->adminGroupId);
        if ($provided) {
            $request->adminGroupId = $adminGroupId;
        }
        $expectedAdminGroupId = $provided ? $adminGroupId : $oldAdminGroupId;
        $this->validator->method('ValidateUpdateRequest')->willReturn([]);
        $repository = $this->createMock(IResourceRepository::class);
        $repository->expects($this->once())->method('LoadById')->with($resourceId)->willReturn($oldResource);
        $repository->expects($this->once())->method('Update')
            ->with($this->callback(fn (BookableResource $resource) => $resource->GetAdminGroupId() === $expectedAdminGroupId));
        $controller = $this->createController(repository: $repository);

        $result = $controller->Update(resourceId: $resourceId, request: $request, session: $this->session);

        $this->assertTrue($result->WasSuccessful());
    }

    public static function adminGroupAssignments(): array
    {
        return [
            'omitted' => [false, null],
            'explicit null' => [true, null],
            'assigned group' => [true, 42],
        ];
    }

    public function testAddsNewResource()
    {
        $resourceId = 122;
        $request = ResourceRequest::Example();
        $expectedCreateResource = BookableResource::CreateNew(
            $request->name,
            $request->scheduleId,
            $request->autoAssignPermissions,
            $request->sortOrder
        );

        $expectedUpdateResource = new BookableResource(
            $resourceId,
            $request->name,
            $request->location,
            $request->contact,
            $request->notes,
            $request->minLength,
            $request->maxLength,
            $request->autoAssignPermissions,
            $request->requiresApproval,
            $request->allowMultiday,
            $request->maxParticipants,
            $request->minNoticeAdd,
            $request->maxNotice,
            $request->description,
            $request->scheduleId,
            minNoticeDelete: $request->minNoticeDelete,
            minNoticeUpdate: $request->minNoticeUpdate,
            bufferTime: $request->bufferTime,
            groupIds: $request->groupIds,
            resourceTypeId: $request->typeId
        );

        $expectedUpdateResource->SetSortOrder($request->sortOrder);
        $expectedUpdateResource->SetAdminGroupId($request->adminGroupId);
        $expectedUpdateResource->ChangeStatus($request->statusId, $request->statusReasonId);
        $attributes = [new AttributeValue($request->customAttributes[0]->attributeId, $request->customAttributes[0]->attributeValue)];
        $expectedUpdateResource->ChangeAttributes($attributes);
        $expectedUpdateResource->SetCheckin($request->requiresCheckIn, $request->autoReleaseMinutes);
        $expectedUpdateResource->SetColor($request->color);
        $expectedUpdateResource->SetCreditsPerSlot($request->creditsPerSlot);
        $expectedUpdateResource->SetPeakCreditsPerSlot($request->peakCreditsPerSlot);

        $validator = $this->createMock(IResourceRequestValidator::class);
        $validator->expects($this->once())
                ->method('ValidateCreateRequest')
                ->with($this->equalTo($request))
                ->willReturn([]);

        $repository = $this->createMock(IResourceRepository::class);
        $repository->expects($this->once())
                ->method('Add')
                ->with($this->equalTo($expectedCreateResource))
                ->willReturn($resourceId);

        $repository->expects($this->once())
                ->method('Update')
                ->with($this->equalTo($expectedUpdateResource));

        $controller = $this->createController(repository: $repository, validator: $validator);
        $response = $controller->Create(request: $request, session: $this->session);

        $this->assertTrue($response->WasSuccessful());
        $this->assertEquals($resourceId, $response->ResourceId());
        $this->assertEmpty($response->Errors());
    }

    public function testWhenAddValidationFails()
    {
        $errors = ['something failed'];
        $repository = $this->createMock(IResourceRepository::class);
        $repository->expects($this->never())->method('Add');
        $repository->expects($this->never())->method('Update');

        $request = ResourceRequest::Example();
        $validator = $this->createMock(IResourceRequestValidator::class);
        $validator->expects($this->once())
                ->method('ValidateCreateRequest')
                ->with($this->anything())
                ->willReturn($errors);

        $controller = $this->createController(repository: $repository, validator: $validator);
        $response = $controller->Create(request: $request, session: $this->session);

        $this->assertFalse($response->WasSuccessful());
        $this->assertNull($response->ResourceId());
        $this->assertEquals($errors, $response->Errors());
    }

    public function testUpdatesResource()
    {
        $resourceId = 122;
        $request = ResourceRequest::Example();
        $expectedUpdateResource = new BookableResource(
            $resourceId,
            $request->name,
            $request->location,
            $request->contact,
            $request->notes,
            $request->minLength,
            $request->maxLength,
            $request->autoAssignPermissions,
            $request->requiresApproval,
            $request->allowMultiday,
            $request->maxParticipants,
            $request->minNoticeAdd,
            $request->maxNotice,
            $request->description,
            $request->scheduleId,
            minNoticeDelete: $request->minNoticeDelete,
            minNoticeUpdate: $request->minNoticeUpdate,
            bufferTime: $request->bufferTime,
            groupIds: $request->groupIds,
            resourceTypeId: $request->typeId
        );

        $expectedUpdateResource->SetSortOrder($request->sortOrder);
        $expectedUpdateResource->SetAdminGroupId($request->adminGroupId);
        $expectedUpdateResource->ChangeStatus($request->statusId, $request->statusReasonId);
        $attributes = [new AttributeValue($request->customAttributes[0]->attributeId, $request->customAttributes[0]->attributeValue)];
        $expectedUpdateResource->ChangeAttributes($attributes);
        $expectedUpdateResource->SetCheckin($request->requiresCheckIn, $request->autoReleaseMinutes);
        $expectedUpdateResource->SetColor($request->color);
        $expectedUpdateResource->SetCreditsPerSlot($request->creditsPerSlot);
        $expectedUpdateResource->SetPeakCreditsPerSlot($request->peakCreditsPerSlot);

        $validator = $this->createMock(IResourceRequestValidator::class);
        $validator->expects($this->once())
                ->method('ValidateUpdateRequest')
                ->with($this->equalTo($resourceId), $this->equalTo($request))
                ->willReturn([]);

        $repository = $this->createMock(IResourceRepository::class);
        $repository->expects($this->once())
                ->method('Update')
                ->with($this->equalTo($expectedUpdateResource));

        $repository->expects($this->once())
                ->method('LoadById')
                ->willReturnMap(
                    [
                        [$resourceId, $expectedUpdateResource]
                    ]
                );

        $controller = $this->createController(repository: $repository, validator: $validator);
        $response = $controller->Update(resourceId: $resourceId, request: $request, session: $this->session);

        $this->assertTrue($response->WasSuccessful());
        $this->assertEquals($resourceId, $response->ResourceId());
        $this->assertEmpty($response->Errors());
    }

    public function testWhenUpdateValidationFails()
    {
        $resourceId = 123;
        $errors = ['something failed'];
        $repository = $this->createMock(IResourceRepository::class);
        $repository->expects($this->never())->method('Add');
        $repository->expects($this->never())->method('Update');

        $request = ResourceRequest::Example();
        $validator = $this->createMock(IResourceRequestValidator::class);
        $validator->expects($this->once())
                ->method('ValidateUpdateRequest')
                ->with($this->anything(), $this->anything())
                ->willReturn($errors);

        $controller = $this->createController(repository: $repository, validator: $validator);
        $response = $controller->Update(resourceId: $resourceId, request: $request, session: $this->session);

        $this->assertFalse($response->WasSuccessful());
        $this->assertNull($response->ResourceId());
        $this->assertEquals($errors, $response->Errors());
    }

    public function testDeletesResource()
    {
        $resourceId = 998;
        $resource = new FakeBookableResource($resourceId);

        $validator = $this->createMock(IResourceRequestValidator::class);
        $validator->expects($this->once())
                ->method('ValidateDeleteRequest')
                ->with($this->equalTo($resourceId))
                ->willReturn([]);

        $repository = $this->createMock(IResourceRepository::class);
        $repository->expects($this->once())
                ->method('LoadById')
                ->with($this->equalTo($resourceId))
                ->willReturn($resource);

        $repository->expects($this->once())
                ->method('Delete')
                ->with($this->equalTo($resource));

        $controller = $this->createController(repository: $repository, validator: $validator);
        $response = $controller->Delete(resourceId: $resourceId, session: $this->session);

        $this->assertTrue($response->WasSuccessful());
        $this->assertEquals($resourceId, $response->ResourceId());
        $this->assertEmpty($response->Errors());
    }

    public function testWhenDeleteFails()
    {
        $resourceId = 998;
        $errors = ['error'];

        $validator = $this->createMock(IResourceRequestValidator::class);
        $validator->expects($this->once())
                ->method('ValidateDeleteRequest')
                ->with($this->equalTo($resourceId))
                ->willReturn($errors);

        $controller = $this->createController(validator: $validator);
        $response = $controller->Delete(resourceId: $resourceId, session: $this->session);

        $this->assertFalse($response->WasSuccessful());
        $this->assertEquals($errors, $response->Errors());
        $this->assertEmpty($response->ResourceId());
    }
}
