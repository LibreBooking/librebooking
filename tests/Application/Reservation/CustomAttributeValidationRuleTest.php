<?php

declare(strict_types=1);

use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use LibreBooking\Domain\Attribute\AttributeValue;
use LibreBooking\Domain\Attribute\AttributeValues;

require_once(ROOT_DIR . 'Domain/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/Validation/namespace.php');

use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeCategory;

class CustomAttributeValidationRuleTest extends TestBase
{
    private const LABEL = 'Cost centre';

    /**
     * @var IAttributeRepository|PHPUnit\Framework\MockObject\MockObject
     */
    private $attributeRepository;

    /**
     * @var IUserRepository|PHPUnit\Framework\MockObject\MockObject
     */
    private $userRepository;

    /**
     * @var CustomAttributeValidationRule
     */
    private $rule;

    /**
     * @var TestReservationSeries
     */
    private $reservation;

    /**
     * @var FakeUser
     */
    private $user;

    /**
     * @var FakeUser
     */
    private $bookedBy;

    /**
     * @var User the booker the repository returns
     */
    private $booker;

    private FakeAuthorizationService $authorization;

    public function setUp(): void
    {
        parent::setup();

        $this->attributeRepository = $this->createMock('IAttributeRepository');
        $this->userRepository = $this->createMock('IUserRepository');
        $this->userRepository->method('LoadGroups')->willReturn([]);

        $this->reservation = new TestReservationSeries();
        $this->user = new FakeUser(1);
        $this->bookedBy = new FakeUser(2);
        $this->booker = $this->bookedBy;
        $this->reservation->WithOwnerId($this->user->Id());
        $this->reservation->WithBookedBy(new FakeUserSession(false, 'America/New_York', $this->bookedBy->Id()));

        $this->bookedBy->_IsResourceAdmin = false;
        $this->bookedBy->_SetIsAdminForUser(false);

        // the booker is read when the rule runs, so a test may replace it
        $this->userRepository->method('LoadById')
                             ->willReturnCallback(fn ($userId) => $userId === $this->user->Id() ? $this->user : $this->booker);
        // the booker may book for the owner, as the earlier rules make sure
        $this->authorization = new FakeAuthorizationService();
        $this->authorization->_CanReserveFor = true;
        $this->fakePluginManager->authorizationPlugin = $this->authorization;

        $this->rule = new CustomAttributeValidationRule(attributeService: new AttributeService($this->attributeRepository), userRepository: $this->userRepository);
    }

    public function teardown(): void
    {
        parent::teardown();
    }

    public function testARequiredAttributeWithoutValueIsAnError(): void
    {
        $this->givenAttributes($this->requiredAttribute());

        $result = $this->rule->Validate($this->reservation, null);

        $this->assertFalse($result->IsValid());
        $this->assertSame(
            Resources::GetInstance()->GetString('CustomAttributeErrors') . "\n" . Resources::GetInstance()->GetString(key: 'CustomAttributeRequired', args: self::LABEL),
            $result->ErrorMessage()
        );
    }

    public function testAValidValuePasses(): void
    {
        $this->givenAttributes($this->requiredAttribute());
        $this->reservation->WithAttributeValue(new AttributeValue(attributeId: 1, value: 'cc-1'));

        $result = $this->rule->Validate($this->reservation, null);

        $this->assertTrue($result->IsValid());
        $this->assertEmpty($result->ErrorMessage());
    }

    public function testAnOptionalSelectValueMustBeAnOption(): void
    {
        $colour = new CustomAttribute(id: 1, label: 'Colour', type: AttributeType::Select->value, category: AttributeCategory::Reservation->value, regex: null, required: false, possibleValues: 'red,blue', sortOrder: 0);
        $this->givenAttributes($colour);
        $this->reservation->WithAttributeValue(new AttributeValue(attributeId: 1, value: 'green'));

        $result = $this->rule->Validate($this->reservation, null);

        $this->assertFalse($result->IsValid());
        $this->assertStringContainsString(Resources::GetInstance()->GetString(key: 'CustomAttributeInvalid', args: 'Colour'), $result->ErrorMessage());
    }

