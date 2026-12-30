<?php

require_once(ROOT_DIR . 'WebServices/Requests/User/CreateUserRequest.php');
require_once(ROOT_DIR . 'WebServices/Requests/User/UpdateUserRequest.php');
require_once(ROOT_DIR . 'WebServices/Validators/UserRequestValidator.php');
require_once(ROOT_DIR . 'lib/Application/User/namespace.php');

interface IUserSaveController
{
    /**
     * @param CreateUserRequest $request
     * @param WebServiceUserSession $session
     * @return UserControllerResult
     */
    public function Create($request, $session);

    /**
     * @param int $userId
     * @param UpdateUserRequest $request
     * @param WebServiceUserSession $session
     * @return UserControllerResult
     */
    public function Update($userId, $request, $session);

    /**
     * @param int $userId
     * @param WebServiceUserSession $session
     * @return UserControllerResult
     */
    public function Delete($userId, $session);

    /**
     * @param int $userId
     * @param string $password
     * @param WebServiceUserSession $session
     * @return UserControllerResult
     */
    public function UpdatePassword($userId, $password, $session);
}

class UserSaveController implements IUserSaveController
{
    /**
     * @var IManageUsersServiceFactory
     */
    private $serviceFactory;

    public function __construct(IManageUsersServiceFactory $serviceFactory, private readonly IUserRequestValidator $requestValidator)
    {
        $this->serviceFactory = $serviceFactory;
    }

    public function Create($request, $session)
    {
        $errors = $this->requestValidator->ValidateCreateRequest($request);

        if (!empty($errors)) {
            return new UserControllerResult(null, $errors);
        }

        $userService = $this->serviceFactory->CreateAdmin();

        $extraAttributes = [UserAttribute::Phone => $request->phone, UserAttribute::Organization => $request->organization, UserAttribute::Position => $request->position];
        $customAttributes = AttributeValueRequest::ToSubmitted(requests: $request->GetCustomAttributes());

        $user = $userService->AddUser(
            username: $request->userName,
            email: $request->emailAddress,
            firstName: $request->firstName,
            lastName: $request->lastName,
            password: $request->password,
            timezone: $request->timezone,
            language: $request->language,
            homePageId: Pages::DEFAULT_HOMEPAGE_ID,
            extraAttributes: $extraAttributes,
            customAttributes: $customAttributes,
            groupIds: $request->groups ?? []
        );

        if ($user == null) {
            return new UserControllerResult(null, ['Only application administrators may create users']);
        }

        $userService->ChangeGroups($user, $request->groups);

        return new UserControllerResult($user->Id());
    }

    public function Update($userId, $request, $session)
    {
        $errors = $this->requestValidator->ValidateUpdateRequest($userId, $request);

        if (!empty($errors)) {
            return new UserControllerResult(null, $errors);
        }

        $userService = $this->serviceFactory->CreateAdmin();

        $extraAttributes = [UserAttribute::Phone => $request->phone, UserAttribute::Organization => $request->organization, UserAttribute::Position => $request->position];
        $customAttributes = AttributeValueRequest::ToSubmitted(requests: $request->GetCustomAttributes());

        // the values apply to the groups the request gives, as ChangeGroups sets them below
        $user = $userService->UpdateUser(
            userId: $userId,
            username: $request->userName,
            email: $request->emailAddress,
            firstName: $request->firstName,
            lastName: $request->lastName,
            timezone: $request->timezone,
            extraAttributes: $extraAttributes,
            customAttributes: $customAttributes,
            groupIds: $request->groups,
        );

        if ($user == null) {
            return new UserControllerResult(null, ['Only application administrators may update users']);
        }

        $userService->ChangeGroups($user, $request->groups);

        return new UserControllerResult($userId);
    }

    public function Delete($userId, $session)
    {
        $userService = $this->serviceFactory->CreateAdmin();
        $userService->DeleteUser($userId);

        return new UserControllerResult($userId);
    }

    public function UpdatePassword($userId, $password, $session)
    {
        $errors = $this->requestValidator->ValidateUpdatePasswordRequest($userId, $password);

        if (!empty($errors)) {
            return new UserControllerResult(null, $errors);
        }

        $userService = $this->serviceFactory->CreateAdmin();
        $userService->UpdatePassword($userId, $password);

        return new UserControllerResult($userId);
    }
}

class UserControllerResult
{
    /**
     * @param int|null $userId null when the request failed
     * @param string[] $errors
     */
    public function __construct(private ?int $userId, private array $errors = [])
    {
    }

    /**
     * @return bool
     */
    public function WasSuccessful()
    {
        return !empty($this->userId) && empty($this->errors);
    }

    /**
     * @return int|null
     */
    public function UserId()
    {
        return $this->userId;
    }

    /**
     * @return array|string[]
     */
    public function Errors()
    {
        return $this->errors;
    }
}
