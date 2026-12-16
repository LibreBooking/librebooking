<?php

require_once(ROOT_DIR . 'Pages/IPageable.php');
require_once(ROOT_DIR . 'Pages/Admin/AdminPage.php');
require_once(ROOT_DIR . 'Presenters/Admin/ManageSchedulesPresenter.php');
require_once(ROOT_DIR . 'Domain/Access/ScheduleRepository.php');

interface IUpdateSchedulePage
{
    public function GetScheduleId(): ?int;

    /**
     * @return string|null
     */
    public function GetScheduleName();

    public function GetStartDay(): ?int;

    public function GetDaysVisible(): ?int;

    /**
     * @return string|null
     */
    public function GetReservableSlots();

    /**
     * @return string|null
     */
    public function GetBlockedSlots();

    /**
     * @return string[]
     */
    public function GetDailyReservableSlots();

    /**
     * @return string[]
     */
    public function GetDailyBlockedSlots();

    /**
     * @return string|null
     */
    public function GetLayoutTimezone();

    /**
     * @return bool
     */
    public function GetUsingSingleLayout();

    public function GetSourceScheduleId(): ?int;

    public function GetTargetScheduleId(): ?int;

    /**
     * @return string|null
     */
    public function GetValue();

    /**
     * @return int|null the submitted value as an integer, or null when it is not one
     */
    public function GetIntValue(): ?int;

    /**
     * @return int
     */
    public function GetMaximumConcurrentReservations();

    /**
     * @return bool
     */
    public function GetIsUnlimitedConcurrentReservations();

    /**
     * @return int
     */
    public function GetMaximumResourcesPerReservation();

    /**
     * @return bool
     */
    public function GetIsUnlimitedMaximumResourcesPerReservation();
}

interface IManageSchedulesPage extends IUpdateSchedulePage, IActionPage, IPageable
{
    /**
     * @param Schedule[] $schedules
     * @param array|IScheduleLayout[] $layouts
     * @param Schedule[] $sourceSchedules
     */
    public function BindSchedules($schedules, $layouts, $sourceSchedules);

    /**
     * @param GroupItemView[] $groups
     */
    public function BindGroups($groups);

    public function SetTimezones($timezoneValues, $timezoneOutput);

    public function GetAdminGroupId(): ?int;

    /**
     * @return int[]
     */
    public function GetPeakWeekdays();

    /**
     * @return bool
     */
    public function GetPeakAllDay();

    /**
     * @return bool
     */
    public function GetPeakEveryDay();

    /**
     * @return bool
     */
    public function GetPeakAllYear();

    /**
     * @return string|null
     */
    public function GetPeakBeginTime();

    /**
     * @return string|null
     */
    public function GetPeakEndTime();

    public function GetPeakBeginDay(): ?int;

    public function GetPeakBeginMonth(): ?int;

    public function GetPeakEndDay(): ?int;

    public function GetPeakEndDMonth(): ?int;

    public function DisplayPeakTimes(IScheduleLayout $layout);

    /**
     * @return bool
     */
    public function GetDeletePeakTimes();

    /**
     * @param array<int, BookableResource[]> $resources resources grouped by schedule ID
     */
    public function BindResources(array $resources): void;

    /**
     * @return bool
     */
    public function GetAvailableAllYear();

    /**
     * @return string|null
     */
    public function GetAvailabilityBegin();

    /**
     * @return string|null
     */
    public function GetAvailabilityEnd();

    /**
     * @param Schedule $schedule
     * @param string $timezone
     */
    public function DisplayAvailability($schedule, $timezone);

    public function GetLayoutType(): ?int;

    /**
     * @return string|null
     */
    public function GetLayoutStart();

    /**
     * @return string|null
     */
    public function GetLayoutEnd();

    /**
     * @param array $events
     */
    public function BindEvents($events);

