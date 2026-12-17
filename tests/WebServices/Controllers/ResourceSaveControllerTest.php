<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'WebServices/Controllers/ResourceSaveController.php');

use LibreBooking\Domain\Attribute\AttributeValues;
use LibreBooking\Domain\Attribute\AttributeCategory;

class ResourceSaveControllerTest extends TestBase
{
    /**
     * @var ResourceSaveController
     */
    private $controller;

    /**
     * @var WebServiceUserSession
     */
    private $session;

    private IResourceRepository&\PHPUnit\Framework\MockObject\MockObject $repository;

    private IResourceRequestValidator&\PHPUnit\Framework\MockObject\MockObject $validator;

    private FakeAttributeService $attributeService;

    public function setUp(): void
    {
        $this->validator = $this->createMock('IResourceRequestValidator');
        $this->repository = $this->createMock('IResourceRepository');
        $this->session = new FakeWebServiceUserSession(1);
        $this->attributeService = new FakeAttributeService();
        $this->attributeService->_ByCategory[AttributeCategory::Resource->value] = [FakeAttributeService::ResourceAttribute(id: 1)];
        $this->controller = new ResourceSaveController(repository: $this->repository, validator: $this->validator, attributeService: $this->attributeService);

        parent::setup();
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
        $this->repository->expects($this->once())->method('Add')->willReturn($resourceId);
        $this->repository->expects($this->once())->method('Update')
            ->with($this->callback(fn (BookableResource $resource) => $resource->GetAdminGroupId() === $adminGroupId));

        $result = $this->controller->Create(request: $request, session: $this->session);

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
        $this->repository->expects($this->once())->method('LoadById')->with($resourceId)->willReturn($oldResource);
        $this->repository->expects($this->once())->method('Update')
            ->with($this->callback(fn (BookableResource $resource) => $resource->GetAdminGroupId() === $expectedAdminGroupId));

        $result = $this->controller->Update(resourceId: $resourceId, request: $request, session: $this->session);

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
        $expectedUpdateResource->ChangeAttributeValues(values: AttributeValues::fromArray(values: [
            $request->customAttributes[0]->attributeId => $request->customAttributes[0]->attributeValue,
        ]));
        $expectedUpdateResource->SetCheckin($request->requiresCheckIn, $request->autoReleaseMinutes);
        $expectedUpdateResource->SetColor($request->color);
        $expectedUpdateResource->SetCreditsPerSlot($request->creditsPerSlot);
        $expectedUpdateResource->SetPeakCreditsPerSlot($request->peakCreditsPerSlot);

        $this->validator->expects($this->once())
                ->method('ValidateCreateRequest')
                ->with($this->equalTo($request))
                ->willReturn([]);

        $this->repository->expects($this->once())
                ->method('Add')
                ->with($this->equalTo($expectedCreateResource))
                ->willReturn($resourceId);

        $this->repository->expects($this->once())
                ->method('Update')
                ->with($this->equalTo($expectedUpdateResource));

        $response = $this->controller->Create($request, $this->session);

        $this->assertTrue($response->WasSuccessful());
        $this->assertEquals($resourceId, $response->ResourceId());
        $this->assertEmpty($response->Errors());
    }

    public function testWhenAddValidationFails()
    {
        $errors = ['something failed'];
        $this->repository->expects($this->never())->method('Add');
        $this->repository->expects($this->never())->method('Update');

        $request = ResourceRequest::Example();
        $this->validator->expects($this->once())
                ->method('ValidateCreateRequest')
                ->with($this->anything())
                ->willReturn($errors);

        $response = $this->controller->Create($request, $this->session);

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
        $expectedUpdateResource->ChangeAttributeValues(values: AttributeValues::fromArray(values: [
            $request->customAttributes[0]->attributeId => $request->customAttributes[0]->attributeValue,
        ]));
        $expectedUpdateResource->SetCheckin($request->requiresCheckIn, $request->autoReleaseMinutes);
        $expectedUpdateResource->SetColor($request->color);
        $expectedUpdateResource->SetCreditsPerSlot($request->creditsPerSlot);
        $expectedUpdateResource->SetPeakCreditsPerSlot($request->peakCreditsPerSlot);

        $this->validator->expects($this->once())
                ->method('ValidateUpdateRequest')
                ->with($this->equalTo($resourceId), $this->equalTo($request))
                ->willReturn([]);

        $this->repository->expects($this->once())
                ->method('Update')
                ->with($this->equalTo($expectedUpdateResource));

        $this->repository->expects($this->once())
                ->method('LoadById')
                ->willReturnMap(
                    [
                        [$resourceId, new FakeBookableResource($resourceId)]
                    ]
                );

        $response = $this->controller->Update($resourceId, $request, $this->session);

        $this->assertTrue($response->WasSuccessful());
        $this->assertEquals($resourceId, $response->ResourceId());
        $this->assertEmpty($response->Errors());
    }

