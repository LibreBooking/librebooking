<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/User/ManageUsersService.php');

use LibreBooking\Domain\Attribute\SubmittedAttributeValues;
use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeValues;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;

class ManageUsersServiceTest extends TestBase
{
    /**
     * @var ManageUsersService
     */
    private $service;

    private IRegistration&\PHPUnit\Framework\MockObject\MockObject $registration;

    /**
     * @var FakeUserRepository
     */
    private $userRepo;

    private IGroupRepository&\PHPUnit\Framework\MockObject\MockObject $groupRepo;

    private IUserViewRepository&\PHPUnit\Framework\MockObject\MockObject $userViewRepo;

    /**
     * @var FakePasswordEncryption
     */
    private $passwordEncryption;

    private FakeAttributeService $attributeService;

    public function setUp(): void
    {
        parent::setup();

        $this->registration = $this->createMock('IRegistration');
        $this->userRepo = new FakeUserRepository();
        $this->groupRepo = $this->createMock('IGroupRepository');
        $this->userViewRepo = $this->createMock('IUserRepository');
        $this->passwordEncryption = new FakePasswordEncryption();
        $attributeService = new FakeAttributeService();
        $attributeService->_ByCategory[AttributeCategory::User->value] = [FakeAttributeService::UserAttribute(id: 1)];
        $this->attributeService = $attributeService;

        $this->service = new ManageUsersService(
            registration: $this->registration,
            userRepository: $this->userRepo,
            groupRepository: $this->groupRepo,
            userViewRepository: $this->userViewRepo,
            passwordEncryption: $this->passwordEncryption,
            attributeService: $attributeService,
        );
    }

    public function testAddingAUserRegistersItInTheGivenGroups(): void
    {
        $this->fakeUser->IsAdmin = true;
        $groups = null;
        $this->registration->expects($this->once())->method('Register')->willReturnCallback(
            static function (mixed ...$arguments) use (&$groups): FakeUser {
                $groups = $arguments[10]; // Register's $groups
                return new FakeUser(5);
            }
        );

        $this->service->AddUser('un', 'user@example.com', 'f', 'l', 'pw', 'UTC', 'en_us', 1, [], SubmittedAttributeValues::fromArray(values: [1 => 'value']), [4, 2, 4]);

        $this->assertSame([4, 2], UserGroup::Ids(groups: $groups));
    }

    public function testAddsUser()
    {
        $this->fakeUser->IsAdmin = true;

        $fname = 'f';
        $lname = 'l';
        $username = 'un';
        $email = 'e@mail.com';
        $timezone = 'America/Chicago';
        $lang = 'foo';
        $password = 'pw';

        $attributeId = 1;
        $attributeValue = 'value';
        $phone = 'phone';
        $position = 'position';
        $org = 'organization';
        $homePageId = 1;

        $userId = 99889;
        $user = new FakeUser($userId);

        $extraAttributes = [UserAttribute::Phone => $phone, UserAttribute::Organization => $org, UserAttribute::Position => $position];
        $customAttributes = SubmittedAttributeValues::fromArray(values: [$attributeId => $attributeValue]);
        $this->registration->expects($this->once())
                           ->method('Register')
                           ->with(
                               $this->equalTo($username),
                               $this->equalTo($email),
                               $this->equalTo($fname),
                               $this->equalTo($lname),
                               $this->equalTo($password),
                               $this->equalTo($timezone),
                               $this->equalTo($lang),
                               $this->equalTo($homePageId),
                               $this->equalTo($extraAttributes),
                               $this->equalTo($customAttributes),
                               $this->isNull(),
                               $this->isFalse(),
                               $this->equalTo(AccessContext::admin())
                           )
                           ->willReturn($user);

        $actualUser = $this->service->AddUser(
            $username,
            $email,
            $fname,
            $lname,
            $password,
            $timezone,
            $lang,
            $homePageId,
            $extraAttributes,
            $customAttributes
        );

        $this->assertEquals($userId, $actualUser->Id());
    }

    public function testUpdatesAttribute()
    {
        $this->fakeUser->IsAdmin = true;

        $attributeId = 1;
        $attributeValue = 'value';
        $userId = 111;
        $attribute = [$attributeId => $attributeValue];

        $user = new FakeUser($userId);

        $this->userRepo->_User = $user;
        $this->service->ChangeAttribute($userId, $attribute);

        $this->assertTrue($user->AttributeValuesChanged());
        $this->assertEquals($attributeValue, $user->GetAttributeValue($attributeId));
        $this->assertSame($user, $this->userRepo->_UpdatedUser);
    }

