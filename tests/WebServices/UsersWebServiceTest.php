<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'WebServices/UsersWebService.php');

class UsersWebServiceTest extends TestBase
{
    /**
     * @var FakeRestServer
     */
    private $server;

    /**
     * @var UsersWebService
     */
    private $service;

    /**
     * @var IUserRepository|PHPUnit\Framework\MockObject\MockObject
     */
    private $userRepository;

    /**
     * @var IUserRepositoryFactory|PHPUnit\Framework\MockObject\MockObject
     */
    private $userRepositoryFactory;

    private IAttributeService&\PHPUnit\Framework\MockObject\Stub $attributeService;

    public function setUp(): void
    {
        parent::setup();

        $this->server = new FakeRestServer();
        $this->userRepository = $this->createMock('IUserRepository');
        $this->userRepositoryFactory = $this->createMock('IUserRepositoryFactory');
        $this->attributeService = $this->createStub('IAttributeService');

        $this->service = $this->createService();
    }

    private function createService(?IAttributeService $attributeService = null): UsersWebService
    {
        return new UsersWebService(
            server: $this->server,
            repositoryFactory: $this->userRepositoryFactory,
            attributeService: $attributeService ?? $this->attributeService
        );
    }

    public function testGetsAllUsers()
    {
        $userId = 123232;
        $userItemView = new UserItemView();
        $userItemView->Id = $userId;
        $userItemView->DateCreated = Date::Now();
        $userItemView->LastLogin = Date::Now();

        $userList = [$userItemView];
        $users = new PageableData($userList);
        $attributes = [new FakeCustomAttribute(1), new FakeCustomAttribute(2)];

        $username = 'username';
        $position = 'position';
        $att1 = 'att1';

        $this->server->SetQueryString(WebServiceQueryStringKeys::USERNAME, $username);
        $this->server->SetQueryString(WebServiceQueryStringKeys::POSITION, $position);
        $this->server->SetQueryString('att1', $att1);

        $expectedFilter = new UserFilter($username, null, null, null, null, null, $position, [new LBAttribute($attributes[0], $att1)]);

        $this->userRepositoryFactory->expects($this->once())
                ->method('Create')
                ->with($this->equalTo($this->server->GetSession()))
                ->willReturn($this->userRepository);

        $this->userRepository->expects($this->once())
                ->method('GetList')
                ->with($this->isNull(), $this->isNull(), $this->isNull(), $this->isNull(), $expectedFilter->GetFilter(), AccountStatus::ACTIVE)
                ->willReturn($users);

        $attributeService = $this->createMock(IAttributeService::class);
        $attributeService->expects($this->once())
                ->method('GetByCategory')
                ->with($this->equalTo(CustomAttributeCategory::USER))
                ->willReturn($attributes);

        $expectedResponse = new UsersResponse($this->server, $userList, [1 => 'fakeCustomAttribute1', 2 => 'fakeCustomAttribute2']);

        $this->createService(attributeService: $attributeService)->GetUsers();

        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    public function testGetsASingleUserIfAllowed()
    {
        $sessionUserId = $this->server->GetSession()->UserId;

        $userId = 999;
        $this->HideUsers(true);

        $user = new FakeUser($userId);
        $me = new FakeUser($sessionUserId);
        $me->_SetIsAdminForUser(true);

        $attributes = $this->createStub('IEntityAttributeList');

        $this->userRepositoryFactory->expects($this->once())
                ->method('Create')
                ->with($this->equalTo($this->server->GetSession()))
                ->willReturn($this->userRepository);

        $this->userRepository->expects($this->exactly(2))
                ->method('LoadById')
                ->willReturnMap(
                    [
                        [$userId, $user],
                        [$sessionUserId, $me]
                    ]
                );

        $attributeService = $this->createMock(IAttributeService::class);
        $attributeService->expects($this->once())
                ->method('GetAttributes')
                ->with($this->equalTo(CustomAttributeCategory::USER), $this->equalTo([$userId]))
                ->willReturn($attributes);

        $expectedResponse = new UserResponse($this->server, $user, $attributes);

        $this->createService(attributeService: $attributeService)->GetUser($userId);

        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    public function testGetsASingleUserIfCurrentUserIdMatches()
    {
        $userId = $this->server->GetSession()->UserId;
        $user = new FakeUser($userId);

        $this->HideUsers(true);

        $attributes = $this->createStub('IEntityAttributeList');

        $this->userRepositoryFactory->expects($this->once())
                ->method('Create')
                ->with($this->equalTo($this->server->GetSession()))
                ->willReturn($this->userRepository);

        $this->userRepository->expects($this->once())
                ->method('LoadById')
                ->with($this->equalTo($userId))
                ->willReturn($user);

        $attributeService = $this->createMock(IAttributeService::class);
        $attributeService->expects($this->once())
                ->method('GetAttributes')
                ->with($this->equalTo(CustomAttributeCategory::USER), $this->equalTo([$userId]))
                ->willReturn($attributes);

        $expectedResponse = new UserResponse($this->server, $user, $attributes);

        $this->createService(attributeService: $attributeService)->GetUser($userId);

        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    public function testWhenUserIsNotFound()
    {
        $userId = 999;
        $this->HideUsers(false);

        $this->userRepositoryFactory->expects($this->once())
                ->method('Create')
                ->with($this->equalTo($this->server->GetSession()))
                ->willReturn($this->userRepository);

        $this->userRepository->expects($this->once())
                ->method('LoadById')
                ->with($this->equalTo($userId))
                ->willReturn(User::Null());

        $expectedResponse = RestResponse::NotFound();

        $this->service->GetUser($userId);

        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
        $this->assertEquals(RestResponse::NOT_FOUND_CODE, $this->server->_LastResponseCode);
    }

    public function testWhenNotAllowedToGetUser()
    {
        $sessionUserId = $this->server->GetSession()->UserId;

        $userId = 999;
        $this->HideUsers(true);

        $user = new FakeUser($userId);
        $me = new FakeUser($sessionUserId);
        $me->_SetIsAdminForUser(false);
        $attributes = $this->createStub('IEntityAttributeList');

        $this->userRepositoryFactory->expects($this->once())
                ->method('Create')
                ->with($this->equalTo($this->server->GetSession()))
                ->willReturn($this->userRepository);

        $this->userRepository->expects($this->exactly(2))
                ->method('LoadById')
                ->willReturnMap(
                    [
                        [$userId, $user],
                        [$sessionUserId, $me]
                    ]
                );

        $attributeService = $this->createMock(IAttributeService::class);
        $attributeService->expects($this->once())
                ->method('GetAttributes')
                ->with($this->equalTo(CustomAttributeCategory::USER), $this->equalTo([$userId]))
                ->willReturn($attributes);

        $this->createService(attributeService: $attributeService)->GetUser($userId);

        $this->assertEquals(RestResponse::Unauthorized(), $this->server->_LastResponse);
        $this->assertEquals(RestResponse::UNAUTHORIZED_CODE, $this->server->_LastResponseCode);
    }

    public function testWhenNotHidingUserDetails()
    {
        $this->HideUsers(false);

        $userId = 999;
        $user = new FakeUser($userId);

        $attributes = $this->createStub('IEntityAttributeList');

        $this->userRepositoryFactory->expects($this->once())
                ->method('Create')
                ->with($this->equalTo($this->server->GetSession()))
                ->willReturn($this->userRepository);

        $this->userRepository->expects($this->once())
                ->method('LoadById')
                ->with($this->equalTo($userId))
                ->willReturn($user);

        $attributeService = $this->createMock(IAttributeService::class);
        $attributeService->expects($this->once())
                ->method('GetAttributes')
                ->with($this->equalTo(CustomAttributeCategory::USER), $this->equalTo([$userId]))
                ->willReturn($attributes);

        $expectedResponse = new UserResponse($this->server, $user, $attributes);

        $this->createService(attributeService: $attributeService)->GetUser($userId);

        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    private function HideUsers($hide)
    {
        $this->fakeConfig->SetKey(ConfigKeys::PRIVACY_HIDE_USER_DETAILS, $hide);
    }
}
