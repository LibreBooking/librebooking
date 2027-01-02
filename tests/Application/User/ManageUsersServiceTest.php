<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/User/ManageUsersService.php');

class ManageUsersServiceTest extends TestBase
{
    /**
     * @var ManageUsersService
     */
    private $service;

    private IRegistration&\PHPUnit\Framework\MockObject\Stub $registration;

    /**
     * @var FakeUserRepository
     */
    private $userRepo;

    private IGroupRepository&\PHPUnit\Framework\MockObject\Stub $groupRepo;

    private IUserViewRepository&\PHPUnit\Framework\MockObject\Stub $userViewRepo;

    /**
     * @var FakePasswordEncryption
     */
    private $passwordEncryption;

    public function setUp(): void
    {
        parent::setup();

        $this->registration = $this->createStub('IRegistration');
        $this->userRepo = new FakeUserRepository();
        $this->groupRepo = $this->createStub('IGroupRepository');
        $this->userViewRepo = $this->createStub('IUserRepository');
        $this->passwordEncryption = new FakePasswordEncryption();

        $this->service = $this->createService();
    }

    private function createService(
        ?IRegistration $registration = null,
        ?IGroupRepository $groupRepo = null,
        ?IUserViewRepository $userViewRepo = null
    ): ManageUsersService {
        return new ManageUsersService(
            registration: $registration ?? $this->registration,
            userRepository: $this->userRepo,
            groupRepository: $groupRepo ?? $this->groupRepo,
            userViewRepository: $userViewRepo ?? $this->userViewRepo,
            passwordEncryption: $this->passwordEncryption
        );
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
        $customAttributes = [new AttributeValue($attributeId, $attributeValue)];
        $registration = $this->createMock('IRegistration');
        $registration->expects($this->once())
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
                               $this->equalTo($customAttributes)
                           )
                           ->willReturn($user);
        $service = $this->createService(registration: $registration);

        $actualUser = $service->AddUser(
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
        $attribute = new AttributeValue($attributeId, $attributeValue);

        $user = new FakeUser($userId);

        $this->userRepo->_User = $user;
        $this->service->ChangeAttribute($userId, $attribute);

        $this->assertCount(1, $user->GetAddedAttributes());
        $this->assertEquals($attributeValue, $user->GetAttributeValue($attributeId));
        $this->assertSame($user, $this->userRepo->_UpdatedUser);
    }

    public function testUpdatesAttributes()
    {
        $this->fakeUser->IsAdmin = true;

        $attributeId = 1;
        $attributeValue = 'value';
        $userId = 111;
        $attribute = [new AttributeValue($attributeId, $attributeValue)];

        $user = new FakeUser($userId);

        $this->userRepo->_User = $user;
        $this->service->ChangeAttributes($userId, $attribute);

        $this->assertEquals(1, count($user->GetAddedAttributes()));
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

        $userViewRepo = $this->createMock('IUserRepository');
        $userViewRepo->expects($this->once())
                           ->method('GetApplicationAdmins')
                           ->willReturn($appAdmins);

        $userViewRepo->expects($this->once())
                           ->method('GetGroupAdmins')
                           ->with($this->equalTo($userId))
                           ->willReturn($groupAdmins);
        $service = $this->createService(userViewRepo: $userViewRepo);

        $service->DeleteUser($userId);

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

        $customAttributes = [new AttributeValue(1, 'value')];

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

        $this->service->ChangeAttribute(111, new AttributeValue(1, 'value'));

        $this->assertNull($this->userRepo->_UpdatedUser);
    }

    public function testChangeAttributesIsDeniedWhenNotApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;

        $user = new FakeUser(111);
        $this->userRepo->_User = $user;

        $this->service->ChangeAttributes(111, [new AttributeValue(1, 'value')]);

        $this->assertNull($this->userRepo->_UpdatedUser);
    }

    public function testAddUserIsDeniedWhenNotApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;

        $registration = $this->createMock('IRegistration');
        $registration->expects($this->never())
                           ->method('Register');
        $service = $this->createService(registration: $registration);

        $actualUser = $service->AddUser('un', 'e@mail.com', 'f', 'l', 'pw', 'America/Chicago', 'en_us', 1, [], []);

        $this->assertNull($actualUser);
    }

    public function testChangeGroupsIgnoresNullUser()
    {
        $groupRepo = $this->createMock('IGroupRepository');
        $groupRepo->expects($this->never())
                        ->method('LoadById');
        $service = $this->createService(groupRepo: $groupRepo);

        $service->ChangeGroups(null, [1, 2]);
    }

    public function testUpdateUserIsDeniedWhenNotApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;

        $user = new User();
        $user->ChangeEmailAddress('original@email.com');

        $this->userRepo->_User = $user;

        $updatedUser = $this->service->UpdateUser(1029380, 'un', 'attacker@email.com', 'f', 'l', 'America/Chicago', [], []);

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

        $groupRepo = $this->createMock('IGroupRepository');
        $groupRepo->expects($this->exactly(3))
                        ->method('LoadById')
                        ->willReturnMap([
                            [2, $group2],
                            [3, $group3],
                            [4, $group4]
                        ]);
        $service = $this->createService(groupRepo: $groupRepo);

        $service->ChangeGroups($user, $groupids);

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
