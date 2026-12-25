<?php

use LibreBooking\Domain\Attribute\AttributeSubject;

require_once(ROOT_DIR . 'lib/Common/Validators/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');
require_once(ROOT_DIR . 'WebServices/Validators/RequestRequiredValueValidator.php');
require_once(ROOT_DIR . 'WebServices/Requests/User/CreateUserRequest.php');
require_once(ROOT_DIR . 'WebServices/Requests/User/UpdateUserRequest.php');

use LibreBooking\Domain\Attribute\AttributeCategory;

interface IUserRequestValidator
{
    /**
     * @param CreateUserRequest|null $createRequest null is rejected with an error
     * @return array|string[]
     */
    public function ValidateCreateRequest($createRequest);

    /**
     * @param int $userId
     * @param UpdateUserRequest|null $updateRequest null is rejected with an error
     * @return array|string[]
     */
    public function ValidateUpdateRequest($userId, $updateRequest);

    /**
     * @param int $userId
     * @param string $password
     * @return string[]
     */
    public function ValidateUpdatePasswordRequest($userId, $password);
}

class UserRequestValidator implements IUserRequestValidator
{
    /**
     * @var IAttributeService
     */
    private $attributeService;

    /**
     * @var IUserViewRepository
     */
    private $userRepository;

    public function __construct(IAttributeService $attributeService, IUserViewRepository $userRepository)
    {
        $this->attributeService = $attributeService;
        $this->userRepository = $userRepository;
    }

    public function ValidateCreateRequest($createRequest)
    {
        if (empty($createRequest)) {
            return ['Request was not properly formatted'];
        }

        $validators[] = new RequestRequiredValueValidator($createRequest->password, 'password');
        $validators[] = new RequestRequiredValueValidator($createRequest->language, 'language');
        $validators[] = new UniqueEmailValidator($this->userRepository, $createRequest->emailAddress);
        $validators[] = new UniqueUserNameValidator($this->userRepository, $createRequest->userName);

        return $this->Validate(request: $createRequest, additionalValidators: $validators, subjects: [$this->attributeService->NewUserSubject(groupIds: $createRequest->groups ?? [])]);
    }

    public function ValidateUpdateRequest($userId, $updateRequest)
    {
        if (empty($updateRequest)) {
            return ['Request was not properly formatted'];
        }

        $validators[] = new UniqueEmailValidator($this->userRepository, $updateRequest->emailAddress, $userId);
        $validators[] = new UniqueUserNameValidator($this->userRepository, $updateRequest->userName, $userId);

        $subjects = $updateRequest->groups === null ? [] : [AttributeSubject::forUser(userId: (int) $userId, groupIds: array_values(array_unique(array: array_map(callback: intval(...), array: $updateRequest->groups))))];

        return $this->Validate(
            request: $updateRequest,
            additionalValidators: $validators,
            userId: $userId,
            subjects: $subjects
        );
    }

    public function ValidateUpdatePasswordRequest($userId, $password)
    {
        $validator = new PasswordComplexityValidator($password);
        $validator->Validate();

        if (!$validator->IsValid()) {
            return $validator->Messages();
        }

        return [];
    }

    /**
     * @param UserRequestBase $request The user creation or update request.
     * @param IValidator[] $additionalValidators Additional validators specific to the operation.
     * @param int|null $userId ID of the user being updated, or null when creating one.
     * @param list<AttributeSubject> $subjects see AttributeValidator
     * @return list<string> Validation errors, empty on success.
     */
    private function Validate(
        UserRequestBase $request,
        array $additionalValidators = [],
        ?int $userId = null,
        array $subjects = []
    ): array {
        $validators = $additionalValidators;
        $validators[] = new RequestRequiredValueValidator($request->firstName, 'firstName');
        $validators[] = new RequestRequiredValueValidator($request->lastName, 'lastName');
        $validators[] = new RequestRequiredValueValidator($request->userName, 'userName');
        $validators[] = new RequestRequiredValueValidator($request->timezone, 'timezone');
        $validators[] = new EmailValidator($request->emailAddress);

        $attributes = [];
        foreach ($request->GetCustomAttributes() as $attribute) {
            $attributes[(int) $attribute->attributeId] = (string) ($attribute->attributeValue ?? '');
        }
        $validators[] = new AttributeValidator(
            service: $this->attributeService,
            category: AttributeCategory::User->value,
            attributes: $attributes,
            entityId: $userId,
            isAdmin: true,
            subjects: $subjects
        );

        $errors = [];
        /** @var IValidator $validator */
        foreach ($validators as $validator) {
            $validator->Validate();
            if (!$validator->IsValid()) {
                foreach ($validator->Messages() as $message) {
                    $errors[] = $message;
                }
            }
        }
        return $errors;
    }
}
