<?php

declare(strict_types=1);

namespace LibreBooking\Application\Attribute;

use BookableResource;
use ColumnNames;
use CustomAttribute;
use CustomAttributes;
use IResourceRepository;
use IUserRepository;
use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeSubject;
use UserGroup;
use UserSession;

/**
 * Leaves out of the report rows the attribute values the viewer may not see:
 * those of attributes that do not apply to the row's subject, or whose view
 * level hides them from the viewer for that subject. The subject of a row is
 * its reservation (owner and the row's resource), its owner, its resource or
 * the resource's type, by attribute category.
 *
 * An application admin with admin rights sees everything, so their rows are
 * kept as they are. For everyone else each row is checked; the subjects are
 * loaded once per owner and resource, and the viewer's access once per what
 * decides it for the column: owner, resource, both, or nothing.
 *
 * Depends on legacy global classes (UserSession, BookableResource,
 * CustomAttribute, CustomAttributes, ColumnNames, IResourceRepository,
 * IUserRepository, UserGroup); callers must have loaded them through the
 * legacy include chain.
 */
class ReportAttributeVisibility
{
    /**
     * The attribute list columns of a report row, by attribute category.
     */
    public const LIST_COLUMNS = [
        ColumnNames::ATTRIBUTE_LIST => AttributeCategory::Reservation,
        ColumnNames::USER_ATTRIBUTE_LIST => AttributeCategory::User,
        ColumnNames::RESOURCE_ATTRIBUTE_LIST => AttributeCategory::Resource,
        ColumnNames::RESOURCE_TYPE_ATTRIBUTE_LIST => AttributeCategory::ResourceType,
    ];

    private AttributeViewerAccess $viewerAccess;

    /**
     * @var array<int, BookableResource|null> by resource id
     */
    private array $resources = [];

    /**
     * @var array<int, list<int>> the owner's groups, by owner id
     */
    private array $groupIds = [];

    /**
     * @var array<string, AccessContext> by category and subject ids
     */
    private array $access = [];

    /**
     * @param array<int, CustomAttribute[]> $definitions the attributes of the report's columns, by category, each by attribute id
     */
    public function __construct(
        private readonly UserSession $viewer,
        private readonly array $definitions,
        private readonly IResourceRepository $resourceRepository,
        private readonly IUserRepository $userRepository,
    ) {
        $this->viewerAccess = new AttributeViewerAccess();
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    public function visibleRows(array $rows): array
    {
        if ($this->viewer->IsLoggedIn() && $this->viewer->IsAdmin && $this->viewer->AllowAdminPrivileges) {
            return $rows;
        }

        return array_map(callback: $this->visibleRow(...), array: $rows);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function visibleRow(array $row): array
    {
        foreach (self::LIST_COLUMNS as $column => $category) {
            if (empty($row[$column])) {
                continue;
            }

            $visible = [];
            foreach (CustomAttributes::Parse($row[$column])->All() as $attributeId => $value) {
                $attribute = $this->definitions[$category->value][(int) $attributeId] ?? null;
                // the rules of an attribute that is not defined any more are not known
                if ($attribute !== null && $this->canView(attribute: $attribute, category: $category, row: $row)) {
                    $visible[] = $attributeId . '=' . $value;
                }
            }
            $row[$column] = implode(separator: '!sep!', array: $visible);
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function canView(CustomAttribute $attribute, AttributeCategory $category, array $row): bool
    {
        if ($attribute->Scope()->isEmpty() && $attribute->Access()->viewLevel === AttributeAccessLevel::Everyone) {
            return true;
        }

        $ownerId = empty($row[ColumnNames::OWNER_USER_ID]) ? null : (int) $row[ColumnNames::OWNER_USER_ID];
        $resource = $this->loadResource(resourceId: empty($row[ColumnNames::RESOURCE_ID]) ? null : (int) $row[ColumnNames::RESOURCE_ID]);

        if (!$attribute->Scope()->isEmpty() && !$attribute->Scope()->appliesTo(subject: $this->subjectFor(category: $category, ownerId: $ownerId, resource: $resource))) {
            return false;
        }

        return $attribute->Access()->canView(context: $this->accessFor(category: $category, ownerId: $ownerId, resource: $resource));
    }

    private function subjectFor(AttributeCategory $category, ?int $ownerId, ?BookableResource $resource): AttributeSubject
    {
        $ownerGroupIds = $ownerId === null ? [] : $this->groupIdsOf(userId: $ownerId);

        return match ($category) {
            AttributeCategory::User => AttributeSubject::forUser(userId: $ownerId, groupIds: $ownerGroupIds),
            AttributeCategory::Resource => $resource?->AttributeSubject() ?? AttributeSubject::forResource(resourceId: null, resourceTypeId: null, scheduleId: null),
            AttributeCategory::ResourceType => AttributeSubject::forResourceType(resourceTypeId: empty($resource?->GetResourceTypeId()) ? null : (int) $resource->GetResourceTypeId()),
            AttributeCategory::Reservation => AttributeSubject::forReservation(
                ownerId: $ownerId,
                resourceIds: $resource === null ? [] : [(int) $resource->GetId()],
                resourceTypeIds: empty($resource?->GetResourceTypeId()) ? [] : [(int) $resource->GetResourceTypeId()],
                scheduleIds: empty($resource?->GetScheduleId()) ? [] : [(int) $resource->GetScheduleId()],
                ownerGroupIds: $ownerGroupIds,
            ),
        };
    }

    private function accessFor(AttributeCategory $category, ?int $ownerId, ?BookableResource $resource): AccessContext
    {
        // keyed by what decides the access: the owner, the resource, both, or nothing
        $key = $category->value . '|' . match ($category) {
            AttributeCategory::User => $ownerId,
            AttributeCategory::Resource => $resource?->GetId(),
            AttributeCategory::ResourceType => '',
            AttributeCategory::Reservation => $ownerId . '|' . $resource?->GetId(),
        };

        return $this->access[$key] ??= match ($category) {
            AttributeCategory::User => $ownerId === null
                ? AccessContext::nobody()
                : $this->viewerAccess->forUser(viewer: $this->viewer, userId: $ownerId),
            AttributeCategory::Resource => $resource === null
                ? AccessContext::nobody()
                : $this->viewerAccess->forResource(viewer: $this->viewer, resource: $resource),
            AttributeCategory::ResourceType => $this->viewerAccess->forResourceType(viewer: $this->viewer),
            AttributeCategory::Reservation => $this->viewerAccess->forReservation(viewer: $this->viewer, ownerId: $ownerId, resources: $resource === null ? [] : [$resource]),
        };
    }

    private function loadResource(?int $resourceId): ?BookableResource
    {
        if ($resourceId === null) {
            return null;
        }

        if (!array_key_exists($resourceId, $this->resources)) {
            $resource = $this->resourceRepository->LoadById($resourceId);
            $this->resources[$resourceId] = $resource instanceof BookableResource && !empty($resource->GetId()) ? $resource : null;
        }

        return $this->resources[$resourceId];
    }

    /**
     * @return list<int>
     */
    private function groupIdsOf(int $userId): array
    {
        return $this->groupIds[$userId] ??= UserGroup::Ids(groups: $this->userRepository->LoadGroups($userId));
    }
}
