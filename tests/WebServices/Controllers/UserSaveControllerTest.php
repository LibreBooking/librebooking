<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'WebServices/Controllers/UserSaveController.php');

class UserSaveControllerTest extends TestBase
{
    private IManageUsersServiceFactory&\PHPUnit\Framework\MockObject\Stub $manageUserServiceFactory;

    private IUserRequestValidator&\PHPUnit\Framework\MockObject\Stub $requestValidator;

    public function setUp(): void
    {
        parent::setup();

        $this->manageUserServiceFactory = $this->createStub('IManageUsersServiceFactory');
        $this->requestValidator = $this->createStub('IUserRequestValidator');
    }

    private function createController(
        ?IManageUsersServiceFactory $serviceFactory = null,
        ?IUserRequestValidator $requestValidator = null
    ): UserSaveController {
        return new UserSaveController(
            serviceFactory: $serviceFactory ?? $this->manageUserServiceFactory,
            requestValidator: $requestValidator ?? $this->requestValidator
        );
    }

    public function testCreatesNewUser()
    {
        $createdUserId = 123;
        $createdUser = new FakeUser($createdUserId);

        $request = CreateUserRequest::Example();
        $session = new FakeWebServiceUserSession(123);

        $requestValidator = $this->createMock(IUserRequestValidator::class);
        $requestValidator->expects($this->once())
                               ->method('ValidateCreateRequest')
                               ->with($this->equalTo($request))
                               ->willReturn(null);

        $manageUsersService = $this->createMock(IManageUsersService::class);
        $manageUserServiceFactory = $this->createMock(IManageUsersServiceFactory::class);
        $manageUserServiceFactory->expects($this->once())
                                       ->method('CreateAdmin')
                                       ->willReturn($manageUsersService);

        $manageUsersService->expects($this->once())
                                 ->method('AddUser')
                                 ->with(
                                     $this->equalTo($request->userName),
                                     $this->equalTo($request->emailAddress),
                                     $this->equalTo($request->firstName),
                                     $this->equalTo($request->lastName),
                                     $this->equalTo($request->password),
                                     $this->equalTo($request->timezone),
                                     $this->equalTo($request->language),
                                     $this->equalTo(Pages::DEFAULT_HOMEPAGE_ID),
                                     $this->equalTo([UserAttribute::Phone => $request->phone, UserAttribute::Organization => $request->organization, UserAttribute::Position => $request->position]),
                                     $this->equalTo([new AttributeValue(
                                         $request->customAttributes[0]->attributeId,
                                         $request->customAttributes[0]->attributeValue
                                     )])
                                 )
                                 ->willReturn($createdUser);

        $controller = $this->createController(
            serviceFactory: $manageUserServiceFactory,
            requestValidator: $requestValidator
        );
        $result = $controller->Create(request: $request, session: $session);

        $expectedResult = new UserControllerResult($createdUserId);
        $this->assertEquals($expectedResult, $result);
        $this->assertTrue($result->WasSuccessful());
    }

    public function testValidatesCreateRequest()
    {
        $request = CreateUserRequest::Example();
        $session = new FakeWebServiceUserSession(123);

        $errors = ['error'];

        $requestValidator = $this->createMock(IUserRequestValidator::class);
        $requestValidator->expects($this->once())
                               ->method('ValidateCreateRequest')
                               ->with($this->equalTo($request))
                               ->willReturn($errors);

        $controller = $this->createController(requestValidator: $requestValidator);
        $result = $controller->Create(request: $request, session: $session);

        $this->assertFalse($result->WasSuccessful());
        $this->assertEquals($errors, $result->Errors());
    }