    public function testAStoredValueThatIsNoLongerValidIsKept(): void
    {
        $colour = new CustomAttribute(id: 1, label: 'Colour', type: AttributeType::Select->value, category: AttributeCategory::Reservation->value, regex: null, required: true, possibleValues: 'red,blue', sortOrder: 0);
        $this->givenAttributes($colour);
        // stored before the option was removed; this save does not change it
        $this->reservation->WithAttributeValues(AttributeValues::fromList(values: [new AttributeValue(attributeId: 1, value: 'green')]));

        $result = $this->rule->Validate($this->reservation, null);

        $this->assertTrue($result->IsValid());
    }

    public function testAChangedValueIsChecked(): void
    {
        $colour = new CustomAttribute(id: 1, label: 'Colour', type: AttributeType::Select->value, category: AttributeCategory::Reservation->value, regex: null, required: false, possibleValues: 'red,blue', sortOrder: 0);
        $this->givenAttributes($colour);
        $this->reservation->WithAttributeValues(AttributeValues::fromList(values: [new AttributeValue(attributeId: 1, value: 'green')]));
        $this->reservation->WithAttributeValue(new AttributeValue(attributeId: 1, value: 'yellow'));

        $result = $this->rule->Validate($this->reservation, null);

        $this->assertFalse($result->IsValid());
    }

    /**
     * The scope of a required attribute, the booked resources (id => type id)
     * and whether the attribute is checked. The owner is user 1.
     *
     * @return array<string, array{ScopeDimension, list<int>, array<int, ?int>, bool}>
     */
    public static function scopes(): array
    {
        return [
            'another user' => [ScopeDimension::User, [123], [], false],
            'the owner' => [ScopeDimension::User, [1], [], true],
            'a resource not booked' => [ScopeDimension::Resource, [99], [1 => null], false],
            'one of the booked resources' => [ScopeDimension::Resource, [2], [1 => null, 2 => null], true],
            'a resource type not booked' => [ScopeDimension::ResourceType, [7], [1 => 3], false],
            'a booked resource type' => [ScopeDimension::ResourceType, [3], [1 => 3], true],
            'a resource without type does not hide the type of another' => [ScopeDimension::ResourceType, [3], [1 => null, 2 => 3], true],
        ];
    }

