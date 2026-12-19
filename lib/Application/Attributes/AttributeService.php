<?php

require_once(ROOT_DIR . 'lib/Common/Helpers/StopWatch.php');

interface IAttributeService
{
    /**
     * @abstract
     * @param $category CustomAttributeCategory|int
     * @param $entityIds array|int[]|int
     * @return IEntityAttributeList
     */
    public function GetAttributes($category, $entityIds = []);

    /**
     * @param $category int|CustomAttributeCategory
     * @param $attributeValues AttributeValue[]|array
     * @param $entityIds int[]
     * @param bool $ignoreEmpty
     * @param bool $isAdmin
     * @return AttributeServiceValidationResult
     */
    public function Validate($category, $attributeValues, $entityIds = [], $ignoreEmpty = false, $isAdmin = false);

    /**
     * Drops the values of admin only attributes. Use it before saving values
     * submitted by someone who is not an administrator, such as a user editing
     * their own profile.
     *
     * @param int|CustomAttributeCategory $category
     * @param AttributeValue[] $attributeValues
     * @return AttributeValue[]
     */
    public function RemoveAdminOnlyValues($category, $attributeValues): array;

    /**
     * @param $category int|CustomAttributeCategory
     * @return array|CustomAttribute[]
     */
    public function GetByCategory($category);

    /**
     * @param $attributeId int
     * @return CustomAttribute
     */
    public function GetById($attributeId);

    /**
     * @param UserSession $userSession
     * @param ReservationView $reservationView
     * @param int $requestedUserId
     * @param int[] $requestedResourceIds
     * @return LBAttribute[]
     */
    public function GetReservationAttributes(UserSession $userSession, ReservationView $reservationView, $requestedUserId = 0, $requestedResourceIds = []): array;
}

class AttributeService implements IAttributeService
{
    /**
     * @var IAttributeRepository
     */
    private $attributeRepository;

    /**
     * @var IAuthorizationService
     */
    private $authorizationService;

    /**
     * @var IResourceService
     */
    private $resourceService;

    /**
     * @var ResourceDto[] indexed by resourceId
     */
    private $allowedResources;
    /**
     * @var IPermissionService|null
     */
    private $permissionService;

    /**
     * @param IAttributeRepository $attributeRepository
     * @param IPermissionService|null $permissionService
     */
    public function __construct(IAttributeRepository $attributeRepository, $permissionService = null)
    {
        $this->attributeRepository = $attributeRepository;
        $this->permissionService = $permissionService;
    }

    /**
     * @return IAuthorizationService
     */
    public function GetAuthorizationService()
    {
        if ($this->authorizationService == null) {
            $this->authorizationService = PluginManager::Instance()->LoadAuthorization();
        }

        return $this->authorizationService;
    }

    public function SetAuthorizationService(IAuthorizationService $authorizationService)
    {
        $this->authorizationService = $authorizationService;
    }

    /**
     * @return IResourceService
     */
    public function GetResourceService()
    {
        if ($this->resourceService == null) {
            $permissionService = empty($this->permissionService) ? PluginManager::Instance()->LoadPermission() : $this->permissionService;
            $this->resourceService = new ResourceService(
                new ResourceRepository(),
                $permissionService,
                $this,
                new UserRepository(),
                new AccessoryRepository()
            );
        }

        return $this->resourceService;
    }

    public function SetResourceService(IResourceService $resourceService)
    {
        $this->resourceService = $resourceService;
    }

    public function GetAttributes($category, $entityIds = [])
    {
        if (!is_array($entityIds) && !empty($entityIds)) {
            $entityIds = [$entityIds];
        }

        $attributeList = new AttributeList();
        $attributes = $this->attributeRepository->GetByCategory($category);

        $stopwatch = new StopWatch();
        $stopwatch->Start();
        $values = $this->attributeRepository->GetEntityValues($category, $entityIds);

        foreach ($attributes as $attribute) {
            $attributeList->AddDefinition($attribute);
        }

        foreach ($values as $value) {
            $attributeList->AddValue($value);
        }
        $stopwatch->Stop();

        Log::Debug('Took %d seconds to load custom attributes for category %s', $stopwatch->GetTotalSeconds(), $category);

        return $attributeList;
    }

