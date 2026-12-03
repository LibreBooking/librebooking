<?php

require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'WebServices/Requests/Account/CreateAccountRequest.php');
require_once(ROOT_DIR . 'WebServices/Requests/Account/UpdateAccountRequest.php');
require_once(ROOT_DIR . 'WebServices/Requests/Account/UpdateAccountPasswordRequest.php');
require_once(ROOT_DIR . 'WebServices/Responses/Account/AccountResponse.php');
require_once(ROOT_DIR . 'WebServices/Validators/AccountRequestValidator.php');

interface IAccountController
{
    /**
     * @param CreateAccountRequest $request
     * @return AccountControllerResult
     */
    public function Create(CreateAccountRequest $request);

    /**
     * @param UpdateAccountRequest $request
     * @param WebServiceUserSession $session
     * @return AccountControllerResult
     */
    public function Update(UpdateAccountRequest $request, WebServiceUserSession $session);

    /**
     * @param UpdateAccountPasswordRequest $request
     * @param WebServiceUserSession $session
     * @return AccountControllerResult
     */
    public function UpdatePassword(UpdateAccountPasswordRequest $request, WebServiceUserSession $session);

    /**
     * @param WebServiceUserSession $session
     * @return User
     */
    public function LoadUser(WebServiceUserSession $session);

    /**
     * @param WebServiceUserSession $session
     * @return IEntityAttributeList
     */
    public function GetUserAttributes(WebServiceUserSession $session);
}

class AccountController implements IAccountController
{
    /**
     * @var IRegistration
     */
    private $registration;
    /**
     * @var IUserRepository
     */
    private $userRepository;
    /**
     * @var PasswordEncryption
     */
    private $passwordEncryption;
    /**
     * @var IAttributeService
     */
    private $attributeService;

    public function __construct(
        IRegistration $registration,
        IUserRepository $userRepository,
        private readonly IAccountRequestValidator $requestValidator,
        PasswordEncryption $passwordEncryption,
        IAttributeService $attributeService
    ) {
        $this->registration = $registration;
        $this->userRepository = $userRepository;
        $this->passwordEncryption = $passwordEncryption;
        $this->attributeService = $attributeService;
    }

    public function Create(CreateAccountRequest $request)
    {
        $errors = $this->requestValidator->ValidateCreate($request);

        if (!empty($errors)) {
            return new AccountControllerResult(null, $errors);
        }

        $attributes = $this->GetSelfServiceAttributeValues(customAttributes: $request->GetCustomAttributes());

        $user = $this->registration->Register(
            $request->userName,
            $request->emailAddress,
            $request->firstName,
            $request->lastName,
            $request->password,
            $request->GetTimezone(),
            $request->GetLanguage(),
            null,
            $request->GetAdditionalFields(),
            $attributes,
            null,
            $request->acceptTermsOfService
        );

        return new AccountControllerResult(
            userId: $user->Id(),
            messages: $user->StatusId() == AccountStatus::AWAITING_ACTIVATION ? [] : null
        );
    }

    public function Update(UpdateAccountRequest $request, WebServiceUserSession $session)
    {
        $errors = $this->requestValidator->ValidateUpdate($request, $session);

        if (!empty($errors)) {
            return new AccountControllerResult(null, $errors);
        }

        $user = $this->userRepository->LoadById($session->UserId);
        $attributes = $this->GetSelfServiceAttributeValues(customAttributes: $request->GetCustomAttributes());

        $user->ChangeName($request->firstName, $request->lastName);
        $user->ChangeEmailAddress($request->emailAddress);
        $user->ChangeUsername($request->userName);
        $user->ChangeTimezone($request->GetTimezone());
        $user->ChangeAttributes($request->phone, $request->organization, $request->position);
        $user->ChangeCustomAttributes($attributes);
        $user->ChangeEmailAddress($request->emailAddress);
        $user->ChangeLanguage($request->GetLanguage());

        $this->userRepository->Update($user);

        return new AccountControllerResult($user->Id());
    }

    /**
     * Account requests are made by the account owner, who may not set admin
     * only attributes.
     *
     * @param iterable<object> $customAttributes the request's attribute values
     * @return AttributeValue[]
     */
    private function GetSelfServiceAttributeValues(iterable $customAttributes): array
    {
        $attributes = [];
        foreach ($customAttributes as $a) {
            $attributes[] = new AttributeValue($a->attributeId, $a->attributeValue);
        }

        return $this->attributeService->RemoveAdminOnlyValues(
            category: CustomAttributeCategory::USER,
            attributeValues: $attributes,
        );
    }

    public function UpdatePassword(UpdateAccountPasswordRequest $request, WebServiceUserSession $session)
    {
        $errors = $this->requestValidator->ValidatePasswordUpdate($request, $session);

        if (!empty($errors)) {
            return new AccountControllerResult(null, $errors);
        }

        $user = $this->userRepository->LoadById($session->UserId);
        $password = $this->passwordEncryption->EncryptPassword($request->newPassword);
        $user->ChangePassword($password->EncryptedPassword(), $password->Salt());
        $this->userRepository->Update($user);

        return new AccountControllerResult($user->Id());
    }

    public function LoadUser(WebServiceUserSession $session)
    {
        return $this->userRepository->LoadById($session->UserId);
    }

    public function GetUserAttributes(WebServiceUserSession $session)
    {
        return $this->attributeService->GetAttributes(CustomAttributeCategory::USER, [$session->UserId]);
    }
}

class AccountControllerResult
{
    /**
     * @param int|null $userId null when the request failed
     * @param string[] $errors
     * @param string[]|null $messages
     */
    public function __construct(private ?int $userId, private array $errors = [], private ?array $messages = [])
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
     * @return string[]
     */
    public function Errors()
    {
        return $this->errors;
    }

    /**
     * @return string[]|null
     */
    public function Messages()
    {
        return $this->messages;
    }
}
