<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Install/ConfigurePage.php');

use PHPUnit\Framework\Attributes\DataProvider;

class ConfigurePageTest extends TestBase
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

    public function testRunsNoAdministratorChecks(): void
    {
        // The installer is where a pending upgrade is run, and the checks would
        // read a schema that may be changing.
        $adminChecks = new ReflectionMethod(objectOrMethod: ConfigurePage::class, method: 'AdminChecks');

        $this->assertSame([], $adminChecks->invoke($this->createPageWithoutConstructor()));
    }

    private function createPageWithoutConstructor(): ConfigurePage
    {
        $reflection = new ReflectionClass(ConfigurePage::class);
        /** @var ConfigurePage $page */
        $page = $reflection->newInstanceWithoutConstructor();

        $serverProperty = new ReflectionProperty(Page::class, 'server');
        $serverProperty->setValue($page, new Server());

        return $page;
    }
}
