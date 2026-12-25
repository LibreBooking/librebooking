<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/Schedule/namespace.php');

class FakeResourceService implements IResourceService
{
    /**
     * @var ResourceDto[]
     */
    public $_AllResources = [];

    /**
     * @var ResourceDto[]
     */
    public $_ScheduleResources = [];

    /**
     * @var IScheduleResourceFilter|null
     */
    public $_LastFilter;

    /**
     * Gets resource list for a schedule
     * @param int $scheduleId
     * @param bool $includeInaccessibleResources
     * @param UserSession $user
     * @param IScheduleResourceFilter|null $filter
     * @return array|ResourceDto[]
     */
    public function GetScheduleResources($scheduleId, $includeInaccessibleResources, UserSession $user, $filter = null)
    {
        return $this->_ScheduleResources;
    }

    public function GetAllResources($includeInaccessibleResources, UserSession $user, $filter = null, $pageNumber = null, $pageSize = null)
    {
        $this->_LastFilter = $filter;
        return $this->_AllResources;
    }

    /**
     * @return array|Accessory[]
     */
    public function GetAccessories(): array
    {
        return [];
    }

    /**
     * @param int|null $scheduleId null for all schedules
     * @param UserSession $user
     * @return ResourceGroupTree
     */
    public function GetResourceGroups($scheduleId, UserSession $user)
    {
        throw new LogicException('GetResourceGroups() not implemented in FakeResourceService');
    }

    /**
     * @return ResourceType[]
     */
    public function GetResourceTypes(): array
    {
        return [];
    }

    /**
     * @return list<CustomAttribute>
     */
    public function GetResourceAttributes(?UserSession $viewer): array
    {
        return [];
    }

    /**
     * @return list<CustomAttribute>
     */
    public function GetResourceTypeAttributes(?UserSession $viewer): array
    {
        return [];
    }

    /**
     * @param int $resourceId
     * @return BookableResource
     */
    public function GetResource($resourceId)
    {
        throw new LogicException('GetResource() not implemented in FakeResourceService');
    }
}
