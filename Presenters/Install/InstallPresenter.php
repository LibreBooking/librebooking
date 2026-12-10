<?php

use LibreBooking\Database\SchemaVersionState;
use LibreBooking\Database\SchemaVersion;

require_once(ROOT_DIR . 'Presenters/Install/Installer.php');
require_once(ROOT_DIR . 'Presenters/Install/InstallerFactory.php');
require_once(ROOT_DIR . 'Presenters/Install/MySqlScript.php');
require_once(ROOT_DIR . 'Presenters/Install/InstallationResult.php');
require_once(ROOT_DIR . 'Presenters/Install/InstallSecurityGuard.php');

class InstallPresenter
{
    /**
     * @var IInstallPage
     */
    private $page;

    /**
     * @var InstallSecurityGuard
     */
    private $securityGuard;

    private IInstallerFactory $installerFactory;

    /**
     * @param IInstallerFactory|null $installerFactory builds the installer from the database user and
     *     password entered on the page; tests supply their own
     */
    public function __construct(
        IInstallPage $page,
        InstallSecurityGuard $securityGuard,
        ?IInstallerFactory $installerFactory = null,
    ) {
        $this->page = $page;
        $this->securityGuard = $securityGuard;
        $this->installerFactory = $installerFactory ?? new InstallerFactory();
    }

    private function CreateInstaller(): Installer
    {
        return $this->installerFactory->Create(
            user: (string)$this->page->GetInstallUser(),
            password: (string)$this->page->GetInstallUserPassword(),
        );
    }

    public function PageLoad()
    {
        $this->CheckIfScriptUrlMayBeWrong();

        if ($this->securityGuard->IsAuthenticated()) {
            $runningInstall = $this->page->RunningInstall();
            $runningUpgrade = $this->page->RunningUpgrade();

            if (($runningInstall || $runningUpgrade) && !$this->HasInstallUser()) {
                // Show the form again instead of failing to connect without a user.
                $this->page->ShowDatabaseUserRequired();
            } elseif ($runningInstall) {
                $this->RunInstall();
                return;
            } elseif ($runningUpgrade) {
                $this->RunUpgrade();
                return;
            }
        }

        $dbname = Configuration::Instance()->GetKey(ConfigKeys::DATABASE_NAME);
        $dbuser = Configuration::Instance()->GetKey(ConfigKeys::DATABASE_USER);
        $dbhost = Configuration::Instance()->GetKey(ConfigKeys::DATABASE_HOSTSPEC);

        $this->page->SetDatabaseConfig($dbname, $dbuser, $dbhost);

        $this->CheckForInstallPasswordInConfig();
        $this->CheckForInstallPasswordProvided();
        $this->CheckForAuthentication();
        $this->CheckForUpgrade();
    }

    private function HasInstallUser(): bool
    {
        return trim((string)$this->page->GetInstallUser()) !== '';
    }

    public function CheckForInstallPasswordInConfig()
    {
        $this->page->SetInstallPasswordMissing(!$this->securityGuard->CheckForInstallPasswordInConfig());
    }

    private function CheckForInstallPasswordProvided()
    {
        if ($this->securityGuard->IsAuthenticated()) {
            return;
        }

        $installPassword = $this->page->GetInstallPassword();

        if (empty($installPassword)) {
            $this->page->SetShowPasswordPrompt(true);
            return;
        }

        $validated = $this->Validate($installPassword);
        if (!$validated) {
            $this->page->SetShowPasswordPrompt(true);
            $this->page->SetShowInvalidPassword(true);
            return;
        }

        $this->page->SetShowPasswordPrompt(false);
        $this->page->SetShowInvalidPassword(false);
    }

    private function CheckForAuthentication()
    {
        if ($this->securityGuard->IsAuthenticated()) {
            $this->page->SetShowDatabasePrompt(true);
            return;
        }

        $this->page->SetShowDatabasePrompt(false);
    }


    private function Validate($installPassword)
    {
        return $this->securityGuard->ValidatePassword($installPassword);
    }

    private function RunInstall()
    {
        $install = $this->CreateInstaller();

        $results = $install->InstallFresh(
            should_create_db: $this->page->GetShouldCreateDatabase(),
            should_create_user: $this->page->GetShouldCreateUser(),
            should_create_sample_data: $this->page->GetShouldCreateSampleData(),
            should_create_large_sample_data: $this->page->GetShouldCreateLargeSampleData(),
        );
        $install->ClearCachedTemplates();

        $this->page->SetInstallResults($results);
    }

    private function RunUpgrade()
    {
        $install = $this->CreateInstaller();
        $results = $install->Upgrade();
        $install->ClearCachedTemplates();

        $this->page->SetUpgradeResults(
            results: $results,
            currentVersion: SchemaVersion::label(SchemaVersion::REQUIRED),
        );
    }

    /**
     * Decides what the page offers. This is for display only: the install
     * and upgrade actions check the database themselves.
     */
    private function CheckForUpgrade()
    {
        $installedSchema = $this->CreateInstaller()->ReadSchemaVersionWithConfiguredCredentials();

        switch ($installedSchema->state) {
            case SchemaVersionState::Unreadable:
            case SchemaVersionState::NoTables:
                // On a first installation the configured account may not exist yet.
                $this->page->ShowInstallOptions(true);
                return;
            case SchemaVersionState::VersionTableMissing:
            case SchemaVersionState::VersionTableEmpty:
                $this->page->ShowSchemaVersionUnknown();
                $this->HideEveryPrompt();
                return;
            case SchemaVersionState::Recorded:
                break;
        }

        $currentVersion = $installedSchema->upgradableVersion();
        if ($currentVersion === null) {
            $this->page->ShowSchemaTooOld((string)SchemaVersion::MINIMUM_UPGRADABLE);
            $this->HideEveryPrompt();
            return;
        }

        $this->page->SetCurrentVersion(SchemaVersion::label($currentVersion));
        $this->page->SetTargetVersion(SchemaVersion::label(SchemaVersion::REQUIRED));

        if (SchemaVersion::isCurrent($currentVersion)) {
            $this->page->ShowUpToDate(true);
            $this->HideEveryPrompt();
        } else {
            $this->page->ShowUpgradeOptions(true);
        }
    }

    /**
     * For a state that leaves nothing to enter or to log in for.
     */
    private function HideEveryPrompt(): void
    {
        $this->page->ShowInstallOptions(false);
        $this->page->ShowUpgradeOptions(false);
        $this->page->SetShowDatabasePrompt(false);
        $this->page->SetShowPasswordPrompt(false);
        $this->page->SetInstallPasswordMissing(false);
    }

    private function CheckIfScriptUrlMayBeWrong()
    {
        $scriptUrl = Configuration::Instance()->GetScriptUrl();
        $suggestedUrl = ScriptUrlSuggestion::Get($scriptUrl, ServiceLocator::GetServer());

        if ($suggestedUrl !== null) {
            $this->page->ShowScriptUrlWarning($scriptUrl, $suggestedUrl);
        }
    }
}
