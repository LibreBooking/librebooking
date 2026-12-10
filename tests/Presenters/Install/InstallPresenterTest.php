<?php

declare(strict_types=1);

use LibreBooking\Database\SchemaVersionReading;
use LibreBooking\Database\SchemaVersionState;
use LibreBooking\Database\SchemaVersion;
use PHPUnit\Framework\Attributes\DataProvider;

require_once(ROOT_DIR . 'Presenters/Install/InstallPresenter.php');
require_once(ROOT_DIR . 'Pages/Install/InstallPage.php');

class InstallPresenterTest extends TestBase
{
    private const VERSION_BELOW_MINIMUM = 2.7;
    private const VERSION_NEWER_THAN_REQUIRED = SchemaVersion::REQUIRED + 1.0;
    private const INSTALL_USER = 'root';
    private const RECORDED_PAGE_METHODS = [
        'SetInstallPasswordMissing',
        'SetShowPasswordPrompt',
        'SetShowDatabasePrompt',
        'SetCurrentVersion',
        'SetTargetVersion',
        'ShowUpgradeOptions',
        'ShowInstallOptions',
        'ShowUpToDate',
        'ShowSchemaTooOld',
        'ShowSchemaVersionUnknown',
    ];

    public function testUnauthenticatedRequestNeverRunsInstallOrUpgrade()
    {
        $page = $this->createMock(IInstallPage::class);
        $page->method('RunningInstall')->willReturn(true);
        $page->method('RunningUpgrade')->willReturn(true);
        $page->expects($this->never())->method('SetInstallResults');
        $page->expects($this->never())->method('SetUpgradeResults');
        $page->expects($this->once())->method('SetShowPasswordPrompt')->with(true);

        $guard = $this->createMock(InstallSecurityGuard::class);
        $guard->method('IsAuthenticated')->willReturn(false);

        $this->loadPage(new InstallPresenter($page, $guard));
    }

    public function testWrongPasswordNeverRunsInstallOrUpgrade()
    {
        $page = $this->createMock(IInstallPage::class);
        $page->method('RunningInstall')->willReturn(true);
        $page->method('GetInstallPassword')->willReturn('wrong');
        $page->expects($this->never())->method('SetInstallResults');
        $page->expects($this->never())->method('SetUpgradeResults');
        $page->expects($this->once())->method('SetShowInvalidPassword')->with(true);

        $guard = $this->createMock(InstallSecurityGuard::class);
        $guard->method('IsAuthenticated')->willReturn(false);
        $guard->method('ValidatePassword')->with('wrong')->willReturn(false);

        $this->loadPage(new InstallPresenter($page, $guard));
    }

    #[DataProvider('schemasOfADatabaseThatIsNotInstalled')]
    public function testOffersTheInstallationWhenNoInstalledDatabaseIsFound(SchemaVersionReading $installedSchema): void
    {
        $shown = $this->loadPageFor(installedSchema: $installedSchema, authenticated: true);

        $this->assertSame([true], $shown['ShowInstallOptions']);
        $this->assertSame([true], $shown['SetShowDatabasePrompt']);
        $this->assertArrayNotHasKey('ShowUpgradeOptions', $shown);
        $this->assertArrayNotHasKey('ShowSchemaTooOld', $shown);
        $this->assertArrayNotHasKey('ShowSchemaVersionUnknown', $shown);
    }

    /**
     * @return array<string, array{SchemaVersionReading}>
     */
    public static function schemasOfADatabaseThatIsNotInstalled(): array
    {
        return [
            'cannot connect' => [SchemaVersionReading::without(state: SchemaVersionState::Unreadable)],
            'no tables' => [SchemaVersionReading::without(state: SchemaVersionState::NoTables)],
        ];
    }

    #[DataProvider('schemasWithoutAVersion')]
    public function testExplainsThatTheVersionIsUnknownAndOffersNothing(SchemaVersionReading $installedSchema, bool $authenticated): void
    {
        $shown = $this->loadPageFor(installedSchema: $installedSchema, authenticated: $authenticated);

        $this->assertSame([], $shown['ShowSchemaVersionUnknown']);
        $this->assertArrayNotHasKey('ShowSchemaTooOld', $shown);
        $this->assertNothingIsOffered(shown: $shown);
    }

    /**
     * @return array<string, array{SchemaVersionReading, bool}>
     */
    public static function schemasWithoutAVersion(): array
    {
        return [
            'version table missing' => [SchemaVersionReading::without(state: SchemaVersionState::VersionTableMissing), true],
            'version table empty' => [SchemaVersionReading::without(state: SchemaVersionState::VersionTableEmpty), true],
            'before the install password is entered' => [SchemaVersionReading::without(state: SchemaVersionState::VersionTableEmpty), false],
        ];
    }