    public function testUpdatesAttributes()
    {
        $this->fakeUser->IsAdmin = true;

        $attributeId = 1;
        $attributeValue = 'value';
        $userId = 111;
        $attribute = [$attributeId => $attributeValue];

        $user = new FakeUser($userId);

        $this->userRepo->_User = $user;
        $this->service->ChangeAttributes($userId, $attribute);

        $this->assertTrue($user->AttributeValuesChanged());
        $this->assertEquals($attributeValue, $user->GetAttributeValue($attributeId));
        $this->assertEquals($user, $this->userRepo->_UpdatedUser);
    }

    public function testDeleteDelegatesToRepositoryAndSendsEmails()
    {
        $this->fakeConfig->SetKey(ConfigKeys::REGISTRATION_NOTIFY_ADMIN, 'true');
        $this->fakeUser->IsAdmin = true;

        $userId = 809;
        $user = new FakeUser($userId);

        $appAdmins = [new UserDto(1, 'f, l', null, 'en_us')];
        $groupAdmins = [new UserDto(2, 'f, l', null, 'en_gb')];

        $this->userRepo->_User = $user;

        $this->userViewRepo->expects($this->once())
                           ->method('GetApplicationAdmins')
                           ->willReturn($appAdmins);

        $this->userViewRepo->expects($this->once())
                           ->method('GetGroupAdmins')
                           ->with($this->equalTo($userId))
                           ->willReturn($groupAdmins);

        $this->service->DeleteUser($userId);

        $this->assertEquals(2, count($this->fakeEmailService->_Messages));
        $this->assertEquals($userId, $this->userRepo->_DeletedUserId);
    }

    public function testDeleteIsDeniedWhenNotApplicationAdmin()
    {
        $this->fakeConfig->SetKey(ConfigKeys::REGISTRATION_NOTIFY_ADMIN, 'true');
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;

        $userId = 809;

        $this->service->DeleteUser($userId);

        $this->assertNull($this->userRepo->_DeletedUserId);
        $this->assertEquals(0, count($this->fakeEmailService->_Messages));
    }

    /**
     * The edit dialog shows what the viewer may see for the user (see
     * ManageUsersPresenter::ShowUpdate); the save keeps what it hid.
     */
    public function testAnUpdateKeepsTheValuesTheViewerMayNotEditForTheUser(): void
    {
        $this->fakeUser->IsAdmin = true;
        $this->fakeUser->AllowAdminPrivileges = false;
        $this->attributeService->_ByCategory[AttributeCategory::User->value] = [
            CustomAttribute::FromDefinition(definition: new AttributeDefinition(
                id: 2,
                label: 'admin only',
                type: AttributeType::SingleLineText,
                category: AttributeCategory::User,
                access: new AttributeAccess(viewLevel: AttributeAccessLevel::Admin, editLevel: AttributeAccessLevel::Admin),
            )),
        ];
        $user = new FakeUser(5);
        $user->ChangeAttributeValues(values: AttributeValues::fromArray(values: [2 => 'secret']));
        $this->userRepo->_User = $user;

        $this->service->UpdateUser(userId: 5, username: 'un', email: 'user@example.com', firstName: 'f', lastName: 'l', timezone: 'UTC', extraAttributes: [], customAttributes: SubmittedAttributeValues::none());
        $this->assertSame('secret', $user->GetAttributeValue(2), 'a complete update');

        $this->service->ChangeAttribute(5, [2 => 'changed']);
        $this->assertSame('secret', $user->GetAttributeValue(2), 'an inline change');
    }

