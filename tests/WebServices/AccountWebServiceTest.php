<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'WebServices/AccountWebService.php');

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeValues;

class AccountWebServiceTest extends TestBase
{
    /**
     * @var AccountWebService
     */
    private $service;

    /**
     * @var FakeRestServer
     */
    private $server;

    private $controller;

    public function setUp(): void
    {
        parent::setup();

        $this->server = new FakeRestServer();
        $this->controller = new FakeAccountController();
        $this->fakeConfig->SetKey(ConfigKeys::REGISTRATION_ALLOW_SELF, 'true');
        $this->service = new AccountWebService($this->server, $this->controller);
    }

    public function testCanCreateNewUser()
    {
        $userId = 1;

        $request = new CreateAccountRequest();
        $this->server->SetRequest($request);

        $controllerResult = new AccountControllerResult($userId);

        $this->controller->_Result = $controllerResult;

        $this->service->Create();

        $this->assertEquals(new AccountActionResponse($this->server, $userId), $this->server->_LastResponse);
        $this->assertEquals($request, $this->controller->_LastRequest);
    }

    public function testFailedCreate()
    {
        $userRequest = new CreateAccountRequest();
        $this->server->SetRequest($userRequest);

        $errors = ['error'];
        $controllerResult = new AccountControllerResult(null, $errors);

        $this->controller->_Result = $controllerResult;

        $this->service->Create();

        $this->assertEquals(new FailedResponse($errors), $this->server->_LastResponse);
        $this->assertEquals(RestResponse::BAD_REQUEST_CODE, $this->server->_LastResponseCode);
        $this->assertEquals($userRequest, $this->controller->_LastRequest);
    }

    public function testCanUpdateUser()
    {
        $userId = 1;

        $userRequest = new UpdateAccountRequest();
        $this->server->SetRequest($userRequest);
        $this->server->SetSession(new WebServiceUserSession($userId));

        $controllerResult = new AccountControllerResult($userId);

        $this->controller->_Result = $controllerResult;

        $this->service->Update($userId);

        $this->assertEquals(new AccountActionResponse($this->server, $userId), $this->server->_LastResponse);
        $this->assertEquals($userRequest, $this->controller->_LastRequest);
    }

    public function testFailedUpdate()
    {
        $userId = 123;
        $userRequest = new UpdateAccountRequest();
        $this->server->SetRequest($userRequest);
        $this->server->SetSession(new WebServiceUserSession($userId));

        $errors = ['error'];
        $controllerResult = new AccountControllerResult(null, $errors);

        $this->controller->_Result = $controllerResult;

        $this->service->Update($userId);

        $this->assertEquals(new FailedResponse($errors), $this->server->_LastResponse);
        $this->assertEquals(RestResponse::BAD_REQUEST_CODE, $this->server->_LastResponseCode);
    }

    public function testCanUpdatePassword()
    {
        $userId = 1;

        $request = new UpdateAccountPasswordRequest();
        $this->server->SetRequest($request);
        $this->server->SetSession(new WebServiceUserSession($userId));

        $controllerResult = new AccountControllerResult($userId);
        $this->controller->_Result = $controllerResult;

        $this->service->UpdatePassword($userId);

        $this->assertEquals(new AccountActionResponse($this->server, $userId), $this->server->_LastResponse);
        $this->assertEquals($request, $this->controller->_LastRequest);
    }

    public function testFailedPasswordUpdate()
    {
        $userId = 123;

        $errors = ['error'];
        $controllerResult = new AccountControllerResult(null, $errors);
        $this->controller->_Result = $controllerResult;

        $this->server->SetRequest(new UpdateAccountPasswordRequest());
        $this->server->SetSession(new WebServiceUserSession($userId));

        $this->service->UpdatePassword($userId);

        $this->assertEquals(new FailedResponse($errors), $this->server->_LastResponse);
        $this->assertEquals(RestResponse::BAD_REQUEST_CODE, $this->server->_LastResponseCode);
    }

    public function testTheAccountApiHidesValuesTheUserMayNotSee(): void
    {
        $userId = 5;
        $session = new WebServiceUserSession($userId);
        $session->IsAdmin = true;
        $this->server->SetSession($session);
        $this->controller->_User = new FakeUser($userId);
        $entityValues = [];
        foreach (AttributeAccessLevel::cases() as $i => $viewLevel) {
            $this->controller->_Attributes->AddDefinition(CustomAttribute::FromDefinition(definition: new AttributeDefinition(
                id: $i + 1,
                label: $viewLevel->value,
                type: AttributeType::SingleLineText,
                category: AttributeCategory::User,
                access: new AttributeAccess(viewLevel: $viewLevel, editLevel: AttributeAccessLevel::Admin),
            )));
            $entityValues[$i + 1] = $viewLevel->value;
        }
        $this->controller->_Attributes->AddValues(entityId: $userId, values: AttributeValues::fromArray(values: $entityValues));

        $this->service->GetAccount();

        // the account is the owner's own: as on the profile, values only admins may see stay on the admin endpoints
        $this->assertInstanceOf(AccountResponse::class, $this->server->_LastResponse);
        $this->assertSame(['everyone', 'owner'], array_map(
            callback: static fn (CustomAttributeResponse $attribute): ?string => $attribute->value,
            array: $this->server->_LastResponse->customAttributes,
        ));
    }
}

class FakeAccountController implements IAccountController
{
    /**
     * @var AccountControllerResult
     */
    public $_Result;
    public $_LastRequest;
    public User $_User;
    public AttributeList $_Attributes;

    public function __construct()
    {
        $this->_User = new FakeUser();
        $this->_Attributes = new AttributeList();
    }

    public function Create(CreateAccountRequest $request)
    {
        $this->_LastRequest = $request;
        return $this->_Result;
    }

    public function Update(UpdateAccountRequest $request, WebServiceUserSession $session)
    {
        $this->_LastRequest = $request;
        return $this->_Result;
    }

    public function UpdatePassword(UpdateAccountPasswordRequest $request, WebServiceUserSession $session)
    {
        $this->_LastRequest = $request;
        return $this->_Result;
    }

    public function LoadUser(WebServiceUserSession $session)
    {
        return $this->_User;
    }

    public function GetUserAttributes(WebServiceUserSession $session)
    {
        return $this->_Attributes;
    }
}
