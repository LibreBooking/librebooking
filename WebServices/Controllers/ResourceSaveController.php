<?php

require_once(ROOT_DIR . 'WebServices/Requests/Resource/ResourceRequest.php');
require_once(ROOT_DIR . 'WebServices/Validators/ResourceRequestValidator.php');
require_once(ROOT_DIR . 'Domain/Access/ResourceRepository.php');

use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeValues;
use LibreBooking\Domain\Attribute\AttributeCategory;

interface IResourceSaveController
{
    /**
     * @param ResourceRequest $request
     * @param WebServiceUserSession $session
     * @return ResourceControllerResult
     */
    public function Create($request, $session);

    /**
     * @param int $resourceId
     * @param ResourceRequest $request
     * @param WebServiceUserSession $session
     * @return ResourceControllerResult
     */
    public function Update($resourceId, $request, $session);

    /**
     * @param int $resourceId
     * @param WebServiceUserSession $session
     * @return ResourceControllerResult
     */
    public function Delete($resourceId, $session);
}

class ResourceSaveController implements IResourceSaveController
{
    /**
     * @var IResourceRepository
     */
    private $repository;

    public function __construct(
        IResourceRepository $repository,
        private readonly IResourceRequestValidator $validator,
        private readonly IAttributeService $attributeService,
    ) {
        $this->repository = $repository;
    }

    public function Create($request, $session)
    {
        $errors = $this->validator->ValidateCreateRequest($request);
        if (!empty($errors)) {
            return new ResourceControllerResult(null, $errors);
        }

        $newResource = BookableResource::CreateNew(
            $request->name,
            $request->scheduleId,
            $request->autoAssignPermissions,
            $request->sortOrder
        );
        $resourceId = $this->repository->Add($newResource);

        $resource = $this->BuildResource(request: $request, resourceId: $resourceId, stored: AttributeValues::fromList(values: []));
        $this->repository->Update($resource);

        return new ResourceControllerResult($resourceId, null);
    }

    public function Update($resourceId, $request, $session)
    {
        $errors = $this->validator->ValidateUpdateRequest($resourceId, $request);
        if (!empty($errors)) {
            return new ResourceControllerResult(null, $errors);
        }
        $oldResource = $this->repository->LoadById($resourceId);
        $resource = $this->BuildResource(request: $request, resourceId: $resourceId, stored: $oldResource->AttributeValues());
        $resource->SetImages($oldResource->GetImages());
        if (!$request->HasAdminGroupId()) {
            $resource->SetAdminGroupId($oldResource->GetAdminGroupId());
        }
        $this->repository->Update($resource);

        return new ResourceControllerResult($resourceId);
    }

    /**
     * @param int $resourceId
     * @param WebServiceUserSession $session
     * @return ResourceControllerResult
     */
    public function Delete($resourceId, $session)
    {
        $errors = $this->validator->ValidateDeleteRequest($resourceId);
        if (!empty($errors)) {
            return new ResourceControllerResult(null, $errors);
        }
        $resource = $this->repository->LoadById($resourceId);
        $this->repository->Delete($resource);

        return new ResourceControllerResult($resourceId);
    }

    /**
     * @param ResourceRequest $request
     * @param int $resourceId
     * @param AttributeValues $stored the values the resource has now, so that a value the request does not send is kept
     * @return BookableResource
     */
    private function BuildResource($request, $resourceId, AttributeValues $stored)
    {
        $resource = new BookableResource(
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
            minNoticeAdd: $request->minNoticeAdd,
            maxNotice: $request->maxNotice,
            description: $request->description,
            scheduleId: $request->scheduleId,
            minNoticeDelete: $request->minNoticeDelete,
            minNoticeUpdate: $request->minNoticeUpdate,
            bufferTime: $request->bufferTime,
            groupIds: $request->groupIds,
            resourceTypeId: $request->typeId,
        );
        $resource->SetSortOrder($request->sortOrder);
        if ($request->HasAdminGroupId()) {
            $resource->SetAdminGroupId($request->adminGroupId);
        }

        $submitted = AttributeValueRequest::ToSubmitted(requests: $request->GetCustomAttributes());
        $resource->WithAttributeValues(values: $stored);
        $resource->ChangeAttributeValues(values: $this->attributeService->ApplyEdit(
            category: AttributeCategory::Resource->value,
            subject: $resource->AttributeSubject(),
            access: AccessContext::admin(),
            stored: $stored,
            submitted: $submitted,
        ));

        if (isset($request->statusId)) {
            $resource->ChangeStatus($request->statusId, $request->statusReasonId);
        }

        $resource->SetCheckin($request->requiresCheckIn, $request->autoReleaseMinutes);
        $resource->SetColor($request->color);
        $resource->SetCreditsPerSlot($request->creditsPerSlot);
        $resource->SetPeakCreditsPerSlot($request->peakCreditsPerSlot);
        if (isset($request->maxConcurrentReservations)) {
            $resource->SetMaxConcurrentReservations(intval($request->maxConcurrentReservations));
        }

        return $resource;
    }
}

class ResourceControllerResult
{
    public function __construct(private $resourceId, private $errors = [])
    {
    }

    /**
     * @return bool
     */
    public function WasSuccessful()
    {
        return !empty($this->resourceId) && empty($this->errors);
    }

    /**
     * @return int
     */
    public function ResourceId()
    {
        return $this->resourceId;
    }

    /**
     * @return string[]
     */
    public function Errors()
    {
        return $this->errors;
    }
}
