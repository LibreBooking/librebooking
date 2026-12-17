<?php

require_once(ROOT_DIR . 'Presenters/Reports/ReportActions.php');
require_once(ROOT_DIR . 'Presenters/ActionPresenter.php');
require_once(ROOT_DIR . 'Pages/Reports/SavedReportsPage.php');
require_once(ROOT_DIR . 'lib/Application/Reporting/namespace.php');

class SavedReportsPresenter extends ActionPresenter
{
    /**
     * @var IReportingService
     */
    private $service;
    /**
     * @var UserSession
     */
    private $user;
    /**
     * @var ISavedReportsPage
     */
    private $page;
    /**
     * @var IUserRepository
     */
    private $userRepository;

    public function __construct(ISavedReportsPage $page, UserSession $user, IReportingService $service, IUserRepository $userRepository)
    {
        parent::__construct($page);

        $this->service = $service;
        $this->user = $user;
        $this->page = $page;
        $this->userRepository = $userRepository;

        $this->AddAction(ReportActions::Generate, 'GenerateReport');
        $this->AddAction(ReportActions::Email, 'EmailReport');
        $this->AddAction(ReportActions::Delete, 'DeleteReport');
    }

    public function PageLoad()
    {
        $this->page->SetEmailAddress($this->user->Email);
        $this->page->BindReportList($this->service->GetSavedReports($this->user->UserId));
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

    public function GenerateReport()
    {
        $reportId = $this->page->GetReportId();
        $userId = $this->user->UserId;
        $report = $this->service->GenerateSavedReport($reportId, $userId, $this->user->Timezone);

        if ($report != null) {
            Log::Debug('Loading saved report for userId: %s, reportId %s', $userId, $reportId);

            $this->page->BindReport(
                report: $report,
                definition: new ReportDefinition(report: $report, timezone: $this->user->Timezone)
            );
            $this->page->ShowResults();
        } else {
            Log::Debug('Report not found for userId: %s, reportId %s', $userId, $reportId);
            $this->page->DisplayError();
        }
    }

    public function EmailReport()
    {
        $reportId = $this->page->GetReportId();
        $userId = $this->user->UserId;
        $report = $this->service->GenerateSavedReport($reportId, $userId, $this->user->Timezone);

        if ($report != null) {
            Log::Debug('Loading saved report for userId: %s, reportId %s', $userId, $reportId);
            $user = $this->userRepository->LoadById($userId);

            $this->service->SendReport($report, new ReportDefinition($report, $this->user->Timezone), $this->page->GetEmailAddress(), $this->user, $user->GetPreference(UserPreferences::REPORT_COLUMNS));
        }
    }

    public function DeleteReport()
    {
        $reportId = $this->page->GetReportId();
        $userId = $this->user->UserId;

        Log::Debug('Deleting saved report. reportId: %s, userId: %s', $reportId, $userId);
        $this->service->DeleteSavedReport($reportId, $userId);
    }
}