    #[DataProvider('authenticationStates')]
    public function testExplainsTheMinimumVersionAndOffersNothingForAnOlderDatabase(bool $authenticated): void
    {
        $shown = $this->loadPageFor(
            installedSchema: SchemaVersionReading::recorded(version: self::VERSION_BELOW_MINIMUM),
            authenticated: $authenticated,
        );

        $this->assertSame([(string)SchemaVersion::MINIMUM_UPGRADABLE], $shown['ShowSchemaTooOld']);
        $this->assertArrayNotHasKey('ShowSchemaVersionUnknown', $shown);
        $this->assertNothingIsOffered(shown: $shown);
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function authenticationStates(): array
    {
        return [
            'install password entered' => [true],
            'install password not entered yet' => [false],
        ];
    }

    public function testOffersTheUpgradeFromTheMinimumVersion(): void
    {
        $shown = $this->loadPageFor(
            installedSchema: SchemaVersionReading::recorded(version: SchemaVersion::MINIMUM_UPGRADABLE),
            authenticated: true,
        );

        $this->assertSame([true], $shown['ShowUpgradeOptions']);
        $this->assertSame([SchemaVersion::label(version: SchemaVersion::MINIMUM_UPGRADABLE)], $shown['SetCurrentVersion']);
        $this->assertSame([SchemaVersion::label(version: SchemaVersion::REQUIRED)], $shown['SetTargetVersion']);
        $this->assertSame([true], $shown['SetShowDatabasePrompt']);
        $this->assertArrayNotHasKey('ShowInstallOptions', $shown);
        $this->assertArrayNotHasKey('ShowSchemaTooOld', $shown);
        $this->assertArrayNotHasKey('ShowUpToDate', $shown);
    }

    /**
     * The schema version is independent of the application version, which is
     * the larger number. A database at the required schema version needs no
     * upgrade.
     */
    #[DataProvider('currentSchemaVersions')]
    public function testReportsAnUpToDateDatabase(float $recorded): void
    {
        $shown = $this->loadPageFor(
            installedSchema: SchemaVersionReading::recorded(version: $recorded),
            authenticated: true,
        );

        $this->assertSame([true], $shown['ShowUpToDate']);
        $this->assertSame([SchemaVersion::label(version: $recorded)], $shown['SetCurrentVersion']);
        $this->assertSame([SchemaVersion::label(version: SchemaVersion::REQUIRED)], $shown['SetTargetVersion']);
        $this->assertNothingIsOffered(shown: $shown);
    }

    /**
     * @return array<string, array{float}>
     */
    public static function currentSchemaVersions(): array
    {
        return [
            'the required version' => [SchemaVersion::REQUIRED],
            'a newer version' => [self::VERSION_NEWER_THAN_REQUIRED],
        ];
    }

    public function testUpgradeSubmissionLeavesTheVersionCheckToTheInstaller(): void
    {
        $results = [new InstallationResult(taskName: 'upgrade')];
        $installer = $this->createMock(Installer::class);
        $installer->expects($this->once())->method('Upgrade')->willReturn($results);
        $installer->expects($this->never())->method('ReadSchemaVersionWithConfiguredCredentials');

        $page = $this->createMock(IInstallPage::class);
        $page->method('RunningUpgrade')->willReturn(true);
        $page->method('GetInstallUser')->willReturn(self::INSTALL_USER);
        $page->expects($this->once())
            ->method('SetUpgradeResults')
            ->with($results, SchemaVersion::label(version: SchemaVersion::REQUIRED));

        $guard = $this->createStub(InstallSecurityGuard::class);
        $guard->method('IsAuthenticated')->willReturn(true);

        $presenter = new InstallPresenter(
            page: $page,
            securityGuard: $guard,
            installerFactory: $this->factoryFor(installer: $installer),
        );
        $presenter->PageLoad();
    }

    #[DataProvider('submissionsWithoutADatabaseUser')]
    public function testASubmissionWithoutADatabaseUserRunsNothingAndShowsTheFormAgain(
        string $submitted,
        ?string $user,
    ): void {
        $installer = $this->createMock(Installer::class);
        $installer->expects($this->never())->method('InstallFresh');
        $installer->expects($this->never())->method('Upgrade');
        $installer->method('ReadSchemaVersionWithConfiguredCredentials')
            ->willReturn(SchemaVersionReading::without(state: SchemaVersionState::NoTables));

        $page = $this->createMock(IInstallPage::class);
        $page->method($submitted)->willReturn(true);
        $page->method('GetInstallUser')->willReturn($user);
        $page->expects($this->once())->method('ShowDatabaseUserRequired');
        $page->expects($this->once())->method('SetShowDatabasePrompt')->with(true);
        $page->expects($this->never())->method('SetInstallResults');
        $page->expects($this->never())->method('SetUpgradeResults');

        $guard = $this->createStub(InstallSecurityGuard::class);
        $guard->method('IsAuthenticated')->willReturn(true);

        $presenter = new InstallPresenter(
            page: $page,
            securityGuard: $guard,
            installerFactory: $this->factoryFor(installer: $installer),
        );
        $presenter->PageLoad();
    }

    /**
     * @return array<string, array{string, string|null}>
     */
    public static function submissionsWithoutADatabaseUser(): array
    {
        return [
            'install, no user' => ['RunningInstall', null],
            'install, empty user' => ['RunningInstall', ''],
            'install, blank user' => ['RunningInstall', '  '],
            'upgrade, empty user' => ['RunningUpgrade', ''],
        ];
    }

    public function testAnInstallSubmissionWithADatabaseUserRunsTheInstallation(): void
    {
        $results = [new InstallationResult(taskName: 'install')];
        $installer = $this->createMock(Installer::class);
        $installer->expects($this->once())->method('InstallFresh')->willReturn($results);

        $page = $this->createMock(IInstallPage::class);
        $page->method('RunningInstall')->willReturn(true);
        $page->method('GetInstallUser')->willReturn(self::INSTALL_USER);
        $page->method('GetShouldCreateDatabase')->willReturn(false);
        $page->method('GetShouldCreateUser')->willReturn(false);
        $page->expects($this->never())->method('ShowDatabaseUserRequired');
        $page->expects($this->once())->method('SetInstallResults')->with($results);

        $guard = $this->createStub(InstallSecurityGuard::class);
        $guard->method('IsAuthenticated')->willReturn(true);

        $presenter = new InstallPresenter(
            page: $page,
            securityGuard: $guard,
            installerFactory: $this->factoryFor(installer: $installer),
        );
        $presenter->PageLoad();
    }

    private function factoryFor(Installer $installer): IInstallerFactory
    {
        $factory = $this->createStub(IInstallerFactory::class);
        $factory->method('Create')->willReturn($installer);

        return $factory;
    }

    /**
     * Loads the page for a database in the given state and returns the last
     * arguments of every page method that was called.
     *
     * @return array<string, array<int, mixed>>
     */
    private function loadPageFor(SchemaVersionReading $installedSchema, bool $authenticated): array
    {
        $shown = [];
        $page = $this->createStub(IInstallPage::class);
        foreach (self::RECORDED_PAGE_METHODS as $method) {
            $page->method($method)->willReturnCallback(
                static function (mixed ...$arguments) use (&$shown, $method): void {
                    $shown[$method] = $arguments;
                }
            );
        }

        $guard = $this->createStub(InstallSecurityGuard::class);
        $guard->method('IsAuthenticated')->willReturn($authenticated);

        $installer = $this->createStub(Installer::class);
        $installer->method('ReadSchemaVersionWithConfiguredCredentials')->willReturn($installedSchema);

        $presenter = new InstallPresenter(
            page: $page,
            securityGuard: $guard,
            installerFactory: $this->factoryFor(installer: $installer),
        );
        $presenter->PageLoad();

        return $shown;
    }

    /**
     * The credential fields and both action buttons share one block, so a
     * state that offers no action must hide that block and the password
     * prompt as well.
     *
     * @param array<string, array<int, mixed>> $shown
     */
    private function assertNothingIsOffered(array $shown): void
    {
        $this->assertSame([false], $shown['ShowInstallOptions']);
        $this->assertSame([false], $shown['ShowUpgradeOptions']);
        $this->assertSame([false], $shown['SetShowDatabasePrompt']);
        $this->assertSame([false], $shown['SetShowPasswordPrompt']);
        $this->assertSame([false], $shown['SetInstallPasswordMissing']);
    }

    /**
     * PageLoad() ends by asking a real Installer for the schema version. The
     * fake config has no database settings, so the connection fails; that is
     * after the gate and not what these tests are about.
     */
    private function loadPage(InstallPresenter $presenter): void
    {
        try {
            $presenter->PageLoad();
        } catch (mysqli_sql_exception) {
        }
    }
}
