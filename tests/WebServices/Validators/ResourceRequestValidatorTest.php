<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'WebServices/Validators/ResourceRequestValidator.php');
require_once(ROOT_DIR . 'tests/WebServices/Validators/RequiredColorFixture.php');

class ResourceRequestValidatorTest extends TestBase
{
    private const int RESOURCE_ID = 7;
    private const int OTHER_RESOURCE_ID = 8;

    /**
     * @var ResourceRequestValidator
     */
    private $validator;

    private IAttributeService&\PHPUnit\Framework\MockObject\Stub $attributeService;
    private IGroupRepository&\PHPUnit\Framework\MockObject\Stub $groupRepository;

    public function setUp(): void
    {
        $this->attributeService = $this->createStub('IAttributeService');
        $this->groupRepository = $this->createStub(IGroupRepository::class);
        $this->validator = $this->createValidator();
        parent::setup();
    }

    private function createValidator(
        ?IAttributeService $attributeService = null,
        ?IGroupRepository $groupRepository = null
    ): ResourceRequestValidator {
        return new ResourceRequestValidator(
            attributeService: $attributeService ?? $this->attributeService,
            groupRepository: $groupRepository ?? $this->groupRepository
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidAdminGroupIds')]
    public function testRejectsInvalidAdminGroupIdTypes(mixed $adminGroupId): void
    {
        $request = ResourceRequest::Example();
        $request->customAttributes = [];
        $request->adminGroupId = $adminGroupId;
        $groupRepository = $this->createMock(IGroupRepository::class);
        $groupRepository->expects($this->never())->method('LoadById');
        $validator = $this->createValidator(groupRepository: $groupRepository);

        $expected = ['adminGroupId must be a positive integer or null'];
        $this->assertSame($expected, $validator->ValidateCreateRequest($request));
        $this->assertSame($expected, $validator->ValidateUpdateRequest(resourceId: 1, updateRequest: $request));
    }

    public static function invalidAdminGroupIds(): array
    {
        return [[0], [-1], ['3'], [3.0], [true], [false], [''], [[]], [new stdClass()]];
    }

    public function testRejectsMissingOrIneligibleAdminGroup(): void
    {
        $request = ResourceRequest::Example();
        $request->customAttributes = [];
        $request->adminGroupId = 42;
        $groupRepository = $this->createMock(IGroupRepository::class);
        $groupRepository->expects($this->exactly(3))
            ->method('LoadById')
            ->with($request->adminGroupId)
            ->willReturnOnConsecutiveCalls(null, Group::Null(), new Group(id: 42, name: 'Regular group'));
        $validator = $this->createValidator(groupRepository: $groupRepository);

        $this->assertSame(
            ['adminGroupId must identify an existing group'],
            $validator->ValidateCreateRequest($request)
        );
        $this->assertSame(
            ['adminGroupId must identify an existing group'],
            $validator->ValidateUpdateRequest(resourceId: 1, updateRequest: $request)
        );
        $this->assertSame(
            ['adminGroupId must identify a group with the Resource Administrator role'],
            $validator->ValidateCreateRequest($request)
        );
    }

    public function testAcceptsResourceAdministratorGroup(): void
    {
        $request = ResourceRequest::Example();
        $request->customAttributes = [];
        $request->adminGroupId = 42;
        $group = new Group(id: 42, name: 'Resource administrators');
        $group->WithRole(RoleLevel::RESOURCE_ADMIN);
        $groupRepository = $this->createMock(IGroupRepository::class);
        $groupRepository->expects($this->exactly(2))
            ->method('LoadById')->with($request->adminGroupId)->willReturn($group);
        $validator = $this->createValidator(groupRepository: $groupRepository);

        $this->assertSame([], $validator->ValidateCreateRequest($request));
        $this->assertSame([], $validator->ValidateUpdateRequest(resourceId: 1, updateRequest: $request));
    }

    public function testAcceptsNullOrOmittedAdminGroupWithoutLookup(): void
    {
        $request = new ResourceRequest(jsonObject: ResourceRequest::Example());
        $request->adminGroupId = null;
        $request->customAttributes = [];
        $groupRepository = $this->createMock(IGroupRepository::class);
        $groupRepository->expects($this->never())->method('LoadById');
        $validator = $this->createValidator(groupRepository: $groupRepository);

        $this->assertSame([], $validator->ValidateCreateRequest($request));
        $this->assertSame([], $validator->ValidateUpdateRequest(resourceId: 1, updateRequest: $request));
        unset($request->adminGroupId);
        $this->assertSame([], $validator->ValidateCreateRequest($request));
        $this->assertSame([], $validator->ValidateUpdateRequest(resourceId: 1, updateRequest: $request));
    }

    public function testBasicRequiredFields()
    {
        $request = ResourceRequest::Example();
        $request->adminGroupId = null;
        $request->customAttributes = [];
        /** @var mixed $missingName */
        $missingName = null;
        /** @var mixed $missingScheduleId */
        $missingScheduleId = '   ';
        $request->name = $missingName;
        $request->scheduleId = $missingScheduleId;

        $createErrors = $this->validator->ValidateCreateRequest($request);
        $updateErrors = $this->validator->ValidateUpdateRequest(1, $request);

        $this->assertEquals(2, count($createErrors));
        $this->assertEquals(2, count($updateErrors));
    }

    public function testTimesAreCheckedWhenProvided()
    {
        $request = ResourceRequest::Example();
        $request->adminGroupId = null;
        $request->customAttributes = [];
        $request->maxNotice = 'xyz';

        $createErrors = $this->validator->ValidateCreateRequest($request);
        $updateErrors = $this->validator->ValidateUpdateRequest(1, $request);

        $this->assertEquals(1, count($createErrors));
        $this->assertEquals(1, count($updateErrors));
    }

    public function testCustomAttributesAreValidated()
    {
        $request = ResourceRequest::Example();
        $request->adminGroupId = null;

        $result = new AttributeServiceValidationResult(false, ['error']);
        $attributeService = $this->createMock(IAttributeService::class);
        $attributeService->expects($this->atLeastOnce())
                ->method('Validate')
                ->with(
                    $this->equalTo(CustomAttributeCategory::RESOURCE),
                    $this->equalTo([new AttributeValue($request->customAttributes[0]->attributeId, $request->customAttributes[0]->attributeValue)])
                )
                ->willReturn($result);
        $validator = $this->createValidator(attributeService: $attributeService);

        $createErrors = $validator->ValidateCreateRequest($request);
        $updateErrors = $validator->ValidateUpdateRequest(resourceId: 1, updateRequest: $request);

        $this->assertEquals(1, count($createErrors));
        $this->assertEquals(1, count($updateErrors));
    }

    /**
     * @return array<string, array{int|null}>
     */
    public static function saveOperations(): array
    {
        return [
            'create' => [null],
            'update' => [self::RESOURCE_ID],
        ];
    }

    /**
     * @param int|null $resourceId ID of the resource being updated, or null for creation.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('saveOperations')]
    public function testChecksAttributesOnlyAdminsMayChange(?int $resourceId): void
    {
        $validator = new ResourceRequestValidator(
            attributeService: RequiredColorFixture::service(
                category: CustomAttributeCategory::RESOURCE,
                adminOnly: true
            ),
            groupRepository: $this->groupRepository
        );

        $errors = $this->validateSave(
            validator: $validator,
            attributes: [RequiredColorFixture::value('blue')],
            resourceId: $resourceId
        );

        $this->assertSame([RequiredColorFixture::invalidMessage()], $errors);
    }

    /**
     * @param int|null $resourceId ID of the resource being updated, or null for creation.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('saveOperations')]
    public function testAdminCanLeaveARegularRequiredAttributeEmpty(?int $resourceId): void
    {
        $validator = new ResourceRequestValidator(
            attributeService: RequiredColorFixture::service(
                category: CustomAttributeCategory::RESOURCE,
                adminOnly: false
            ),
            groupRepository: $this->groupRepository
        );

        $errors = $this->validateSave(
            validator: $validator,
            attributes: [RequiredColorFixture::value('')],
            resourceId: $resourceId
        );

        $this->assertSame([], $errors);
    }

    public function testUpdateChecksAnAttributeLimitedToTheResource(): void
    {
        $validator = new ResourceRequestValidator(
            attributeService: RequiredColorFixture::service(
                category: CustomAttributeCategory::RESOURCE,
                adminOnly: true,
                entityIds: [self::RESOURCE_ID]
            ),
            groupRepository: $this->groupRepository
        );

        $errors = $this->validateSave(
            validator: $validator,
            attributes: [RequiredColorFixture::value('blue')],
            resourceId: self::RESOURCE_ID
        );

        $this->assertSame([RequiredColorFixture::invalidMessage()], $errors);
    }

    public function testUpdateSkipsAnAttributeLimitedToAnotherResource(): void
    {
        $validator = new ResourceRequestValidator(
            attributeService: RequiredColorFixture::service(
                category: CustomAttributeCategory::RESOURCE,
                adminOnly: true,
                entityIds: [self::RESOURCE_ID]
            ),
            groupRepository: $this->groupRepository
        );

        $errors = $this->validateSave(
            validator: $validator,
            attributes: [RequiredColorFixture::value('blue')],
            resourceId: self::OTHER_RESOURCE_ID
        );

        $this->assertSame([], $errors);
    }

    /**
     * @param ResourceRequestValidator $validator The validator under test.
     * @param list<AttributeValueRequest> $attributes Custom attributes submitted with the request.
     * @param int|null $resourceId ID of the resource being updated, or null for creation.
     * @return string[] Validation errors, empty on success.
     */
    private function validateSave(
        ResourceRequestValidator $validator,
        array $attributes,
        ?int $resourceId
    ): array {
        $request = ResourceRequest::Example();
        $request->adminGroupId = null;
        $request->customAttributes = $attributes;

        if ($resourceId === null) {
            return $validator->ValidateCreateRequest(createRequest: $request);
        }

        return $validator->ValidateUpdateRequest(resourceId: $resourceId, updateRequest: $request);
    }

    public function testUpdateAndDeleteRequireResourceId()
    {
        $request = ResourceRequest::Example();
        $request->adminGroupId = null;

        // Route IDs are digits only, so 0 is the only ID that can be empty.
        $deleteErrors = $this->validator->ValidateDeleteRequest(resourceId: 0);
        $updateErrors = $this->validator->ValidateUpdateRequest(resourceId: 0, updateRequest: $request);

        $this->assertEquals(1, count($deleteErrors));
        $this->assertEquals(1, count($updateErrors));
    }
}
