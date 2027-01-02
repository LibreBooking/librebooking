<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'WebServices/Validators/UserRequestValidator.php');
require_once(ROOT_DIR . 'tests/WebServices/Validators/RequiredColorFixture.php');

class UserRequestValidatorTest extends TestBase
{
    private const int USER_ID = 7;
    private const int OTHER_USER_ID = 8;

    private IAttributeService&\PHPUnit\Framework\MockObject\Stub $attributeService;

    /**
     * @var UserRequestValidator
     */
    private $validator;

    private IUserViewRepository&\PHPUnit\Framework\MockObject\Stub $userRepository;

    public function setUp(): void
    {
        parent::setup();

        $this->attributeService = $this->createStub('IAttributeService');
        $this->userRepository = $this->createStub('IUserViewRepository');

        $this->validator = $this->createValidator();
    }

    private function createValidator(
        ?IAttributeService $attributeService = null,
        ?IUserViewRepository $userRepository = null
    ): UserRequestValidator {
        return new UserRequestValidator(
            attributeService: $attributeService ?? $this->attributeService,
            userRepository: $userRepository ?? $this->userRepository
        );
    }

    public function testWhenCreateRequestIsJunk()
    {
        $errors = $this->validator->ValidateCreateRequest(null);
        $this->assertEquals(1, count($errors));
    }

    public function testCreateRequiredFields()
    {
        $this->stubSuccessfulAttributeValidation();
        $request = CreateUserRequest::Example();
        $request->firstName = null;
        $request->lastName = '';
        $request->userName = ' ';
        $request->timezone = ' ';
        $request->language = ' ';
        $request->password = ' ';

        $errors = $this->validator->ValidateCreateRequest($request);
        $this->assertTrue(count($errors) == 6);
    }

    public function testCreateValidatesEmailFormat()
    {
        $this->stubSuccessfulAttributeValidation();
        $request = CreateUserRequest::Example();
        $request->emailAddress = 'aaaaaa.com';
        $errors = $this->validator->ValidateCreateRequest($request);
        $this->assertTrue(count($errors) == 1);
    }

    public function testCreateValidatesExistingEmailAndUsername()
    {
        $this->stubSuccessfulAttributeValidation();
        $request = CreateUserRequest::Example();

        $userRepository = $this->createMock(IUserViewRepository::class);
        $userRepository->expects($this->exactly(2))
                ->method('UserExists')
                ->willReturnMap(
                    [
                        [$request->emailAddress, null, 1],
                        [null, $request->userName, 1]
                    ]
                );

        $errors = $this->createValidator(userRepository: $userRepository)->ValidateCreateRequest($request);
        $this->assertTrue(count($errors) == 2);
    }

    public function testCreateValidatesAttributes()
    {
        $request = CreateUserRequest::Example();
        $result = new AttributeServiceValidationResult(false, ['error']);
        $attributeService = $this->createMock(IAttributeService::class);
        $attributeService->expects($this->once())
                ->method('Validate')
                ->with(
                    $this->equalTo(CustomAttributeCategory::USER),
                    $this->equalTo([new AttributeValue($request->customAttributes[0]->attributeId, $request->customAttributes[0]->attributeValue)])
                )
                ->willReturn($result);

        $errors = $this->createValidator(attributeService: $attributeService)->ValidateCreateRequest($request);
        $this->assertTrue(count($errors) == 1);
    }

    public function testWhenUpdateRequestIsJunk()
    {
        $errors = $this->validator->ValidateUpdateRequest(1, null);
        $this->assertEquals(1, count($errors));
    }

    public function testUpdateRequiredFields()
    {
        $this->stubSuccessfulAttributeValidation();
        $request = UpdateUserRequest::Example();
        $request->firstName = null;
        $request->lastName = '';
        $request->userName = ' ';
        $request->timezone = ' ';

        $errors = $this->validator->ValidateUpdateRequest(1, $request);
        $this->assertTrue(count($errors) == 4);
    }

    public function testUpdateValidatesEmailFormat()
    {
        $this->stubSuccessfulAttributeValidation();
        $request = UpdateUserRequest::Example();
        $request->emailAddress = 'aaaaaa.com';
        $errors = $this->validator->ValidateUpdateRequest(1, $request);
        $this->assertTrue(count($errors) == 1);
    }

    public function testUpdateValidatesExistingEmail()
    {
        $this->stubSuccessfulAttributeValidation();
        $request = UpdateUserRequest::Example();

        $userRepository = $this->createMock(IUserViewRepository::class);
        $userRepository->expects($this->exactly(2))
                ->method('UserExists')
                ->willReturnMap(
                    [
                        [$request->emailAddress, null, 2],
                        [null, $request->userName, 1]
                    ]
                );

        $validator = $this->createValidator(userRepository: $userRepository);
        $errors = $validator->ValidateUpdateRequest(userId: 1, updateRequest: $request);
        $this->assertTrue(count($errors) == 1);
    }