    public function Validate($category, $attributeValues, $entityIds = [], $ignoreEmpty = false, $isAdmin = false)
    {
        $isValid = true;
        $errors = [];
        $invalidAttributes = [];

        $entityIds = is_array($entityIds) ? $entityIds : [$entityIds];

        $resources = Resources::GetInstance();

        $values = [];
        foreach ($attributeValues as $av) {
            $values[$av->AttributeId] = $av->Value;
        }

        $attributes = $this->attributeRepository->GetByCategory($category);
        foreach ($attributes as $attribute) {
            if (!empty($entityIds) &&
                (($attribute->UniquePerEntity() && count(array_intersect($entityIds, $attribute->EntityIds())) == 0) ||
                ($attribute->HasSecondaryEntities() && count(array_intersect($entityIds, $attribute->SecondaryEntityIds())) == 0))) {
                continue;
            }

            if ($attribute->AdminOnly() && !$isAdmin) {
                continue;
            }

            if (!$attribute->Required() && !array_key_exists($attribute->Id(), $values)) {
                continue;
            }

            $value = trim($values[$attribute->Id()] ?? '');
            $label = $attribute->Label();

            // Not empty(): '0' is a value, and must be checked like any other.
            if ($value === '' && ($ignoreEmpty || $isAdmin)) {
                continue;
            }

            if (!$attribute->SatisfiesRequired($value)) {
                $isValid = false;
                $error = $resources->GetString('CustomAttributeRequired', $label);
                $errors[] = $error;
                $invalidAttributes[] = new InvalidAttribute($attribute, $error);
            }

            if ($value !== '' && !$attribute->SatisfiesConstraint($value)) {
                $isValid = false;
                $error = $resources->GetString('CustomAttributeInvalid', $label);
                $errors[] = $error;
                $invalidAttributes[] = new InvalidAttribute($attribute, $error);
            }
        }

        return new AttributeServiceValidationResult($isValid, $errors, $invalidAttributes);
    }

    public function RemoveAdminOnlyValues($category, $attributeValues): array
    {
        if (empty($attributeValues)) {
            return [];
        }

        $adminOnlyIds = [];
        foreach ($this->attributeRepository->GetByCategory($category) as $attribute) {
            if ($attribute->AdminOnly()) {
                $adminOnlyIds[] = (int)$attribute->Id();
            }
        }

        return array_values(array_filter(
            array: $attributeValues,
            callback: static fn (AttributeValue $value): bool => !in_array(
                needle: (int)$value->AttributeId,
                haystack: $adminOnlyIds,
                strict: true,
            ),
        ));
    }

    public function GetByCategory($category)
    {
        return $this->attributeRepository->GetByCategory($category);
    }

    public function GetById($attributeId)
    {
        return $this->attributeRepository->LoadById($attributeId);
    }

    public function GetReservationAttributes(UserSession $userSession, ReservationView $reservationView, $requestedUserId = 0, $requestedResourceIds = []): array
    {
        if ($requestedUserId == 0) {
            $requestedUserId = $reservationView->OwnerId;
        }
        if (empty($requestedResourceIds)) {
            foreach ($reservationView->Resources as $resource) {
                $requestedResourceIds[] = $resource->Id();
            }
        }

        // The edit form asks for the attributes of the user it has selected,
        // who decides which fields are shown. A value that is already stored
        // belongs to the reservation's owner: it is only filled in when the
        // owner's rules show it too.
        $ownerId = $reservationView->OwnerId;
        $checkStoredOwner = !empty($ownerId) && $requestedUserId != $ownerId;

        $attributes = [];
        $customAttributes = $this->GetByCategory(CustomAttributeCategory::RESERVATION);
        foreach ($customAttributes as $attribute) {
            $secondaryCategory = $attribute->SecondaryCategory();
            if (empty($secondaryCategory) ||
                    (
                        $secondaryCategory == CustomAttributeCategory::USER &&
                            $this->AvailableForUser($userSession, $requestedUserId, $secondaryCategory, $attribute) ||
                    (($secondaryCategory == CustomAttributeCategory::RESOURCE || $secondaryCategory == CustomAttributeCategory::RESOURCE_TYPE)
                            && $this->AvailableForResource($userSession, $secondaryCategory, $attribute, $requestedResourceIds))
                    )
            ) {
                if ($this->CanViewAttributeOf(userSession: $userSession, attribute: $attribute, userId: $requestedUserId)) {
                    $showStoredValue = !$checkStoredOwner
                        || $this->CanViewAttributeOf(userSession: $userSession, attribute: $attribute, userId: $ownerId);
                    $attributes[] = new LBAttribute(
                        attributeDefinition: $attribute,
                        value: $showStoredValue ? $reservationView->GetAttributeValue(attributeId: $attribute->Id()) : null
                    );
                }
            }
        }

        return $attributes;
    }

