<?php

require_once(ROOT_DIR . 'Presenters/Reports/ReportActions.php');
require_once(ROOT_DIR . 'Presenters/ActionPresenter.php');
require_once(ROOT_DIR . 'lib/Application/Reporting/namespace.php');

class GenerateReportPresenter extends ActionPresenter
{
    /**
     * @var IGenerateReportPage
     */
    private $page;

    /**
     * @var UserSession
     */
    private $user;

    /**
     * @var IReportingService
     */
    private $reportingService;
    /**
     * @var IResourceRepository
     */
    private $resourceRepo;
    /**
     * @var IScheduleRepository
     */
    private $scheduleRepo;
    /**
     * @var IGroupViewRepository
     */
    private $groupRepo;

    /**
     * @param IGenerateReportPage $page
     * @param UserSession $user
     * @param IReportingService $reportingService
     * @param IResourceRepository $resourceRepo
     * @param IScheduleRepository $scheduleRepo
     * @param IGroupViewRepository $groupRepo
     */
    public function __construct(
        IGenerateReportPage $page,
        UserSession $user,
        IReportingService $reportingService,
        IResourceRepository $resourceRepo,
        IScheduleRepository $scheduleRepo,
        IGroupViewRepository $groupRepo
    ) {
        parent::__construct($page);
        $this->page = $page;
        $this->user = $user;
        $this->reportingService = $reportingService;
        $this->resourceRepo = $resourceRepo;
        $this->scheduleRepo = $scheduleRepo;
        $this->groupRepo = $groupRepo;

        $this->AddAction(ReportActions::Generate, 'GenerateCustomReport');
        $this->AddAction(ReportActions::Save, 'SaveReport');
    }

    public function PageLoad()
    {
        $this->page->BindResources($this->resourceRepo->GetResourceList());
        $this->page->BindResourceTypes($this->resourceRepo->GetResourceTypes());
        $this->page->BindAccessories($this->resourceRepo->GetAccessoryList());
        $this->page->BindSchedules($this->scheduleRepo->GetAll());
        $this->page->BindGroups($this->groupRepo->GetList()->Results());
    }

    public function ProcessAction()
    {
        try {
            parent::ProcessAction();
        } catch (Exception $ex) {
            Log::Error('Error getting report: %s', $ex);
            $this->page->DisplayError();
        }
    }

    public function GenerateCustomReport()
    {
        $this->BindReport();
        $this->page->ShowResults();
    }

    public function SaveReport()
    {
        $reportName = $this->page->GetReportName();
        $usage = $this->GetUsage();
        $selection = $this->GetSelection();
        $groupBy = $this->GetGroupBy();
        $range = $this->GetRange();
        $filter = $this->GetFilter();

        $userId = $this->user->UserId;

        $this->reportingService->Save($reportName, $userId, $usage, $selection, $groupBy, $range, $filter);
    }

    private function BindReport()
    {
        $usage = $this->GetUsage();
        $selection = $this->GetSelection();
        $groupBy = $this->GetGroupBy();
        $range = $this->GetRange();
        $filter = $this->GetFilter();

        $report = $this->reportingService->GenerateCustomReport(
            usage: $usage,
            selection: $selection,
            groupBy: $groupBy,
            range: $range,
            filter: $filter,
            timezone: $this->user->Timezone,
            viewer: $this->user,
        );

        $this->page->BindReport(
            report: $report,
            definition: new ReportDefinition(report: $report, timezone: $this->user->Timezone)
        );
    }

    /**
     * @return Report_Usage
     */
    private function GetUsage()
    {
        return new Report_Usage($this->page->GetUsage());
    }

    /**
     * @return Report_ResultSelection
     */
    private function GetSelection()
    {
        return new Report_ResultSelection($this->page->GetResultSelection());
    }

    /**
     * @return Report_GroupBy
     */
    private function GetGroupBy()
    {
        return new Report_GroupBy($this->page->GetGroupBy());
    }

    /**
     * @return Report_Range
     */
    private function GetRange()
    {
        $startString = $this->page->GetStart();
        $endString = $this->page->GetEnd();

        return new Report_Range($this->page->GetRange(), $startString, $endString, $this->user->Timezone);
    }

    /**
     * @return Report_Filter
     */
    private function GetFilter()
    {
        return new Report_Filter(
            $this->page->GetResourceIds(),
            $this->page->GetScheduleIds(),
            $this->page->GetUserId(),
            $this->page->GetGroupIds(),
            $this->page->GetAccessoryIds(),
            $this->page->GetParticipantId(),
            $this->page->GetIncludeDeleted(),
            $this->page->GetResourceTypeIds()
        );
    }
}
