<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'WebServices/Validators/UserRequestValidator.php');
require_once(ROOT_DIR . 'tests/WebServices/Validators/RequiredColorFixture.php');

use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeSubject;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;

class UserRequestValidatorTest extends TestBase
{
    private const int USER_ID = 7;
    private const int OTHER_USER_ID = 8;

    private IAttributeService&\PHPUnit\Framework\MockObject\MockObject $attributeService;

    /**
     * @var UserRequestValidator
     */
    private $validator;

    private IUserViewRepository&\PHPUnit\Framework\MockObject\MockObject $userRepository;

    public function setUp(): void
    {
        parent::setup();

        $this->attributeService = $this->createMock('IAttributeService');
        $this->attributeService->method('NewUserSubject')->willReturn(AttributeSubject::forUser(userId: null));
        $this->userRepository = $this->createMock('IUserViewRepository');

        $this->validator = new UserRequestValidator($this->attributeService, $this->userRepository);
    }

    public function testWhenCreateRequestIsJunk()
    {
        $errors = $this->validator->ValidateCreateRequest(null);
        $this->assertEquals(1, count($errors));
    }

    public function testCreateRequiredFields()
    {
        $this->expectsAttributeValidator();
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
        $this->expectsAttributeValidator();
        $request = CreateUserRequest::Example();
        $request->emailAddress = 'aaaaaa.com';
        $errors = $this->validator->ValidateCreateRequest($request);
        $this->assertTrue(count($errors) == 1);
    }

    public function testCreateValidatesExistingEmailAndUsername()
    {
        $this->expectsAttributeValidator();
        $request = CreateUserRequest::Example();

        $this->userRepository->expects($this->exactly(2))
                ->method('UserExists')
                ->willReturnMap(
                    [
                        [$request->emailAddress, null, 1],
                        [null, $request->userName, 1]
                    ]
                );

        $errors = $this->validator->ValidateCreateRequest($request);
        $this->assertTrue(count($errors) == 2);
    }

    public function testCreateValidatesAttributes()
    {
        $request = CreateUserRequest::Example();
        $result = new AttributeServiceValidationResult(false, ['error']);
        $this->attributeService->expects($this->once())
                ->method('Validate')
                ->with(
                    $this->equalTo(CustomAttributeCategory::USER),
                    $this->equalTo([new AttributeValue($request->customAttributes[0]->attributeId, $request->customAttributes[0]->attributeValue)])
                )
                ->willReturn($result);

        $errors = $this->validator->ValidateCreateRequest($request);
        $this->assertTrue(count($errors) == 1);
    }

    public function testCreateChecksAttributesOfTheRequestedGroups(): void
    {
        $repository = new FakeAttributeRepository();
        $repository->_CustomAttributes = [CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 1,
            label: 'Colour',
            type: AttributeType::Select,
            category: AttributeCategory::User,
            options: ['a', 'b'],
            scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [9])]),
        ))];
        $service = new AttributeService(attributeRepository: $repository, groupRepository: new FakeGroupViewRepository());
        $validator = new UserRequestValidator(attributeService: $service, userRepository: $this->userRepository);
        $request = CreateUserRequest::Example();
        $request->groups = [9];
        $request->customAttributes = [new AttributeValueRequest(attributeId: 1, attributeValue: 'c')];

        $this->assertSame([Resources::GetInstance()->GetString(key: 'CustomAttributeInvalid', args: 'Colour')], $validator->ValidateCreateRequest(createRequest: $request));
    }

    public function testUpdateChecksAttributesOfTheRequestedGroups(): void
    {
        // user 7 is in no group; the request puts them into group 9
        $repository = new FakeAttributeRepository();
        $repository->_CustomAttributes = [CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 1,
            label: 'Colour',
            type: AttributeType::Select,
            category: AttributeCategory::User,
            options: ['a', 'b'],
            scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [9])]),
        ))];
        $service = new AttributeService(attributeRepository: $repository, userRepository: new FakeUserRepository());
        $validator = new UserRequestValidator(attributeService: $service, userRepository: $this->userRepository);
        $request = UpdateUserRequest::Example();
        $request->groups = [9];
        $request->customAttributes = [new AttributeValueRequest(attributeId: 1, attributeValue: 'c')];

        $this->assertSame([Resources::GetInstance()->GetString(key: 'CustomAttributeInvalid', args: 'Colour')], $validator->ValidateUpdateRequest(userId: 7, updateRequest: $request));
    }

    public function testWhenUpdateRequestIsJunk()
    {
        $errors = $this->validator->ValidateUpdateRequest(1, null);
        $this->assertEquals(1, count($errors));
    }

    public function testUpdateRequiredFields()
    {
        $this->expectsAttributeValidator();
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
        $this->expectsAttributeValidator();
        $request = UpdateUserRequest::Example();
        $request->emailAddress = 'aaaaaa.com';
        $errors = $this->validator->ValidateUpdateRequest(1, $request);
        $this->assertTrue(count($errors) == 1);
    }

    public function testUpdateValidatesExistingEmail()
    {
        $this->expectsAttributeValidator();
        $request = UpdateUserRequest::Example();

        $this->userRepository->expects($this->exactly(2))
                ->method('UserExists')
                ->willReturnMap(
                    [
                        [$request->emailAddress, null, 2],
                        [null, $request->userName, 1]
                    ]
                );

        $errors = $this->validator->ValidateUpdateRequest(1, $request);
        $this->assertTrue(count($errors) == 1);
    }

    public function testUpdateValidatesExistingUsername()
    {
        $this->expectsAttributeValidator();
        $request = UpdateUserRequest::Example();

        $this->userRepository->expects($this->exactly(2))
                ->method('UserExists')
                ->willReturnMap(
                    [
                        [$request->emailAddress, null, 1],
                        [null, $request->userName, 2]
                    ]
                );

        $errors = $this->validator->ValidateUpdateRequest(1, $request);
        $this->assertTrue(count($errors) == 1);
    }

    public function testUpdateValidatesAttributes()
    {
        $request = UpdateUserRequest::Example();
        $result = new AttributeServiceValidationResult(false, ['error']);
        $this->attributeService->expects($this->once())
                ->method('Validate')
                ->with(
                    $this->equalTo(CustomAttributeCategory::USER),
                    $this->equalTo([new AttributeValue($request->customAttributes[0]->attributeId, $request->customAttributes[0]->attributeValue)])
                )
                ->willReturn($result);

        $errors = $this->validator->ValidateUpdateRequest(1, $request);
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

    private function expectsAttributeValidator()
    {
        $this->attributeService->expects($this->any())
                ->method('Validate')
                ->with($this->anything(), $this->anything())
                ->willReturn(new AttributeServiceValidationResult(isValid: true, errors: []));
    }

}