    /**
     * @param list<array{Id: int, Name: string}> $schedules
     */
    public function SetSchedulesJson(array $schedules): void;

    /**
     * @return string|null
     */
    public function GetSlotStart();

    /**
     * @return string|null
     */
    public function GetSlotEnd();

    /**
     * @return string|null
     */
    public function GetCustomLayoutStartRange();

    /**
     * @return string|null
     */
    public function GetCustomLayoutEndRange();

    /**
     * @return string|null
     */
    public function GetSlotId();

    public function GetDefaultStyle(): ?int;
}

class ManageSchedulesPage extends ActionPage implements IManageSchedulesPage
{
    /**
     * @var ManageSchedulesPresenter
     */
    protected $_presenter;
    /**
     * @todo(jlvillal): 2025-07-15: Convert this to `Page` for LibreBooking v4.0.0
     */
    protected $pageablePage;

    public function __construct()
    {
        parent::__construct('ManageSchedules', 1);

        /**
         * @todo(jlvillal): 2025-07-15: Convert this to `Page` for LibreBooking v4.0.0
         */
        $this->pageablePage = new PageablePage($this);
        $this->_presenter = new ManageSchedulesPresenter(
            $this,
            new ManageScheduleService(new ScheduleRepository(), new ResourceRepository()),
            new GroupRepository()
        );

        $this->Set('CreditsEnabled', Configuration::Instance()->GetKey(ConfigKeys::CREDITS_ENABLED, new BooleanConverter()));
        $this->Set('IcsEnabled', Configuration::Instance()->GetKey(ConfigKeys::ICS_ENABLED, new BooleanConverter()));
    }

    public function ProcessPageLoad()
    {
        $this->_presenter->PageLoad();

        $resources = Resources::GetInstance();
        $this->Set('DayNames', $resources->GetDays('full'));
        $this->Set('Today', Resources::GetInstance()->GetString('Today'));
        $this->Set('TimeFormat', Resources::GetInstance()->GetDateFormat('period_time'));
        $this->Set('DefaultDate', Date::Now()->SetTimeString('08:00'));
        $this->Set('Months', Resources::GetInstance()->GetMonths('full'));
        $this->Set('DayList', range(1, 31));
        $this->Set('StyleNames', [
            ScheduleStyle::Standard->value => $resources->GetString('Standard'),
            ScheduleStyle::Wide->value => $resources->GetString('Wide'),
            ScheduleStyle::Tall->value => $resources->GetString('Tall'),
            ScheduleStyle::CondensedWeek->value => $resources->GetString('Week'),
        ]);
        $this->Display('Admin/Schedules/manage_schedules.tpl');
    }

    public function DisplayPeakTimes(IScheduleLayout $layout)
    {
        $this->Set('Layout', $layout);
        $this->Set('Months', Resources::GetInstance()->GetMonths('full'));
        $this->Set('DayNames', Resources::GetInstance()->GetDays('full'));
        $this->Display('Admin/Schedules/manage_peak_times.tpl');
    }

    public function ProcessAction()
    {
        $this->_presenter->ProcessAction();
    }

    public function SetTimezones($timezoneValues, $timezoneOutput)
    {
        $this->Set('TimezoneValues', $timezoneValues);
        $this->Set('TimezoneOutput', $timezoneOutput);
    }

    public function BindSchedules($schedules, $layouts, $sourceSchedules)
    {
        $this->Set('Schedules', $schedules);
        $this->Set('Layouts', $layouts);
        $this->Set('SourceSchedules', $sourceSchedules);
    }

    public function GetScheduleId(): ?int
    {
        $id = $this->GetQuerystringInt(key: QueryStringKeys::SCHEDULE_ID);
        if (empty($id)) {
            $id = $this->GetFormInt(key: FormKeys::PK);
        }

        return $id;
    }

    public function GetScheduleName(): ?string
    {
        return $this->GetFormString(key: FormKeys::SCHEDULE_NAME);
    }