    public function testUpdatesUser()
    {
        $userId = 123;
        $user = new FakeUser($userId);
        $request = UpdateUserRequest::Example();
        $session = new FakeWebServiceUserSession(123);

        $requestValidator = $this->createMock(IUserRequestValidator::class);
        $requestValidator->expects($this->once())
                               ->method('ValidateUpdateRequest')
                               ->with($this->equalTo($userId), $this->equalTo($request))
                               ->willReturn(null);

        $manageUsersService = $this->createMock(IManageUsersService::class);
        $manageUserServiceFactory = $this->createMock(IManageUsersServiceFactory::class);
        $manageUserServiceFactory->expects($this->once())
                                       ->method('CreateAdmin')
                                       ->willReturn($manageUsersService);

        $manageUsersService->expects($this->once())
                                 ->method('UpdateUser')
                                 ->with(
                                     $this->equalTo($userId),
                                     $this->equalTo($request->userName),
                                     $this->equalTo($request->emailAddress),
                                     $this->equalTo($request->firstName),
                                     $this->equalTo($request->lastName),
                                     $this->equalTo($request->timezone),
                                     $this->equalTo([UserAttribute::Phone => $request->phone, UserAttribute::Organization => $request->organization, UserAttribute::Position => $request->position]),
                                     $this->equalTo([new AttributeValue(
                                         $request->customAttributes[0]->attributeId,
                                         $request->customAttributes[0]->attributeValue
                                     )])
                                 )
                                 ->willReturn($user);


        $controller = $this->createController(
            serviceFactory: $manageUserServiceFactory,
            requestValidator: $requestValidator
        );
        $result = $controller->Update(userId: $userId, request: $request, session: $session);

        $expectedResult = new UserControllerResult($userId);
        $this->assertEquals($expectedResult, $result);
        $this->assertTrue($result->WasSuccessful());
    }

    public function testValidatesUpdateRequest()
    {
        $request = UpdateUserRequest::Example();
        $session = new FakeWebServiceUserSession(123);

        $errors = ['error'];

        $requestValidator = $this->createMock(IUserRequestValidator::class);
        $requestValidator->expects($this->once())
                               ->method('ValidateUpdateRequest')
                               ->with($this->equalTo(1), $this->equalTo($request))
                               ->willReturn($errors);

        $controller = $this->createController(requestValidator: $requestValidator);
        $result = $controller->Update(userId: 1, request: $request, session: $session);

        $this->assertFalse($result->WasSuccessful());
        $this->assertEquals($errors, $result->Errors());
    }

    public function testDeletesUser()
    {
        $userId = 99;
        $session = new FakeWebServiceUserSession(123);

        $manageUsersService = $this->createMock(IManageUsersService::class);
        $manageUserServiceFactory = $this->createMock(IManageUsersServiceFactory::class);
        $manageUserServiceFactory->expects($this->once())
                                       ->method('CreateAdmin')
                                       ->willReturn($manageUsersService);

        $manageUsersService->expects($this->once())
                                 ->method('DeleteUser')
                                 ->with($this->equalTo($userId));

        $controller = $this->createController(serviceFactory: $manageUserServiceFactory);
        $result = $controller->Delete(userId: $userId, session: $session);

        $this->assertTrue($result->WasSuccessful());
    }

    public function testUpdatesUserPassword()
    {
        $userId = 123;
        $password = 'password';
        $session = new FakeWebServiceUserSession(123);

        $requestValidator = $this->createMock(IUserRequestValidator::class);
        $requestValidator->expects($this->once())
                               ->method('ValidateUpdatePasswordRequest')
                               ->with($this->equalTo($userId), $this->equalTo($password))
                               ->willReturn(null);

        $manageUsersService = $this->createMock(IManageUsersService::class);
        $manageUserServiceFactory = $this->createMock(IManageUsersServiceFactory::class);
        $manageUserServiceFactory->expects($this->once())
                                       ->method('CreateAdmin')
                                       ->willReturn($manageUsersService);

        $manageUsersService->expects($this->once())
                                 ->method('UpdatePassword')
                                 ->with($this->equalTo($userId), $this->equalTo($password));

        $controller = $this->createController(
            serviceFactory: $manageUserServiceFactory,
            requestValidator: $requestValidator
        );
        $result = $controller->UpdatePassword(userId: $userId, password: $password, session: $session);

        $expectedResult = new UserControllerResult($userId);
        $this->assertEquals($expectedResult, $result);
        $this->assertTrue($result->WasSuccessful());
    }
}
