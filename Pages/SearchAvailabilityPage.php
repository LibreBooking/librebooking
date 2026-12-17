<?php

use LibreBooking\Application\SearchAvailability\ResourceOpenings;

require_once(ROOT_DIR . 'Presenters/SearchAvailabilityPresenter.php');
require_once(ROOT_DIR . 'Pages/SecurePage.php');
require_once(ROOT_DIR . 'Pages/ActionPage.php');
require_once(ROOT_DIR . 'lib/Application/Schedule/namespace.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');

interface ISearchAvailabilityPage extends IActionPage, IRepeatOptionsComposite
{
    /**
     * @param ResourceDto[] $resources
     */
    public function SetResources($resources);

    /**
     * @param ResourceType[] $resourceTypes
     */
    public function SetResourceTypes($resourceTypes);

    /**
     * @param ResourceOpenings[] $openingsByResource the openings grouped by resource and day
     * @param int $openingCount how many openings were found, over all resources and days
     */
    public function ShowOpenings(array $openingsByResource, int $openingCount);

    /**
     * @return int
     */
    public function GetRequestedHours();

    /**
     * @return int
     */
    public function GetRequestedMinutes();

    /**
     * @return string
     */
    public function GetRequestedRange();

    /**
     * @return string
     */
    public function GetRequestedStartDate();

    /**
     * @return string
     */
    public function GetRequestedEndDate();

    /**
     * @return int[]
     */
    public function GetResources();

    /**
     * @return int
     */
    public function GetResourceType();

    /**
     * @return int
     */
    public function GetMaxParticipants();

    /**
     * @return array<int, string> attribute id => filter value
     */
    public function GetResourceAttributeValues();

    /**
     * @return array<int, string> attribute id => filter value
     */
    public function GetResourceTypeAttributeValues();

    /**
     * @param CustomAttribute[] $attributes
     */
    public function SetResourceAttributes($attributes);

    /**
     * @param CustomAttribute[] $attributes
     */
    public function SetResourceTypeAttributes($attributes);

    /**
     * @return string|null
     */
    public function GetStartTime();

    /**
     * @return string|null
     */
    public function GetEndTime();

    /**
     * @return bool
     */
    public function SearchingSpecificTime();
}

class SearchAvailabilityPage extends ActionPage implements ISearchAvailabilityPage
{
    /**
     * @var SearchAvailabilityPresenter
     */
    private $presenter;

    public function __construct()
    {
        parent::__construct('FindATime');
        $resourceService = ResourceService::Create();
        $user = ServiceLocator::GetServer()->GetUserSession();

        $this->presenter = new SearchAvailabilityPresenter(
            $this,
            $user,
            $resourceService,
            new ReservationService(new ReservationViewRepository(), new ReservationListingFactory()),
            new ScheduleService(new ScheduleRepository(), $resourceService, new DailyLayoutFactory())
        );

        $this->Set('Today', Date::Now()->ToTimezone($user->Timezone));
        $this->Set('Tomorrow', Date::Now()->AddDays(1)->ToTimezone($user->Timezone));
        $this->Set('TimeFormat', Resources::GetInstance()->GetDateFormat('period_time'));
    }

    public function ProcessAction()
    {
        $this->presenter->ProcessAction();
    }

    public function ProcessDataRequest($dataRequest)
    {
        // TODO: Implement ProcessDataRequest() method.
    }

    public function ProcessPageLoad()
    {
        $this->presenter->PageLoad();
        $this->Display('SearchAvailability/search-availability.tpl');
    }

    public function SetResources($resources)
    {
        $this->Set('Resources', $resources);
    }

    public function SetResourceTypes($resourceTypes)
    {
        $this->Set('ResourceTypes', $resourceTypes);
    }

    /**
     * @param ResourceOpenings[] $openingsByResource
     */
    public function ShowOpenings(array $openingsByResource, int $openingCount)
    {
        $this->Set(var: 'OpeningsByResource', value: $openingsByResource);
        $this->Set(var: 'OpeningCount', value: $openingCount);
        $this->Display('SearchAvailability/search-availability-results.tpl');
    }