    /**
     * The private and admin only rules for an attribute of a reservation
     * that belongs to the given user.
     *
     * @param int $userId
     */
    private function CanViewAttributeOf(UserSession $userSession, CustomAttribute $attribute, $userId): bool
    {
        $viewableForPrivate = !$attribute->IsPrivate()
            || $this->CanReserveFor(userSession: $userSession, requestedUserId: $userId);
        $viewableForAdmin = !$attribute->AdminOnly() || $this->GetAuthorizationService()->IsAdminFor($userSession, $userId);

        return $viewableForPrivate && $viewableForAdmin;
    }

    private function CanReserveFor(UserSession $userSession, $requestedUserId)
    {
        return $userSession->UserId == $requestedUserId || $this->GetAuthorizationService()->CanReserveFor($userSession, $requestedUserId);
    }

    /**
     * @param UserSession $userSession
     * @param int $requestedUserId
     * @param CustomAttributeCategory|int $secondaryCategory
     * @param CustomAttribute $attribute
     * @return bool
     */
    private function AvailableForUser(UserSession $userSession, $requestedUserId, $secondaryCategory, $attribute)
    {
        return $secondaryCategory == CustomAttributeCategory::USER &&
            in_array($requestedUserId, $attribute->SecondaryEntityIds()) &&
            $this->CanReserveFor($userSession, $requestedUserId);
    }

    /**
     * @param UserSession $userSession
     * @param CustomAttributeCategory|int $secondaryCategory
     * @param CustomAttribute $attribute
     * @param int[] $requestedResourceIds
     * @return bool
     */
    private function AvailableForResource($userSession, $secondaryCategory, $attribute, $requestedResourceIds)
    {
        if ($secondaryCategory == CustomAttributeCategory::RESOURCE || $secondaryCategory == CustomAttributeCategory::RESOURCE_TYPE) {
            if ($secondaryCategory == CustomAttributeCategory::RESOURCE) {
                $applies = array_intersect($attribute->SecondaryEntityIds(), $requestedResourceIds);
                $allowed = array_intersect($attribute->SecondaryEntityIds(), array_keys($this->GetAllowedResources($userSession)));

                Log::Debug('applies %s allowed %s, ids %s requested %s', count($applies), count($allowed), join(',', $attribute->SecondaryEntityIds()), join(',', $requestedResourceIds));

                return count($applies) > 0 && count($allowed) > 0;
            }

            if ($secondaryCategory == CustomAttributeCategory::RESOURCE_TYPE) {
                $allowedResources = $this->GetAllowedResources($userSession);

                foreach ($requestedResourceIds as $resourceId) {
                    if (array_key_exists($resourceId, $allowedResources)) {
                        $resource = $allowedResources[$resourceId];

                        if (in_array($resource->GetResourceType(), $attribute->SecondaryEntityIds())) {
                            return true;
                        }
                    }
                }

                return false;
            }
        }

        return true;
    }

    private function GetAllowedResources($userSession)
    {
        if ($this->allowedResources == null) {
            $this->allowedResources = [];
            $resources = $this->GetResourceService()->GetAllResources(false, $userSession);
            foreach ($resources as $resource) {
                $this->allowedResources[$resource->GetId()] = $resource;
            }
        }

        return $this->allowedResources;
    }
}


class AttributeServiceValidationResult
{
    private bool $isValid;

    /**
     * @var string[]
     */
    private $errors;

    /**
     * @var InvalidAttribute[]
     */
    private $invalidAttributes;

    /**
     * @param string[] $errors
     * @param InvalidAttribute[] $invalidAttributes
     */
    public function __construct(bool $isValid, $errors, $invalidAttributes = [])
    {
        $this->isValid = $isValid;
        $this->errors = $errors;
        $this->invalidAttributes = $invalidAttributes;
    }

    public function IsValid(): bool
    {
        return $this->isValid;
    }

    /**
     * @return string[]
     */
    public function Errors()
    {
        return $this->errors;
    }

    /**
     * @return InvalidAttribute[]
     */
    public function InvalidAttributes()
    {
        return $this->invalidAttributes;
    }
}

class InvalidAttribute
{
    /**
     * @var CustomAttribute
     */
    public $Attribute;

    /**
     * @var string
     */
    public $Error;

    public function __construct(CustomAttribute $attribute, $error)
    {
        $this->Attribute = $attribute;
        $this->Error = $error;
    }
}
