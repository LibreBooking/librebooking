<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Install/InstallPage.php');

use PHPUnit\Framework\Attributes\DataProvider;

class InstallPageTest extends TestBase
{
    private array $originalPost = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->originalPost = $_POST;
    }

    public function tearDown(): void
    {
        $_POST = $this->originalPost;
        parent::tearDown();
    }

    #[DataProvider('specialCharacterPasswords')]
    public function testPreservesSpecialCharactersInInstallPassword(string $password): void
    {
        $_POST[FormKeys::INSTALL_PASSWORD] = $password;

        $page = $this->createPageWithoutConstructor();

        $this->assertSame($password, $page->GetInstallPassword());
    }

    public function testReturnsEmptyStringWhenInstallPasswordIsArray(): void
    {
        $_POST[FormKeys::INSTALL_PASSWORD] = ['not-a-string'];

        $page = $this->createPageWithoutConstructor();

        $this->assertSame('', $page->GetInstallPassword());
    }

    public function testReturnsEmptyStringsWhenDatabaseUserAndPasswordAreArrays(): void
    {
        $_POST[FormKeys::INSTALL_DB_USER] = ['not-a-string'];
        $_POST[FormKeys::INSTALL_DB_PASSWORD] = ['not-a-string'];

        $page = $this->createPageWithoutConstructor();

        $this->assertSame('', $page->GetInstallUser());
        $this->assertSame('', $page->GetInstallUserPassword());
    }

    /**
     * @return array<string, array{0:string}>
     */
    public static function specialCharacterPasswords(): array
    {
        return [
            'ampersand at beginning' => ['&secret123'],
            'greater-than in middle' => ['secret>123'],
            'double-quote in middle' => ['sec"ret123'],
            'single-quote at end' => ["secret123'"],
        ];
    }

    /**
     * @param array{InstallCompletedSuccessfully: bool, InstallFailed: bool, SampleDataIncomplete: bool} $expected
     */
    #[DataProvider('installOutcomes')]
    public function testReportsTheInstallationByItsRequiredSteps(bool $requiredFails, bool $optionalFails, array $expected): void
    {
        $required = new InstallationResult(taskName: 'create-data.sql');
        $required->SetResult(sqlErrorCode: $requiredFails ? 1 : 0, sqlErrorText: null, sqlStmt: null);
        $optional = new InstallationResult(taskName: 'sample-data-utf8.sql');
        $optional->SetResult(sqlErrorCode: $optionalFails ? 1 : 0, sqlErrorText: null, sqlStmt: null);
        $optional->MarkOptional();

        $smarty = new SmartyPage();
        $page = $this->createPageWithoutConstructor();
        $smartyProperty = new ReflectionProperty(class: Page::class, property: 'smarty');
        $smartyProperty->setValue(objectOrValue: $page, value: $smarty);

        $page->SetInstallResults([$required, $optional]);

        $shown = [];
        foreach (array_keys(array: $expected) as $variable) {
            $shown[$variable] = $smarty->getTemplateVars(varName: $variable);
        }
        $this->assertSame($expected, $shown);
    }

    /**
     * @return array<string, array{bool, bool, array<string, bool>}>
     */
    public static function installOutcomes(): array
    {
        return [
            'every step succeeds' => [false, false, [
                'InstallCompletedSuccessfully' => true,
                'InstallFailed' => false,
                'SampleDataIncomplete' => false,
            ]],
            'only the sample data fails' => [false, true, [
                'InstallCompletedSuccessfully' => true,
                'InstallFailed' => false,
                'SampleDataIncomplete' => true,
            ]],
            'a required step fails' => [true, false, [
                'InstallCompletedSuccessfully' => false,
                'InstallFailed' => true,
                'SampleDataIncomplete' => false,
            ]],
            'a required step and the sample data fail' => [true, true, [
                'InstallCompletedSuccessfully' => false,
                'InstallFailed' => true,
                'SampleDataIncomplete' => false,
            ]],
        ];
    }

    public function testRunsNoAdministratorChecks(): void
    {
        // The installer is where a pending upgrade is run, and the checks would
        // read a schema that may be changing.
        $adminChecks = new ReflectionMethod(objectOrMethod: InstallPage::class, method: 'AdminChecks');

        $this->assertSame([], $adminChecks->invoke($this->createPageWithoutConstructor()));
    }

    private function createPageWithoutConstructor(): InstallPage
    {
        $reflection = new ReflectionClass(InstallPage::class);
        /** @var InstallPage $page */
        $page = $reflection->newInstanceWithoutConstructor();

        $serverProperty = new ReflectionProperty(Page::class, 'server');
        $serverProperty->setValue($page, new Server());

        return $page;
    }
}
