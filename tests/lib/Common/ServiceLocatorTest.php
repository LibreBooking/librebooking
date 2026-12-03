<?php

declare(strict_types=1);

class ServiceLocatorTest extends TestBase
{
    private const API_USER_ID = 456;

    private FakeRestServer $apiServer;

    public function setUp(): void
    {
        parent::setUp();

        $this->apiServer = new FakeRestServer();
        $this->apiServer->SetSession(session: new FakeWebServiceUserSession(id: self::API_USER_ID));
        ServiceLocator::SetApiServer(apiServer: $this->apiServer);
    }

    public function tearDown(): void
    {
        ServiceLocator::SetApiServer(apiServer: null);

        parent::tearDown();
    }

    public function testAnApiRequestIsMadeByTheUserOfItsToken(): void
    {
        // a browser session of another account is sent along with the token
        $this->assertNotSame(self::API_USER_ID, $this->fakeUser->UserId);

        $this->assertSame($this->apiServer->GetSession(), ServiceLocator::GetUserSession());
    }

    public function testAnApiRequestThatIsNotAuthenticatedHasNoUser(): void
    {
        // the browser session sent along with it is not used
        $this->apiServer->session = null;

        $this->assertNull(ServiceLocator::GetUserSession());
    }

    public function testAWebRequestIsMadeByTheUserOfTheBrowserSession(): void
    {
        ServiceLocator::SetApiServer(apiServer: null);

        $this->assertSame($this->fakeUser, ServiceLocator::GetUserSession());
    }
}