    public function GetStartDay(): ?int
    {
        return $this->GetFormInt(key: FormKeys::SCHEDULE_WEEKDAY_START);
    }

    public function GetDaysVisible(): ?int
    {
        return $this->GetFormInt(key: FormKeys::SCHEDULE_DAYS_VISIBLE);
    }

    public function GetReservableSlots(): ?string
    {
        return $this->GetFormString(key: FormKeys::SLOTS_RESERVABLE);
    }

    public function GetBlockedSlots(): ?string
    {
        return $this->GetFormString(key: FormKeys::SLOTS_BLOCKED);
    }

    public function GetDailyReservableSlots()
    {
        $slots = [];
        foreach (DayOfWeek::Days() as $day) {
            $slots[$day] = $this->server->GetForm(FormKeys::SLOTS_RESERVABLE . "_$day");
        }
        return $slots;
    }

    public function GetDailyBlockedSlots()
    {
        $slots = [];
        foreach (DayOfWeek::Days() as $day) {
            $slots[$day] = $this->server->GetForm(FormKeys::SLOTS_BLOCKED . "_$day");
        }
        return $slots;
    }

    public function GetUsingSingleLayout()
    {
        $singleLayout = $this->server->GetForm(FormKeys::USING_SINGLE_LAYOUT);

        return !empty($singleLayout);
    }

    public function GetLayoutTimezone(): ?string
    {
        return $this->GetFormString(key: FormKeys::TIMEZONE);
    }

    public function GetSourceScheduleId(): ?int
    {
        return $this->GetFormInt(key: FormKeys::SCHEDULE_ID);
    }

    public function GetTargetScheduleId(): ?int
    {
        return $this->GetFormInt(key: FormKeys::SCHEDULE_ID);
    }

    public function ProcessDataRequest($dataRequest)
    {
        $this->_presenter->ProcessDataRequest($dataRequest);
    }

    /**
     * @param GroupItemView[] $groups
     */
    public function BindGroups($groups)
    {
        $this->Set('AdminGroups', $groups);
        $groupLookup = [];
        foreach ($groups as $group) {
            $groupLookup[$group->Id] = $group;
        }
        $this->Set('GroupLookup', $groupLookup);
    }

    public function GetAdminGroupId(): ?int
    {
        return $this->GetFormInt(key: FormKeys::SCHEDULE_ADMIN_GROUP_ID);
    }

    /**
     * @return int
     */
    public function GetPageNumber()
    {
        return $this->pageablePage->GetPageNumber();
    }

    /**
     * @return int
     */
    public function GetPageSize()
    {
        $pageSize = $this->pageablePage->GetPageSize();

        if ($pageSize > 10) {
            return 10;
        }
        return $pageSize;
    }

    /**
     * @param PageInfo $pageInfo
     * @return void
     */
    public function BindPageInfo(PageInfo $pageInfo)
    {
        $this->pageablePage->BindPageInfo($pageInfo);
    }

    public function GetValue(): ?string
    {
        return $this->GetFormString(key: FormKeys::VALUE);
    }

    public function GetIntValue(): ?int
    {
        return $this->GetFormInt(key: FormKeys::VALUE);
    }

    public function GetPeakWeekdays()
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

    public function GetPeakAllDay()
    {
        $allDay = $this->GetForm(FormKeys::PEAK_ALL_DAY);
        return !empty($allDay);
    }

    public function GetPeakEveryDay()
    {
        $everyDay = $this->GetForm(FormKeys::PEAK_EVERY_DAY);
        return !empty($everyDay);
    }

    public function GetPeakAllYear()
    {
        $allYear = $this->GetForm(FormKeys::PEAK_ALL_YEAR);
        return !empty($allYear);
    }

    public function GetPeakBeginTime(): ?string
    {
        return $this->GetFormString(key: FormKeys::PEAK_BEGIN_TIME);
    }