    /**
     * @param list<int> $entityIds
     * @param array<int, ?int> $resources
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('scopes')]
    public function testARequiredAttributeIsCheckedWhereItsScopeApplies(ScopeDimension $dimension, array $entityIds, array $resources, bool $checked): void
    {
        $attribute = $this->requiredAttribute();
        $attribute->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: $dimension, ids: $entityIds)]));
        $this->givenAttributes($attribute);
        foreach ($resources as $resourceId => $resourceTypeId) {
            $resource = new FakeBookableResource($resourceId);
            $resource->SetResourceTypeId($resourceTypeId);
            if ($resourceId === array_key_first($resources)) {
                $this->reservation->WithResource($resource);
            } else {
                $this->reservation->AddResource($resource);
            }
        }

        $result = $this->rule->Validate($this->reservation, null);

        $this->assertSame(!$checked, $result->IsValid());
        $this->assertSame($checked, str_contains(haystack: $result->ErrorMessage(), needle: self::LABEL));
    }

    public function testAnAdminMayLeaveARequiredValueEmpty(): void
    {
        $this->givenAttributes($this->requiredAttribute());
        $this->authorization->_IsAdminFor = true;

        $result = $this->rule->Validate($this->reservation, null);

        $this->assertTrue($result->IsValid());
    }

    public function testAResourceAdminIsAnAdmin(): void
    {
        $this->givenAttributes($this->requiredAttribute());
        $this->authorization->_CanEditForResource = true;
        $this->reservation->WithResource(new FakeBookableResource(1));

        $result = $this->rule->Validate($this->reservation, null);

        $this->assertTrue($result->IsValid());
    }

    public function testAScheduleAdminOfABookedResourceIsAnAdmin(): void
    {
        $this->givenAttributes($this->requiredAttribute());
        $resource = new FakeBookableResource(1);
        $resource->SetScheduleAdminGroupId(50);
        $this->reservation->WithResource($resource);
        // the built-in rules: the booker's schedule admin groups decide
        $this->fakePluginManager->authorizationPlugin = $this->BuiltInAuthorization();

        $otherGroupAdmin = new User();
        $otherGroupAdmin->WithGroups([new UserGroup(groupId: 51, groupName: 'other schedule', roleLevel: RoleLevel::SCHEDULE_ADMIN)]);
        $this->booker = $otherGroupAdmin;
        $this->assertFalse($this->rule->Validate($this->reservation, null)->IsValid(), 'a schedule admin of another schedule');

        $scheduleAdmin = new User();
        $scheduleAdmin->WithGroups([new UserGroup(groupId: 50, groupName: 'schedule admins', roleLevel: RoleLevel::SCHEDULE_ADMIN)]);
        $this->booker = $scheduleAdmin;

        $this->userRepository = $this->createMock('IUserRepository');
        $this->userRepository->method('LoadById')->willReturnCallback(fn ($userId) => $userId === $this->user->Id() ? $this->user : $this->booker);
        $this->userRepository->method('LoadGroups')->willReturn([]);
        $this->fakePluginManager->authorizationPlugin = $this->BuiltInAuthorization();
        $rule = new CustomAttributeValidationRule(attributeService: new AttributeService($this->attributeRepository), userRepository: $this->userRepository);

        $this->assertTrue($rule->Validate($this->reservation, null)->IsValid());
    }

    public function testABookerWithStrippedAdminRightsMustFillARequiredValue(): void
    {
        $this->givenAttributes($this->requiredAttribute());
        $this->authorization->_IsAdminFor = true;
        $this->authorization->_CanEditForResource = true;
        $session = new FakeUserSession(isAdmin: true, timezone: 'America/New_York', userId: $this->bookedBy->Id());
        $this->reservation->WithBookedBy($session->WithoutAdminPrivileges());

        $this->assertFalse($this->rule->Validate($this->reservation, null)->IsValid());
    }

    public function testADisplayBookingActsAsOwnerWithoutAdminRights(): void
    {
        // the resource display books for the person booking, with their
        // admin rights stripped; nobody else may book for them
        $this->givenAttributes($this->requiredAttribute());
        $this->authorization->_CanReserveFor = false;
        $this->authorization->_IsAdminFor = true;
        $this->authorization->_CanEditForResource = true;
        $this->reservation->WithOwnerId($this->bookedBy->Id());
        $session = new FakeUserSession(isAdmin: true, timezone: 'America/New_York', userId: $this->bookedBy->Id());
        $this->reservation->WithBookedBy($session->WithoutAdminPrivileges());

        $this->assertFalse($this->rule->Validate($this->reservation, null)->IsValid(), 'a required value must be given');

        $this->reservation->WithAttributeValue(new AttributeValue(attributeId: 1, value: 'cc-1'));
        $this->assertTrue($this->rule->Validate($this->reservation, null)->IsValid(), 'the owner may give it');
    }

    public function testAnAdminOnlyAttributeIsNotCheckedForOthers(): void
    {
        $attribute = new CustomAttribute(id: 1, label: self::LABEL, type: AttributeType::SingleLineText->value, category: AttributeCategory::Reservation->value, regex: '/^\d+$/', required: false, possibleValues: null, sortOrder: 0, entityIds: [], adminOnly: true);
        $this->givenAttributes($attribute);
        $this->reservation->WithAttributeValue(new AttributeValue(attributeId: 1, value: 'x'));

        $result = $this->rule->Validate($this->reservation, null);

        $this->assertTrue($result->IsValid());
    }

    /**
     * The built-in rules over the user repository, where the booker may book for the owner.
     */
    private function BuiltInAuthorization(): IAuthorizationService
    {
        return new class (userRepository: $this->userRepository) extends AuthorizationService {
            public function CanReserveFor(UserSession $reserver, $reserveForId)
            {
                return true;
            }
        };
    }

    private function requiredAttribute(): CustomAttribute
    {
        return new CustomAttribute(id: 1, label: self::LABEL, type: AttributeType::SingleLineText->value, category: AttributeCategory::Reservation->value, regex: null, required: true, possibleValues: null, sortOrder: 0);
    }

    private function givenAttributes(CustomAttribute ...$attributes): void
    {
        $this->attributeRepository->method('GetByCategory')->with(AttributeCategory::Reservation->value)->willReturn($attributes);
    }
}