    public function testAnUpdateAppliesTheValuesToTheGroupsTheUserIsSavedWith(): void
    {
        $this->fakeUser->IsAdmin = true;
        $this->attributeService->_ByCategory[AttributeCategory::User->value] = [
            CustomAttribute::FromDefinition(definition: new AttributeDefinition(
                id: 2,
                label: 'members of 9',
                type: AttributeType::SingleLineText,
                category: AttributeCategory::User,
                scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [9])]),
            )),
        ];
        $user = new FakeUser(5);
        $this->userRepo->_User = $user;

        $this->service->UpdateUser(userId: 5, username: 'un', email: 'user@example.com', firstName: 'f', lastName: 'l', timezone: 'UTC', extraAttributes: [], customAttributes: SubmittedAttributeValues::fromArray(values: [2 => 'v']), groupIds: [9]);

        $this->assertSame('v', $user->GetAttributeValue(2));
    }

    public function testUpdatesUser()
    {
        $this->fakeUser->IsAdmin = true;

        $user = new User();
        $userId = 1029380;
        $fname = 'f';
        $lname = 'l';
        $username = 'un';
        $email = 'e@mail.com';
        $timezone = 'America/Chicago';
        $phone = '123-123-1234';
        $organization = 'ou';
        $position = 'position';

        $extraAttributes = [
            UserAttribute::Organization => $organization,
            UserAttribute::Phone => $phone,
            UserAttribute::Position => $position];

        $customAttributes = SubmittedAttributeValues::fromArray(values: [1 => 'value']);

        $this->userRepo->_User = $user;

        $updatedUser = $this->service->UpdateUser($userId, $username, $email, $fname, $lname, $timezone, $extraAttributes, $customAttributes);

        $this->assertEquals($user, $updatedUser);
        $this->assertEquals($fname, $user->FirstName());
        $this->assertEquals($lname, $user->LastName());
        $this->assertEquals($timezone, $user->Timezone());

        $this->assertEquals($username, $user->Username());
        $this->assertEquals($email, $user->EmailAddress());
        $this->assertEquals($phone, $user->GetAttribute(UserAttribute::Phone));
        $this->assertEquals($organization, $user->GetAttribute(UserAttribute::Organization));
        $this->assertEquals($position, $user->GetAttribute(UserAttribute::Position));
        $this->assertEquals('value', $user->GetAttributeValue(1));
        $this->assertEquals($user, $this->userRepo->_UpdatedUser);
    }

    public function testChangeAttributeIsDeniedWhenNotApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;

        $user = new FakeUser(111);
        $this->userRepo->_User = $user;

        $this->service->ChangeAttribute(111, [1 => 'value']);

        $this->assertNull($this->userRepo->_UpdatedUser);
    }

    public function testChangeAttributesIsDeniedWhenNotApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;

        $user = new FakeUser(111);
        $this->userRepo->_User = $user;

        $this->service->ChangeAttributes(111, [1 => 'value']);

        $this->assertNull($this->userRepo->_UpdatedUser);
    }

    public function testAddUserIsDeniedWhenNotApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;

        $this->registration->expects($this->never())
                           ->method('Register');

        $actualUser = $this->service->AddUser('un', 'e@mail.com', 'f', 'l', 'pw', 'America/Chicago', 'en_us', 1, [], SubmittedAttributeValues::none());

        $this->assertNull($actualUser);
    }

    public function testChangeGroupsIgnoresNullUser()
    {
        $this->groupRepo->expects($this->never())
                        ->method('LoadById');

        $this->service->ChangeGroups(null, [1, 2]);
    }

    public function testUpdateUserIsDeniedWhenNotApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;

        $user = new User();
        $user->ChangeEmailAddress('original@email.com');

        $this->userRepo->_User = $user;

        $updatedUser = $this->service->UpdateUser(1029380, 'un', 'attacker@email.com', 'f', 'l', 'America/Chicago', [], SubmittedAttributeValues::none());

        $this->assertNull($updatedUser);
        $this->assertNull($this->userRepo->_UpdatedUser);
        $this->assertEquals('original@email.com', $user->EmailAddress());
    }

    public function testAddsAndRemovesUserFromGroups()
    {
        $userId = 23;
        $user = new FakeUser($userId);
        $user->WithGroups([new UserGroup(1, '1'), new UserGroup(4, '4')]);
        $groupids = [1, 2, 3];

        $group1 = new FakeGroup(1);
        $group1->WithUser($userId);
        $group2 = new FakeGroup(2);
        $group3 = new FakeGroup(3);
        $group4 = new FakeGroup(4);
        $group4->WithUser($userId);

        $this->groupRepo->expects($this->exactly(3))
                        ->method('LoadById')
                        ->willReturnMap([
                            [2, $group2],
                            [3, $group3],
                            [4, $group4]
                        ]);

        $this->service->ChangeGroups($user, $groupids);

        $this->assertTrue(in_array($userId, $group2->AddedUsers()));
        $this->assertTrue(in_array($userId, $group3->AddedUsers()));
        $this->assertTrue(in_array($userId, $group4->RemovedUsers()));
    }

    public function testEncryptsAndSavesPassword()
    {
        $this->fakeUser->IsAdmin = true;

        $userId = 1;
        $password = 'password';
        $user = new FakeUser($userId);

        $this->userRepo->_User = $user;

        $this->service->UpdatePassword($userId, $password);

        $this->assertEquals($this->passwordEncryption->_Encrypted, $user->_Password);
        $this->assertEquals($this->passwordEncryption->_Salt, $user->_Salt);
        $this->assertEquals($user, $this->userRepo->_UpdatedUser);
    }

    public function testUpdatePasswordIsDeniedWhenNotApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;

        $userId = 1;
        $user = new FakeUser($userId);

        $this->userRepo->_User = $user;

        $this->service->UpdatePassword($userId, 'password');

        $this->assertNull($this->userRepo->_UpdatedUser);
    }
}
