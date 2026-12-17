<?php

use LibreBooking\Application\Attribute\AttributeViewerAccess;
use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeSubject;

interface IScheduleResourceFilter
{
    /**
     * @param BookableResource[] $resources
     * @param IResourceRepository $resourceRepository
     * @param IAttributeService $attributeService
     * @param UserSession|null $viewer who filters; attribute values it may not see count as none
     * @return int[] filtered resource ids
     */
    public function FilterResources(
        $resources,
        IResourceRepository $resourceRepository,
        IAttributeService $attributeService,
        ?UserSession $viewer
    );
}

class ScheduleResourceFilter implements IScheduleResourceFilter
{
    public $ScheduleId;
    public $ResourceIds;
    public $ResourceTypeId;
    public $MinCapacity;
    public $ResourceAttributes;
    public $ResourceTypeAttributes;

    /**
     * @param int|null $scheduleId
     * @param int|string|null $resourceTypeId
     * @param int|string|null $minCapacity
     * @param mixed $resourceAttributes attribute id => filter value, from a
     *        request or the saved cookie; blank or malformed entries are dropped
     * @param mixed $resourceTypeAttributes as $resourceAttributes
     * @param array<mixed>|null $resourceIds unchecked ids from a request or
     *        the saved cookie; anything that is not a positive whole number
     *        is dropped
     */
    public function __construct(
        $scheduleId = null,
        $resourceTypeId = null,
        $minCapacity = null,
        $resourceAttributes = null,
        $resourceTypeAttributes = null,
        $resourceIds = null
    ) {
        $this->ScheduleId = $scheduleId;
        $this->ResourceTypeId = self::ToPositiveInt(value: $resourceTypeId);
        $this->MinCapacity = self::ToPositiveInt(value: $minCapacity);
        $this->ResourceAttributes = self::ToAttributeValues(values: $resourceAttributes);
        $this->ResourceTypeAttributes = self::ToAttributeValues(values: $resourceTypeAttributes);
        $this->ResourceIds = self::ToResourceIds(values: $resourceIds);
    }