    public function GetPeakEndTime(): ?string
    {
        return $this->GetFormString(key: FormKeys::PEAK_END_TIME);
    }

    public function GetPeakBeginDay(): ?int
    {
        return $this->GetFormInt(key: FormKeys::PEAK_BEGIN_DAY);
    }

    public function GetPeakBeginMonth(): ?int
    {
        return $this->GetFormInt(key: FormKeys::PEAK_BEGIN_MONTH);
    }

    public function GetPeakEndDay(): ?int
    {
        return $this->GetFormInt(key: FormKeys::PEAK_END_DAY);
    }

    public function GetPeakEndDMonth(): ?int
    {
        return $this->GetFormInt(key: FormKeys::PEAK_END_MONTH);
    }

    public function GetDeletePeakTimes()
    {
        $delete = $this->GetForm(FormKeys::PEAK_DELETE);
        return $delete == '1';
    }

    public function BindResources(array $resources): void
    {
        $this->Set('Resources', $resources);
    }

    public function GetAvailableAllYear()
    {
        return $this->GetCheckbox(FormKeys::AVAILABLE_ALL_YEAR);
    }

    public function GetAvailabilityBegin(): ?string
    {
        return $this->GetFormString(key: FormKeys::AVAILABLE_BEGIN_DATE);
    }

    public function GetAvailabilityEnd(): ?string
    {
        return $this->GetFormString(key: FormKeys::AVAILABLE_END_DATE);
    }

    public function DisplayAvailability($schedule, $timezone)
    {
        $this->Set('schedule', $schedule);
        $this->Set('timezone', $timezone);
        $this->Display('Admin/Schedules/manage_availability.tpl');
    }

    public function GetLayoutType(): ?int
    {
        return $this->GetFormInt(key: FormKeys::LAYOUT_TYPE);
    }

    public function GetLayoutStart(): ?string
    {
        return $this->GetQuerystringString(key: QueryStringKeys::START_DATE);
    }

    public function GetLayoutEnd(): ?string
    {
        return $this->GetQuerystringString(key: QueryStringKeys::END_DATE);
    }

    public function GetSlotStart(): ?string
    {
        return $this->GetFormString(key: FormKeys::BEGIN_DATE);
    }

    public function GetSlotEnd(): ?string
    {
        return $this->GetFormString(key: FormKeys::END_DATE);
    }

    public function BindEvents($events)
    {
        $this->SetJson($events);
    }

    public function SetSchedulesJson(array $schedules): void
    {
        $this->SetJson($schedules);
    }

    public function GetCustomLayoutStartRange(): ?string
    {
        return $this->GetQuerystringString(key: QueryStringKeys::START);
    }

    public function GetCustomLayoutEndRange(): ?string
    {
        return $this->GetQuerystringString(key: QueryStringKeys::END);
    }

    public function GetSlotId(): ?string
    {
        return $this->GetFormString(key: FormKeys::LAYOUT_PERIOD_ID);
    }

    public function GetDefaultStyle(): ?int
    {
        return $this->GetFormInt(key: FormKeys::SCHEDULE_DEFAULT_STYLE);
    }

    public function GetMaximumConcurrentReservations()
    {
        return intval($this->GetForm(FormKeys::MAXIMUM_CONCURRENT_RESERVATIONS));
    }

    public function GetIsUnlimitedConcurrentReservations()
    {
        return $this->GetCheckbox(FormKeys::MAXIMUM_CONCURRENT_UNLIMITED);
    }

    public function GetMaximumResourcesPerReservation()
    {
        return intval($this->GetForm(FormKeys::MAXIMUM_RESOURCES_PER_RESERVATION));
    }

    public function GetIsUnlimitedMaximumResourcesPerReservation()
    {
        return $this->GetCheckbox(FormKeys::MAXIMUM_RESOURCES_PER_RESERVATION_UNLIMITED);
    }
}
