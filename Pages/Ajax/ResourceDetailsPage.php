<?php

require_once(ROOT_DIR . 'Pages/SecurePage.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');

use LibreBooking\Application\Attribute\AttributeViewerAccess;
use LibreBooking\Domain\Attribute\AttributeCategory;

class ResourceDetailsPage extends Page implements IResourceDetailsPage
{
    /**
     * @var \ResourceDetailsPresenter
     */
    private $presenter;

    public function __construct()
    {
        parent::__construct('', 1);
        $this->presenter = new ResourceDetailsPresenter($this, new ResourceRepository(), new AttributeService(new AttributeRepository()));
    }

    public function PageLoad()
    {
        $this->presenter->PageLoad(viewer: ServiceLocator::GetServer()->GetUserSession());

        $this->Display('Ajax/resource_popup.tpl');
    }

    public function BindResource(BookableResource $resource)
    {
        $this->Set('resourceName', $resource->GetName());
        $this->Set('description', $resource->GetDescription());
        $this->Set('notes', $resource->GetNotes());
        $this->Set('contactInformation', $resource->GetContact());
        $this->Set('locationInformation', $resource->GetLocation());
        $this->Set('allowMultiday', $resource->GetAllowMultiday());
        $this->Set('minimumDuration', $resource->GetMinLength());
        $this->Set('maximumDuration', $resource->GetMaxLength());

        $this->Set('maxParticipants', $resource->GetMaxParticipants());
        $this->Set('maximumNotice', $resource->GetMaxNotice());
        $this->Set('minimumNotice', $resource->GetMinNoticeAdd());
        $this->Set('requiresApproval', $resource->GetRequiresApproval());
        $this->Set('autoAssign', $resource->GetAutoAssign());
        $this->Set('color', $resource->GetColor());
        $this->Set('textColor', $resource->GetTextColor());
        $this->Set('autoReleaseMinutes', $resource->GetAutoReleaseMinutes());
        $this->Set('isCheckInEnabled', $resource->IsCheckInEnabled());
        $this->Set('creditsEnabled', Configuration::Instance()->GetKey(ConfigKeys::CREDITS_ENABLED, new BooleanConverter()));
        $this->Set('peakCredits', $resource->GetPeakCreditsPerSlot());
        $this->Set('offPeakCredits', $resource->GetCreditsPerSlot());

        if ($resource->HasImage()) {
            $this->Set('imageUrl', $resource->GetImage());
            $this->Set('images', $resource->GetImages());
        }
    }

    public function BindAttributes($attributes)
    {
        $this->Set('Attributes', $attributes);
    }

    public function GetResourceId()
    {
        return (int)ServiceLocator::GetServer()->GetQuerystring(QueryStringKeys::RESOURCE_ID);
    }

    /**
     * @param ResourceType $resourceType
     * @param list<array{definition: CustomAttribute, value: ?string}> $attributes
     */
    public function BindResourceType(ResourceType $resourceType, $attributes)
    {
        $this->Set('resourceType', $resourceType->Name());
        $this->Set('ResourceTypeAttributes', $attributes);
    }
}

interface IResourceDetailsPage
{
    /**
     * @param BookableResource $resource
     */
    public function BindResource(BookableResource $resource);

    /**
     * @param list<array{definition: CustomAttribute, value: ?string}> $attributes
     */
    public function BindAttributes($attributes);

    /**
     * @param ResourceType $resourceType
     * @param list<array{definition: CustomAttribute, value: ?string}> $attributes
     */
    public function BindResourceType(ResourceType $resourceType, $attributes);

    /**
     * @return int
     */
    public function GetResourceId();
}

class ResourceDetailsPresenter
{
    /**
     * @var IResourceRepository
     */
    private $resourceRepository;

    /**
     * @var IResourceDetailsPage
     */
    private $page;

    /**
     * @var IAttributeService
     */
    private $attributeService;

    /**
     * @param IResourceDetailsPage $page
     * @param IResourceRepository $resourceRepository
     * @param IAttributeService $attributeService
     */
    public function __construct(IResourceDetailsPage $page, IResourceRepository $resourceRepository, IAttributeService $attributeService)
    {
        $this->page = $page;
        $this->resourceRepository = $resourceRepository;
        $this->attributeService = $attributeService;
    }

    /**
     * @param UserSession|null $viewer who opened the popup; anonymous on a public schedule
     */
    public function PageLoad(?UserSession $viewer)
    {
        $resourceId = $this->page->GetResourceId();
        $resource = $this->resourceRepository->LoadById($resourceId);
        $this->page->BindResource($resource);
        $viewerAccess = new AttributeViewerAccess();

        $attributeList = $this->attributeService->GetAttributes(AttributeCategory::Resource->value, $resourceId);
        $this->page->BindAttributes($attributeList->GetAttributes(
            entityId: $resourceId,
            viewer: $viewerAccess->forResource(viewer: $viewer, resource: $resource),
            subject: $resource->AttributeSubject(),
        ));

        if ($resource->HasResourceType()) {
            $resourceTypeId = $resource->GetResourceTypeId();
            $resourceType = $this->resourceRepository->LoadResourceType($resourceTypeId);
            $attributeList = $this->attributeService->GetAttributes(AttributeCategory::ResourceType->value, $resourceTypeId);

            $this->page->BindResourceType(resourceType: $resourceType, attributes: $attributeList->GetAttributes(
                entityId: $resourceTypeId,
                viewer: $viewerAccess->forResourceType(viewer: $viewer),
            ));
        }
    }
}