    /**
     * Converts submitted or cookie-stored resource ids to positive ints,
     * dropping anything else.
     *
     * @param mixed $values
     * @return int[]
     */
    public static function ToResourceIds($values): array
    {
        if (!is_array($values)) {
            return [];
        }

        $ids = [];
        foreach ($values as $value) {
            $id = self::ToPositiveInt(value: $value);
            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Filter values from a request or the cookie (a JSON object there). A
     * cookie saved before this format, a list of objects, gives none.
     *
     * @param mixed $values
     * @return array<int, string> attribute id => filter value, without blanks
     */
    private static function ToAttributeValues($values): array
    {
        if (is_object($values)) {
            $values = get_object_vars($values);
        }
        $result = [];
        foreach (AttributeFormParser::GetAttributeValues(posted: $values) as $id => $value) {
            if (trim($value) !== '') {
                $result[$id] = $value;
            }
        }

        return $result;
    }

    /**
     * @param mixed $value
     * @return int|null the value as an int if it is a positive whole number
     */
    private static function ToPositiveInt($value): ?int
    {
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            return null;
        }

        $int = intval($value);

        return $int > 0 ? $int : null;
    }

    public static function FromCookie($val)
    {
        if (empty($val)) {
            return new ScheduleResourceFilter();
        }

        return new ScheduleResourceFilter(
            $val->ScheduleId,
            $val->ResourceTypeId,
            $val->MinCapacity,
            $val->ResourceAttributes,
            $val->ResourceTypeAttributes,
            isset($val->ResourceIds) ? $val->ResourceIds : null
        );
    }

    public function HasFilter()
    {
        return !empty($this->ResourceIds) || !empty($this->ResourceTypeId) || !empty($this->MinCapacity) || !empty($this->ResourceAttributes) || !empty($this->ResourceTypeAttributes);
    }

    public function FilterResources($resources, IResourceRepository $resourceRepository, IAttributeService $attributeService, ?UserSession $viewer)
    {
        $resourceIds = [];
        $viewerAccess = new AttributeViewerAccess();

        $resourceFilters = [];
        $resourceValues = null;
        if (!empty($this->ResourceAttributes)) {
            $resourceValues = $attributeService->GetAttributes(category: CustomAttributeCategory::RESOURCE, entityIds: null);
            // each resource is checked with the viewer's access to it below
            $resourceFilters = $this->Filters(
                values: $this->ResourceAttributes,
                definitions: $attributeService->GetByCategory(CustomAttributeCategory::RESOURCE),
                category: AttributeCategory::Resource,
                viewer: AttributeViewerAccess::forSomeResource(viewer: $viewer),
            );
        }

        $typeFilters = [];
        $typeValues = null;
        $typeAccess = $viewerAccess->forResourceType(viewer: $viewer);
        if (!empty($this->ResourceTypeAttributes)) {
            $typeValues = $attributeService->GetAttributes(category: CustomAttributeCategory::RESOURCE_TYPE, entityIds: null);
            $typeFilters = $this->Filters(
                values: $this->ResourceTypeAttributes,
                definitions: $attributeService->GetByCategory(CustomAttributeCategory::RESOURCE_TYPE),
                category: AttributeCategory::ResourceType,
                viewer: $typeAccess,
            );
        }

        foreach ($resources as $resource) {
            if (!empty($this->ResourceIds) && !in_array($resource->GetId(), $this->ResourceIds)) {
                continue;
            }

            if (!empty($this->MinCapacity) && $resource->GetMaxParticipants() < $this->MinCapacity) {
                continue;
            }

            if (!empty($this->ResourceTypeId) && $resource->GetResourceTypeId() != $this->ResourceTypeId) {
                continue;
            }

            if (!empty($resourceFilters)) {
                $visible = $resourceValues->GetAttributes(
                    entityId: $resource->GetId(),
                    viewer: $viewerAccess->forResource(viewer: $viewer, resource: $resource),
                    subject: AttributeSubject::forResource(
                        resourceId: (int) $resource->GetId(),
                        resourceTypeId: empty($resource->GetResourceTypeId()) ? null : (int) $resource->GetResourceTypeId(),
                        scheduleId: empty($resource->GetScheduleId()) ? null : (int) $resource->GetScheduleId(),
                    )
                );
                if (!self::AllMatch(filters: $resourceFilters, visible: $visible)) {
                    continue;
                }
            }

            if (!empty($typeFilters)) {
                if (!$resource->HasResourceType()) {
                    // there's a filter but this resource doesn't have a resource type
                    continue;
                }
                $visible = $typeValues->GetAttributes(entityId: $resource->GetResourceTypeId(), viewer: $typeAccess);
                if (!self::AllMatch(filters: $typeFilters, visible: $visible)) {
                    continue;
                }
            }

            $resourceIds[] = $resource->GetId();
        }

        return $resourceIds;
    }

    /**
     * The filter values the viewer may filter by.
     *
     * @param array<int, string> $values
     * @param CustomAttribute[] $definitions
     * @return array<int, array{CustomAttribute, string}>
     */
    private function Filters(array $values, array $definitions, AttributeCategory $category, AccessContext $viewer): array
    {
        return AttributeFilter::Filtering(
            values: $values,
            definitions: AttributeFilter::Offered(definitions: $definitions, viewer: $viewer),
            category: $category,
        );
    }

    /**
     * @param array<int, array{CustomAttribute, string}> $filters
     * @param LBAttribute[] $visible the entity's attributes that apply and the viewer may see
     */
    private static function AllMatch(array $filters, array $visible): bool
    {
        $values = [];
        foreach ($visible as $attribute) {
            $values[$attribute->Id()] = $attribute->Value();
        }

        foreach ($filters as $id => [$definition, $filterValue]) {
            $value = $values[$id] ?? null;
            if (!AttributeFilter::Matches(definition: $definition, value: $value === null ? null : (string) $value, filterValue: $filterValue)) {
                return false;
            }
        }

        return true;
    }
}
