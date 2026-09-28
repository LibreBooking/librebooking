<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/SwitchBackPage.php');

class SwitchBackPageTest extends TestBase
{
    private IImpersonationService&\PHPUnit\Framework\MockObject\MockObject $impersonationService;

    public function setUp(): void
    {
        parent::setUp();

        $this->impersonationService = $this->createMock('IImpersonationService');
        $this->fakeUser->CSRFToken = 'token';
        $this->fakeServer->SetForm(name: FormKeys::CSRF_TOKEN, value: 'token');
        $_SERVER['REQUEST_METHOD'] = 'POST';
    }

    public function tearDown(): void
    {
        unset($_SERVER['REQUEST_METHOD']);
        parent::tearDown();
    }

    public function testNonPostIsRejectedWithoutStopping(): void
    {
        $this->impersonationService->expects($this->never())->method('StopImpersonation');
        $page = $this->CreatePage(postBack: false);

        $page->PageLoad();

        $this->assertNull($page->json);
    }

    public function testRedirectsToManageUsersWhenStillAnAdmin(): void
    {
        $this->RestoreSession(isAdmin: true);
        $page = $this->CreatePage();

        $page->PageLoad();

        $this->assertSame(['success' => true, 'redirect' => 'admin/manage_users.php'], $page->json);
    }

    public function testRedirectsToHomePageWhenNoLongerAnAdmin(): void
    {
        $this->RestoreSession(isAdmin: false);
        $page = $this->CreatePage();

        $page->PageLoad();

        $this->assertSame(['success' => true, 'redirect' => Pages::DASHBOARD], $page->json);
    }

    public function testRedirectsToLoginWhenTheSessionWasEnded(): void
    {
        $this->impersonationService->expects($this->once())->method('StopImpersonation')
            ->willReturnCallback(function (): void {
                $this->fakeServer->SetUserSession(userSession: new NullUserSession());
            });
        $page = $this->CreatePage();

        $page->PageLoad();

        $this->assertSame(['success' => true, 'redirect' => Pages::LOGIN], $page->json);
    }

    private function RestoreSession(bool $isAdmin): void
    {
        $this->impersonationService->expects($this->once())->method('StopImpersonation')
            ->willReturnCallback(function () use ($isAdmin): void {
                $this->fakeServer->SetUserSession(userSession: new FakeUserSession(isAdmin: $isAdmin));
            });
    }

    private function CreatePage(bool $postBack = true): TestSwitchBackPage
    {
        return new TestSwitchBackPage(impersonationService: $this->impersonationService, postBack: $postBack);
    }
}

class TestSwitchBackPage extends SwitchBackPage
{
    public ?array $json = null;

    public function __construct(IImpersonationService $impersonationService, private bool $postBack)
    {
        $this->server = ServiceLocator::GetServer();
        $this->impersonationService = $impersonationService;
    }

    public function IsPostBack()
    {
        return $this->postBack;
    }

    protected function SetJson($objectToSerialize, ?array $error = null, $httpResponseCode = 200)
    {
        $this->json = $objectToSerialize;
    }
}
