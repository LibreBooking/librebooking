<?php

require_once(ROOT_DIR . 'lib/Common/Helpers/StopWatch.php');

use LibreBooking\Application\Attribute\AttributeViewerAccess;
use LibreBooking\Domain\Attribute\SubmittedAttributeValues;
use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeCheck;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeEdit;
use LibreBooking\Domain\Attribute\AttributeErrorReason;
use LibreBooking\Domain\Attribute\AttributeSubject;
use LibreBooking\Domain\Attribute\AttributeValues;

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
     * Adapter onto Check() for a single entity (none for a new one); $isAdmin
     * decides edit rights and whether required values may be left empty. A
     * value equal to the stored value of the user, resource or resource type
     * is not type-checked.
     *
     * @param $category int|CustomAttributeCategory
     * @param array<int, string|null> $attributeValues submitted values by attribute id
     * @param $entityIds int[]
     * @param bool $isAdmin
     * @param AttributeSubject|null $subject checks against this subject
     *                                       instead of the one built from
     *                                       $entityIds, for an entity the
     *                                       save changes or creates
     * @return AttributeServiceValidationResult
     */
    public function Validate($category, $attributeValues, $entityIds = [], $isAdmin = false, ?AttributeSubject $subject = null);

    /**
     * Checks submitted values against the attributes of a category
     * (see LibreBooking\Domain\Attribute\AttributeCheck).
     *
     * @param int $category
     * @param AttributeValues|null $stored the stored values; a submitted value
     *                                     equal to its stored value is kept
     *                                     without a type check
     */
    public function Check(int $category, AttributeSubject $subject, AccessContext $access, SubmittedAttributeValues $submitted, ?AttributeValues $stored = null): AttributeServiceValidationResult;

    /**
     * The values a save stores: the edit rule (see
     * LibreBooking\Domain\Attribute\AttributeEdit) over the attributes of a
     * category.
     *
     * @param int $category
     */
    public function ApplyEdit(int $category, AttributeSubject $subject, AccessContext $access, AttributeValues $stored, SubmittedAttributeValues $submitted): AttributeValues;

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
     * @return list<array{definition: CustomAttribute, value: ?string, readonly: bool}> the attributes the form shows, with the values it may fill in;
     *                                                                        readonly when the user may see but not change it
     */
    public function GetReservationAttributes(UserSession $userSession, ReservationView $reservationView, $requestedUserId = 0, $requestedResourceIds = []): array;

    /**
     * A user who does not exist yet, with the given groups and the default
     * groups that every new account gets (see UserRepository::Add).
     *
     * @param int[] $groupIds
     */
    public function NewUserSubject(array $groupIds = []): AttributeSubject;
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
     * @var array<int, list<int>> by user id, loaded when a scope needs them
     */
    private array $groupIds = [];

    /**
     * @var list<int>|null loaded when a new user's subject is first needed
     */
    private ?array $defaultGroupIds = null;

    /**
     * @param IAttributeRepository $attributeRepository
     * @param IPermissionService|null $permissionService
     */
    public function __construct(
        IAttributeRepository $attributeRepository,
        $permissionService = null,
        private ?IUserRepository $userRepository = null,
        private ?IGroupViewRepository $groupRepository = null,
        private ?IResourceRepository $resourceRepository = null
    ) {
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

        foreach ($values as $entityId => $entityValues) {
            $attributeList->AddValues(entityId: $entityId, values: $entityValues);
        }
        $stopwatch->Stop();

        Log::Debug('Took %d seconds to load custom attributes for category %s', $stopwatch->GetTotalSeconds(), $category);

        return $attributeList;
    }

    /**
     * Adapter onto Check() with the legacy arguments: the subject is the
     * single entity being edited (none for a new one), and $isAdmin decides
     * both edit rights and whether required values may be left empty.
     */
    public function Validate($category, $attributeValues, $entityIds = [], $isAdmin = false, ?AttributeSubject $subject = null)
    {
        $entityIds = is_array($entityIds) ? $entityIds : [$entityIds];
        $entityId = empty(reset($entityIds)) ? null : (int) reset($entityIds);

        $submitted = [];
        foreach ($attributeValues as $id => $value) {
            $submitted[(int) $id] = $value === null ? null : trim((string) $value);
        }

        $subject ??= match ((int) $category) {
            CustomAttributeCategory::USER => $entityId === null ? $this->NewUserSubject() : AttributeSubject::forUser(userId: $entityId, groupIds: $this->GroupIds(userId: $entityId)),
            CustomAttributeCategory::RESOURCE => $entityId === null ? AttributeSubject::forResource(resourceId: null, resourceTypeId: null, scheduleId: null) : $this->ResourceSubject(resourceId: $entityId),
            CustomAttributeCategory::RESOURCE_TYPE => AttributeSubject::forResourceType(resourceTypeId: $entityId),
            default => AttributeSubject::forReservation(ownerId: null, resourceIds: [], resourceTypeIds: [], scheduleIds: []),
        };

        return $this->Check(
            category: (int) $category,
            subject: $subject,
            access: new AccessContext(isOwner: true, isAdmin: (bool) $isAdmin),
            submitted: SubmittedAttributeValues::fromArray(values: $submitted),
            stored: $this->StoredValues(category: (int) $category, entityId: $entityId),
        );
    }

    /**
     * The values an existing user, resource or resource type has, so that an
     * unchanged value is kept as the save keeps it, even if it no longer fits.
     */
    private function StoredValues(int $category, ?int $entityId): ?AttributeValues
    {
        $categories = [CustomAttributeCategory::USER, CustomAttributeCategory::RESOURCE, CustomAttributeCategory::RESOURCE_TYPE];
        if ($entityId === null || !in_array(needle: $category, haystack: $categories, strict: true)) {
            return null;
        }

        return $this->attributeRepository->GetEntityValues($category, [$entityId])[$entityId] ?? null;
    }

    public function Check(int $category, AttributeSubject $subject, AccessContext $access, SubmittedAttributeValues $submitted, ?AttributeValues $stored = null): AttributeServiceValidationResult
    {
        $attributes = [];
        foreach ($this->attributeRepository->GetByCategory($category) as $attribute) {
            $attributes[(int) $attribute->Id()] = $attribute;
        }

        $definitions = array_map(callback: static fn (CustomAttribute $attribute): AttributeDefinition => $attribute->Definition(), array: $attributes);

        $resources = Resources::GetInstance();
        $errors = [];
        $invalidAttributes = [];
        foreach (AttributeCheck::check(definitions: $definitions, subject: $subject, access: $access, submitted: $submitted, stored: $stored) as $error) {
            $attribute = $attributes[$error->attributeId];
            $key = $error->reason === AttributeErrorReason::Required ? 'CustomAttributeRequired' : 'CustomAttributeInvalid';
            $message = $resources->GetString(key: $key, args: $attribute->Label());
            $errors[] = $message;
            $invalidAttributes[] = new InvalidAttribute(attribute: $attribute, error: $message);
        }

        return new AttributeServiceValidationResult(isValid: $errors === [], errors: $errors, invalidAttributes: $invalidAttributes);
    }

    public function ApplyEdit(int $category, AttributeSubject $subject, AccessContext $access, AttributeValues $stored, SubmittedAttributeValues $submitted): AttributeValues
    {
        return AttributeEdit::apply(
            definitions: array_map(callback: static fn (CustomAttribute $attribute): AttributeDefinition => $attribute->Definition(), array: $this->attributeRepository->GetByCategory($category)),
            subject: $subject,
            access: $access,
            stored: $stored,
            submitted: $submitted,
        );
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
        $resources = null;
        $viewerAccess = new AttributeViewerAccess(authorizationService: $this->GetAuthorizationService());
        $accessFor = function (int $userId) use ($userSession, $requestedResourceIds, $viewerAccess, &$access, &$resources): AccessContext {
            $resources ??= $this->RequestedResources(userSession: $userSession, requestedResourceIds: $requestedResourceIds);
            return $access[$userId] ??= $viewerAccess->forReservation(viewer: $userSession, ownerId: $userId, resources: $resources);
        };

        foreach ($customAttributes as $attribute) {
            $definition = $attribute->Definition();
            if (!$definition->scope->isEmpty()) {
                $subject ??= $this->ReservationSubject(userSession: $userSession, reservationView: $reservationView, requestedUserId: (int)$requestedUserId, requestedResourceIds: $requestedResourceIds, access: $accessFor((int)$requestedUserId));
                if (!$definition->scope->appliesTo(subject: $subject)) {
                    continue;
                }
            }

            $viewer = $accessFor((int)$requestedUserId);
            if (!$definition->access->canView(context: $viewer)) {
                continue;
            }

            $showStoredValue = !$checkStoredOwner || $definition->access->canView(context: $accessFor((int)$ownerId));
            $attributes[] = [
                'definition' => $attribute,
                'value' => $showStoredValue ? $reservationView->GetAttributeValue(attributeId: $attribute->Id()) : null,
                'readonly' => !$definition->access->canEdit(context: $viewer),
            ];
        }

        return $attributes;
    }

    /**
     * The requested resources the user may book.
     *
     * @param int[] $requestedResourceIds
     * @return list<ResourceDto>
     */
    private function AllowedResources(UserSession $userSession, array $requestedResourceIds): array
    {
        $allowed = $this->GetAllowedResources($userSession);

        return array_values(array_filter(
            array: array_map(callback: static fn ($id) => $allowed[$id] ?? null, array: $requestedResourceIds),
            callback: static fn ($resource): bool => $resource !== null
        ));
    }

    /**
     * Every requested resource, for who is admin for the reservation and
     * for the scope of who may save it: the save decides both from all
     * booked resources, so the form does too (see ReservationSubject).
     *
     * @param int[] $requestedResourceIds
     * @return list<ResourceDto|BookableResource>
     */
    private function RequestedResources(UserSession $userSession, array $requestedResourceIds): array
    {
        $allowed = $this->GetAllowedResources($userSession);
        $this->resourceRepository ??= new ResourceRepository();

        return array_values(array_map(
            callback: fn ($id): ResourceDto|BookableResource => $allowed[$id] ?? $this->resourceRepository->LoadById((int) $id),
            array: $requestedResourceIds
        ));
    }

    /**
     * The reservation as the scope sees it. Who may save it (its owner, who
     * may book for the owner, or an admin for it) gets the subject the save
     * uses, so that a complete save clears only attributes the form shows:
     * the owner with their groups and every resource of the reservation; for
     * a new one only the requested resources they may book, so a resource
     * id in the request cannot show attributes of other resources. Anyone
     * else sees an existing reservation as it is stored, as the slot label
     * does: its owner with their groups and all its resources; a new
     * reservation gets no owner and only the requested resources they may
     * book.
     *
     * @param int[] $requestedResourceIds
     */
    private function ReservationSubject(UserSession $userSession, ReservationView $reservationView, int $requestedUserId, array $requestedResourceIds, AccessContext $access): AttributeSubject
    {
        $maySave = $access->isOwner || $access->isAdmin;
        $stored = !$maySave && !empty($reservationView->ReferenceNumber);
        if ($stored) {
            $requestedUserId = (int) $reservationView->OwnerId;
            $requestedResourceIds = array_map(callback: static fn ($resource): int => (int) $resource->Id(), array: $reservationView->Resources);
        }
        $resources = ($maySave && !empty($reservationView->ReferenceNumber)) || $stored
            ? $this->RequestedResources(userSession: $userSession, requestedResourceIds: $requestedResourceIds)
            : $this->AllowedResources(userSession: $userSession, requestedResourceIds: $requestedResourceIds);

        $ownerId = ($maySave || $stored) && $requestedUserId > 0 ? $requestedUserId : null;

        return AttributeSubject::forReservation(
            ownerId: $ownerId,
            resourceIds: array_map(callback: static fn (ResourceDto|BookableResource $resource): int => (int)$resource->GetId(), array: $resources),
            resourceTypeIds: array_values(array_filter(array: array_map(callback: static fn (ResourceDto|BookableResource $resource): ?int => $resource->GetResourceTypeId() === null ? null : (int)$resource->GetResourceTypeId(), array: $resources))),
            scheduleIds: array_map(callback: static fn (ResourceDto|BookableResource $resource): int => (int)$resource->GetScheduleId(), array: $resources),
            ownerGroupIds: $ownerId === null ? [] : $this->GroupIds(userId: $ownerId)
        );
    }

    public function NewUserSubject(array $groupIds = []): AttributeSubject
    {
        if ($this->defaultGroupIds === null) {
            $this->groupRepository ??= new GroupRepository();
            $this->defaultGroupIds = [];
            foreach ($this->groupRepository->GetList()->Results() as $group) {
                if ($group->IsDefault()) {
                    $this->defaultGroupIds[] = (int) $group->Id();
                }
            }
        }

        return AttributeSubject::forUser(userId: null, groupIds: array_values(array_unique(array: array_merge($groupIds, $this->defaultGroupIds))));
    }

    /**
     * The subject the resource is saved with: its id, type and schedule.
     */
    private function ResourceSubject(int $resourceId): AttributeSubject
    {
        $this->resourceRepository ??= new ResourceRepository();

        return $this->resourceRepository->LoadById($resourceId)->AttributeSubject();
    }

    /**
     * @return list<int>
     */
    private function GroupIds(int $userId): array
    {
        $this->userRepository ??= new UserRepository();

        return $this->groupIds[$userId] ??= UserGroup::Ids(groups: $this->userRepository->LoadGroups($userId));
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
