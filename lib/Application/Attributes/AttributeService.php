<?php

require_once(ROOT_DIR . 'lib/Common/Helpers/StopWatch.php');

use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeSubject;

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
        $subject = null;
        $access = [];
        $accessFor = function (int $userId) use ($userSession, &$access): AccessContext {
            // The authorization service can be a plugin, whose parameter names
            // are its own: this call stays positional.
            return $access[$userId] ??= new AccessContext(
                isOwner: $this->CanReserveFor(userSession: $userSession, requestedUserId: $userId),
                isAdmin: $this->GetAuthorizationService()->IsAdminFor($userSession, $userId)
            );
        };

        foreach ($customAttributes as $attribute) {
            $definition = $attribute->Definition();
            if (!$definition->scope->isEmpty()) {
                $subject ??= $this->ReservationSubject(userSession: $userSession, requestedUserId: (int)$requestedUserId, requestedResourceIds: $requestedResourceIds);
                if (!$definition->scope->appliesTo(subject: $subject)) {
                    continue;
                }
            }

            if (!$definition->access->canView(context: $accessFor((int)$requestedUserId))) {
                continue;
            }

            $showStoredValue = !$checkStoredOwner || $definition->access->canView(context: $accessFor((int)$ownerId));
            $attributes[] = new LBAttribute(
                attributeDefinition: $attribute,
                value: $showStoredValue ? $reservationView->GetAttributeValue(attributeId: $attribute->Id()) : null
            );
        }

        return $attributes;
    }

    private function CanReserveFor(UserSession $userSession, $requestedUserId)
    {
        return $userSession->UserId == $requestedUserId || $this->GetAuthorizationService()->CanReserveFor($userSession, $requestedUserId);
    }

    /**
     * The reservation as the scope sees it: the owner when the user may book for them,
     * and the requested resources the user may book, with their types and schedules.
     *
     * @param int[] $requestedResourceIds
     */
    private function ReservationSubject(UserSession $userSession, int $requestedUserId, array $requestedResourceIds): AttributeSubject
    {
        $allowed = $this->GetAllowedResources($userSession);
        $resources = array_values(array_filter(
            array: array_map(callback: static fn ($id) => $allowed[$id] ?? null, array: $requestedResourceIds),
            callback: static fn ($resource): bool => $resource !== null
        ));

        return AttributeSubject::forReservation(
            ownerId: $requestedUserId > 0 && $this->CanReserveFor(userSession: $userSession, requestedUserId: $requestedUserId) ? $requestedUserId : null,
            resourceIds: array_map(callback: static fn (ResourceDto $resource): int => (int)$resource->GetId(), array: $resources),
            resourceTypeIds: array_values(array_filter(array: array_map(callback: static fn (ResourceDto $resource): ?int => $resource->GetResourceTypeId() === null ? null : (int)$resource->GetResourceTypeId(), array: $resources))),
            scheduleIds: array_map(callback: static fn (ResourceDto $resource): int => (int)$resource->GetScheduleId(), array: $resources)
        );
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