    public function testUpdateValidatesExistingUsername()
    {
        $this->stubSuccessfulAttributeValidation();
        $request = UpdateUserRequest::Example();

        $userRepository = $this->createMock(IUserViewRepository::class);
        $userRepository->expects($this->exactly(2))
                ->method('UserExists')
                ->willReturnMap(
                    [
                        [$request->emailAddress, null, 1],
                        [null, $request->userName, 2]
                    ]
                );

        $validator = $this->createValidator(userRepository: $userRepository);
        $errors = $validator->ValidateUpdateRequest(userId: 1, updateRequest: $request);
        $this->assertTrue(count($errors) == 1);
    }

    public function testUpdateValidatesAttributes()
    {
        $request = UpdateUserRequest::Example();
        $result = new AttributeServiceValidationResult(false, ['error']);
        $attributeService = $this->createMock(IAttributeService::class);
        $attributeService->expects($this->once())
                ->method('Validate')
                ->with(
                    $this->equalTo(CustomAttributeCategory::USER),
                    $this->equalTo([new AttributeValue($request->customAttributes[0]->attributeId, $request->customAttributes[0]->attributeValue)])
                )
                ->willReturn($result);

        $validator = $this->createValidator(attributeService: $attributeService);
        $errors = $validator->ValidateUpdateRequest(userId: 1, updateRequest: $request);
        $this->assertTrue(count($errors) == 1);
    }

    /**
     * @return array<string, array{int|null}>
     */
    public static function saveOperations(): array
    {
        return [
            'create' => [null],
            'update' => [self::USER_ID],
        ];
    }

    /**
     * @param int|null $userId ID of the user being updated, or null for creation.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('saveOperations')]
    public function testChecksAttributesOnlyAdminsMayChange(?int $userId): void
    {
        $validator = new UserRequestValidator(
            attributeService: RequiredColorFixture::service(
                category: CustomAttributeCategory::USER,
                adminOnly: true
            ),
            userRepository: $this->userRepository
        );

        $errors = $this->validateSave(
            validator: $validator,
            attributes: [RequiredColorFixture::value('blue')],
            userId: $userId
        );

        $this->assertSame([RequiredColorFixture::invalidMessage()], $errors);
    }

    /**
     * @param int|null $userId ID of the user being updated, or null for creation.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('saveOperations')]
    public function testAdminCanLeaveARegularRequiredAttributeEmpty(?int $userId): void
    {
        $validator = new UserRequestValidator(
            attributeService: RequiredColorFixture::service(
                category: CustomAttributeCategory::USER,
                adminOnly: false
            ),
            userRepository: $this->userRepository
        );

        $errors = $this->validateSave(
            validator: $validator,
            attributes: [RequiredColorFixture::value('')],
            userId: $userId
        );

        $this->assertSame([], $errors);
    }

    public function testUpdateChecksAnAttributeLimitedToTheUser(): void
    {
        $validator = new UserRequestValidator(
            attributeService: RequiredColorFixture::service(
                category: CustomAttributeCategory::USER,
                adminOnly: true,
                entityIds: [self::USER_ID]
            ),
            userRepository: $this->userRepository
        );

        $errors = $this->validateSave(
            validator: $validator,
            attributes: [RequiredColorFixture::value('blue')],
            userId: self::USER_ID
        );

        $this->assertSame([RequiredColorFixture::invalidMessage()], $errors);
    }

    public function testUpdateSkipsAnAttributeLimitedToAnotherUser(): void
    {
        $validator = new UserRequestValidator(
            attributeService: RequiredColorFixture::service(
                category: CustomAttributeCategory::USER,
                adminOnly: true,
                entityIds: [self::USER_ID]
            ),
            userRepository: $this->userRepository
        );

        $errors = $this->validateSave(
            validator: $validator,
            attributes: [RequiredColorFixture::value('blue')],
            userId: self::OTHER_USER_ID
        );

        $this->assertSame([], $errors);
    }

    /**
     * @param UserRequestValidator $validator The validator under test.
     * @param list<AttributeValueRequest> $attributes Custom attributes submitted with the request.
     * @param int|null $userId ID of the user being updated, or null for creation.
     * @return string[] Validation errors, empty on success.
     */
    private function validateSave(
        UserRequestValidator $validator,
        array $attributes,
        ?int $userId
    ): array {
        if ($userId === null) {
            $request = CreateUserRequest::Example();
            $request->customAttributes = $attributes;

            return $validator->ValidateCreateRequest(createRequest: $request);
        }

        $request = UpdateUserRequest::Example();
        $request->customAttributes = $attributes;

        return $validator->ValidateUpdateRequest(userId: $userId, updateRequest: $request);
    }

    private function stubSuccessfulAttributeValidation(): void
    {
        $this->attributeService->method('Validate')
                ->willReturn(new AttributeServiceValidationResult(isValid: true, errors: []));
    }
}