    public function testTheApiUpdateChangesOnlySentAttributes(): void
    {
        $this->attributeService->_ByCategory[AttributeCategory::Resource->value] = [
            FakeAttributeService::ResourceAttribute(id: 1),
            FakeAttributeService::ResourceAttribute(id: 2),
        ];
        $oldResource = new FakeBookableResource(122);
        $oldResource->WithAttributeValues(values: AttributeValues::fromArray(values: [1 => 'old', 2 => 'kept']));
        $updated = $this->UpdateAndCaptureResource(oldResource: $oldResource, request: ResourceRequest::Example());

        $this->assertSame('attribute value', $updated->GetAttributeValue(1));
        $this->assertSame('kept', $updated->GetAttributeValue(2));
    }

    public function testTheApiClearsAValueSentBlank(): void
    {
        $oldResource = new FakeBookableResource(122);
        $oldResource->WithAttributeValues(values: AttributeValues::fromArray(values: [1 => 'old']));
        $request = ResourceRequest::Example();
        $request->customAttributes = [new AttributeValueRequest(1, '')];
        $updated = $this->UpdateAndCaptureResource(oldResource: $oldResource, request: $request);

        $this->assertNull($updated->GetAttributeValue(1));
    }

    private function UpdateAndCaptureResource(BookableResource $oldResource, ResourceRequest $request): BookableResource
    {
        $updated = null;
        $this->validator->method('ValidateUpdateRequest')->willReturn([]);
        $this->repository->method('LoadById')->willReturn($oldResource);
        $this->repository->expects($this->once())->method('Update')->willReturnCallback(function (BookableResource $resource) use (&$updated): void {
            $updated = $resource;
        });

        $this->controller->Update(resourceId: 122, request: $request, session: $this->session);

        $this->assertInstanceOf(BookableResource::class, $updated);

        return $updated;
    }

    public function testWhenUpdateValidationFails()
    {
        $resourceId = 123;
        $errors = ['something failed'];
        $this->repository->expects($this->never())->method('Add');
        $this->repository->expects($this->never())->method('Update');

        $request = ResourceRequest::Example();
        $this->validator->expects($this->once())
                ->method('ValidateUpdateRequest')
                ->with($this->anything(), $this->anything())
                ->willReturn($errors);

        $response = $this->controller->Update($resourceId, $request, $this->session);

        $this->assertFalse($response->WasSuccessful());
        $this->assertNull($response->ResourceId());
        $this->assertEquals($errors, $response->Errors());
    }

    public function testDeletesResource()
    {
        $resourceId = 998;
        $resource = new FakeBookableResource($resourceId);

        $this->validator->expects($this->once())
                ->method('ValidateDeleteRequest')
                ->with($this->equalTo($resourceId))
                ->willReturn([]);

        $this->repository->expects($this->once())
                ->method('LoadById')
                ->with($this->equalTo($resourceId))
                ->willReturn($resource);

        $this->repository->expects($this->once())
                ->method('Delete')
                ->with($this->equalTo($resource));

        $response = $this->controller->Delete($resourceId, $this->session);

        $this->assertTrue($response->WasSuccessful());
        $this->assertEquals($resourceId, $response->ResourceId());
        $this->assertEmpty($response->Errors());
    }

    public function testWhenDeleteFails()
    {
        $resourceId = 998;
        $errors = ['error'];

        $this->validator->expects($this->once())
                ->method('ValidateDeleteRequest')
                ->with($this->equalTo($resourceId))
                ->willReturn($errors);

        $response = $this->controller->Delete($resourceId, $this->session);

        $this->assertFalse($response->WasSuccessful());
        $this->assertEquals($errors, $response->Errors());
        $this->assertEmpty($response->ResourceId());
    }
}