    public function GetRequestedHours()
    {
        return intval($this->GetForm(FormKeys::HOURS));
    }

    public function GetRequestedMinutes()
    {
        return intval($this->GetForm(FormKeys::MINUTES));
    }

    public function GetRequestedRange()
    {
        return $this->GetForm(FormKeys::AVAILABILITY_RANGE);
    }

    public function GetRequestedStartDate()
    {
        return $this->GetForm(FormKeys::BEGIN_DATE);
    }

    public function GetRequestedEndDate()
    {
        return $this->GetForm(FormKeys::END_DATE);
    }

    public function GetResources()
    {
        $resources = $this->GetForm(FormKeys::RESOURCE_ID);
        if (empty($resources)) {
            return [];
        }

        if (!is_array($resources)) {
            return [intval($resources)];
        }

        return array_map('intval', $resources);
    }

    public function GetResourceType()
    {
        return intval($this->GetForm(FormKeys::RESOURCE_TYPE_ID));
    }

    public function GetMaxParticipants()
    {
        return intval($this->GetForm(FormKeys::MAX_PARTICIPANTS));
    }

    public function GetResourceAttributeValues()
    {
        return iterator_to_array(iterator: AttributeFormParser::GetAttributeValues(posted: $this->GetForm('r' . FormKeys::ATTRIBUTE_PREFIX)));
    }

    public function GetResourceTypeAttributeValues()
    {
        return iterator_to_array(iterator: AttributeFormParser::GetAttributeValues(posted: $this->GetForm('rt' . FormKeys::ATTRIBUTE_PREFIX)));
    }

    public function SetResourceAttributes($attributes)
    {
        $this->Set('ResourceAttributes', $attributes);
    }

    public function SetResourceTypeAttributes($attributes)
    {
        $this->Set('ResourceTypeAttributes', $attributes);
    }

    public function GetRepeatType()
    {
        return $this->GetForm(FormKeys::REPEAT_OPTIONS);
    }

    public function GetRepeatInterval()
    {
        return $this->GetForm(FormKeys::REPEAT_EVERY);
    }

    public function GetRepeatWeekdays()
    {
        $days = [];

        $sun = $this->GetForm(FormKeys::REPEAT_SUNDAY);
        if (!empty($sun)) {
            $days[] = 0;
        }

        $mon = $this->GetForm(FormKeys::REPEAT_MONDAY);
        if (!empty($mon)) {
            $days[] = 1;
        }

        $tue = $this->GetForm(FormKeys::REPEAT_TUESDAY);
        if (!empty($tue)) {
            $days[] = 2;
        }

        $wed = $this->GetForm(FormKeys::REPEAT_WEDNESDAY);
        if (!empty($wed)) {
            $days[] = 3;
        }

        $thu = $this->GetForm(FormKeys::REPEAT_THURSDAY);
        if (!empty($thu)) {
            $days[] = 4;
        }

        $fri = $this->GetForm(FormKeys::REPEAT_FRIDAY);
        if (!empty($fri)) {
            $days[] = 5;
        }

        $sat = $this->GetForm(FormKeys::REPEAT_SATURDAY);
        if (!empty($sat)) {
            $days[] = 6;
        }

        return $days;
    }

    public function GetRepeatMonthlyType()
    {
        return $this->GetForm(FormKeys::REPEAT_MONTHLY_TYPE);
    }

    public function GetRepeatTerminationDate()
    {
        return $this->GetForm(FormKeys::END_REPEAT_DATE);
    }

    public function GetRepeatCustomDates()
    {
        $dates = $this->GetForm(FormKeys::REPEAT_CUSTOM_DATES);
        if (!is_array($dates) || empty($dates)) {
            return [];
        }

        return $dates;
    }

    public function GetStartTime()
    {
        return $this->GetForm(FormKeys::BEGIN_TIME);
    }

    public function GetEndTime()
    {
        return $this->GetForm(FormKeys::END_TIME);
    }

    public function SearchingSpecificTime()
    {
        return $this->GetCheckbox(FormKeys::SPECIFIC_TIME);
    }
}
