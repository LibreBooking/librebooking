<?php

require_once(ROOT_DIR . 'Presenters/Reports/ReportActions.php');
require_once(ROOT_DIR . 'Presenters/ActionPresenter.php');
require_once(ROOT_DIR . 'Pages/Reports/CommonReportsPage.php');
require_once(ROOT_DIR . 'lib/Application/Reporting/namespace.php');

class CommonReportsPresenter extends ActionPresenter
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
     * @var ICommonReportsPage
     */
    private $page;

    public function __construct(ICommonReportsPage $page, UserSession $user, IReportingService $service)
    {
        parent::__construct($page);

        $this->service = $service;
        $this->user = $user;
        $this->page = $page;

        $this->AddAction(ReportActions::Generate, 'GenerateReport');
        $this->AddAction(ReportActions::Email, 'EmailReport');
        $this->AddAction(ReportActions::Delete, 'DeleteReport');
    }

    public function PageLoad()
    {
        //$this->page->BindReport($report, new ReportDefinition($report, $this->user->Timezone));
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
        $report = $this->service->GenerateCommonReport(cannedReport: new CannedReport($reportId, $this->user), viewer: $this->user);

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
        $report = $this->service->GenerateSavedReport(reportId: $reportId, userId: $userId, timezone: $this->user->Timezone, viewer: $this->user);

        if ($report != null) {
            Log::Debug('Loading saved report for userId: %s, reportId %s', $userId, $reportId);
            $this->service->SendReport(
                report: $report,
                definition: new ReportDefinition(report: $report, timezone: $this->user->Timezone),
                toAddress: $this->page->GetEmailAddress(),
                reportUser: $this->user
            );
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
