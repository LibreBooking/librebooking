<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/Authentication/namespace.php');
require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'lib/Server/namespace.php');
require_once(ROOT_DIR . 'lib/Config/namespace.php');


class AuthenticationTest extends TestBase
{
    private $username;
    private $password;
    private $id;
    private $fname;
    private $lname;
    private $email;
    private $timezone;
    private $homepageId;
    private $languageCode;
    private $publicId;
    private $scheduleId;
    private $groups;

    /**
     * @var Authentication
     */
    private $auth;

    /**
     * @var FakePassword
     */
    private $fakePassword;

    /**
     * @var FakeMigration
     */
    private $fakeMigration;

    private IRoleService&\PHPUnit\Framework\MockObject\Stub $authorization;

    /**
     * @var FakeUser
     */
    private $user;

    private IUserRepository&\PHPUnit\Framework\MockObject\Stub $userRepository;
    private IGroupRepository&\PHPUnit\Framework\MockObject\Stub $groupRepository;

    /**
     * @var FakeFirstRegistrationStrategy
     */
    private $fakeFirstRegistration;

    public function setup(): void
    {
        parent::setup();

        $this->username = 'LoGInName';
        $this->password = 'password';
        $this->id = 191;
        $this->fname = 'Test';
        $this->lname = 'Name';
        $this->email = 'my@email.com';
        $this->timezone = 'America/Chicago';
        $this->homepageId = 2;
        $this->languageCode = 'en_us';
        $this->publicId = 'public_id';
        $this->scheduleId = 111;
        $this->groups = [new UserGroup(999, '1'), new UserGroup(888, '2')];

        $this->user = new FakeUser();
        $this->user->WithId($this->id);
        $this->user->ChangeName($this->fname, $this->lname);
        $this->user->ChangeEmailAddress($this->email);
        $this->user->ChangeTimezone($this->timezone);
        $this->user->ChangeDefaultHomePage($this->homepageId);
        $this->user->SetLanguage($this->languageCode);
        $this->user->WithPublicId($this->publicId);
        $this->user->Activate();
        $this->user->WithDefaultSchedule($this->scheduleId);
        $this->user->WithGroups($this->groups);

        $this->fakePassword = new FakePassword();
        $this->fakeMigration = new FakeMigration();
        $this->fakeMigration->_Password = $this->fakePassword;

        $this->authorization = $this->createStub('IRoleService');
        $this->userRepository = $this->createStub('IUserRepository');
        $this->groupRepository = $this->createStub('IGroupRepository');
        $this->fakeFirstRegistration = new FakeFirstRegistrationStrategy();

        $this->auth = $this->createAuthentication();
    }

    private function createAuthentication(
        ?IRoleService $authorization = null,
        ?IUserRepository $userRepository = null
    ): Authentication {
        $auth = new Authentication(
            roleService: $authorization ?? $this->authorization,
            userRepository: $userRepository ?? $this->userRepository,
            groupRepository: $this->groupRepository
        );
        $auth->SetMigration($this->fakeMigration);
        $auth->SetFirstRegistrationStrategy($this->fakeFirstRegistration);

        return $auth;
    }

    public function testValidateChecksAgainstDB()
    {
        $id = 10;
        $oldPassword = 'oldpassword';

        $rows = [[ColumnNames::USER_ID => $id, ColumnNames::PASSWORD => null, ColumnNames::SALT => null, ColumnNames::OLD_PASSWORD => $oldPassword]];
        $this->db->SetRows($rows);

        $this->auth->Validate($this->username, $this->password);

        $command = new AuthorizationCommand(strtolower($this->username));

        $this->assertEquals($command, $this->db->_LastCommand);
    }

    public function testLoginWithoutALanguageDoesNotSaveTheLoadedLanguage()
    {
        $userRepository = $this->createMock('IUserRepository');
        $userRepository->expects($this->once())
            ->method('LoadByUsername')
            ->with($this->equalTo($this->username))
            ->willReturn($this->user);

        $userRepository->expects($this->once())
            ->method('UpdateLoginData')
            ->with($this->equalTo($this->user), $this->isNull());

        $auth = $this->createAuthentication(userRepository: $userRepository);

        $actualSession = $auth->Login($this->username, new WebLoginContext(new LoginData()));

        $this->assertSame($this->user->Language(), $actualSession->LanguageCode);
    }

    public function testLoginGetsUserDataFromDatabase()
    {
        CSRFToken::$_Token = 'token';
        $language = 'en_gb';

        $userRepository = $this->createMock('IUserRepository');
        $userRepository->expects($this->once())
            ->method('LoadByUsername')
            ->with($this->equalTo($this->username))
            ->willReturn($this->user);

        LoginTime::$Now = time();

        $this->user->Login(LoginTime::Now(), $language);

        $userRepository->expects($this->once())
            ->method('UpdateLoginData')
            ->with($this->equalTo($this->user), $this->equalTo($language));

        $userRepository->expects($this->never())
            ->method('Update');

        $authorization = $this->createMock('IRoleService');
        $authorization->expects($this->once())
            ->method('IsApplicationAdministrator')
            ->with($this->equalTo($this->user))
            ->willReturn(true);

        $authorization->expects($this->once())
            ->method('IsGroupAdministrator')
            ->with($this->equalTo($this->user))
            ->willReturn(true);

        $authorization->expects($this->once())
            ->method('IsResourceAdministrator')
            ->with($this->equalTo($this->user))
            ->willReturn(true);

        $authorization->expects($this->once())
            ->method('IsScheduleAdministrator')
            ->with($this->equalTo($this->user))
            ->willReturn(true);

        $auth = $this->createAuthentication(authorization: $authorization, userRepository: $userRepository);

        $context = new WebLoginContext(new LoginData(false, $language));
        $actualSession = $auth->Login($this->username, $context);

        $user = new UserSession($this->id);
        $user->FirstName = $this->fname;
        $user->LastName = $this->lname;
        $user->Email = $this->email;
        $user->Timezone = $this->timezone;
        $user->HomepageId = $this->homepageId;
        $user->IsAdmin = true;
        $user->IsGroupAdmin = true;
        $user->IsResourceAdmin = true;
        $user->IsScheduleAdmin = true;
        $user->LanguageCode = $language;
        $user->LoginTime = LoginTime::Now();
        $user->PublicId = $this->publicId;
        $user->ScheduleId = $this->scheduleId;
        $user->CSRFToken = CSRFToken::$_Token;
        foreach ($this->groups as $group) {
            $user->Groups[] = $group->GroupId;
        }
        $this->assertEquals($user, $actualSession);

        $this->assertTrue($this->fakeFirstRegistration->_Handled);
    }

    public function testMigratesPasswordNewPasswordHasNotBeenSet()
    {
        $id = 1;
        $password = 'plaintext';
        $username = 'user';

        $oldPassword = md5($password);

        $rows = [[ColumnNames::USER_ID => $id, ColumnNames::PASSWORD => null, ColumnNames::SALT => null, ColumnNames::OLD_PASSWORD => $oldPassword]];
        $this->db->SetRows($rows);

        $this->fakePassword->_ValidateResult = true;

        $this->auth->Validate($username, $password);

        $this->assertTrue($this->fakeMigration->_CreateCalled);
        $this->assertEquals($password, $this->fakeMigration->_LastPlainText);
        $this->assertEquals($oldPassword, $this->fakeMigration->_LastOldPassword);
        $this->assertEquals(null, $this->fakeMigration->_LastNewPassword);

        $this->assertTrue($this->fakePassword->_ValidateCalled);
        $this->assertTrue($this->fakePassword->_MigrateCalled);
        $this->assertEquals(null, $this->fakePassword->_LastSalt);
        $this->assertEquals($id, $this->fakePassword->_LastUserId);
    }
}

class FakeMigration extends PasswordMigration
{
    public $_Password;
    public $_CreateCalled = false;
    public $_LastOldPassword;
    public $_LastNewPassword;
    public $_LastPlainText;

    public function Create($plaintext, $oldpassword, $newpassword)
    {
        $this->_CreateCalled = true;
        $this->_LastPlainText = $plaintext;
        $this->_LastOldPassword = $oldpassword;
        $this->_LastNewPassword = $newpassword;

        return $this->_Password;
    }
}

class FakePassword implements IPassword
{
    public $_ValidateCalled = false;
    public $_MigrateCalled = false;
    public $_LastSalt;
    public $_LastUserId;
    public $_ValidateResult = false;

    public function Validate($salt)
    {
        $this->_ValidateCalled = true;
        $this->_LastSalt = $salt;

        return $this->_ValidateResult;
    }

    public function Migrate($userid)
    {
        $this->_MigrateCalled = true;
        $this->_LastUserId = $userid;
    }
}

class FakeFirstRegistrationStrategy implements IFirstRegistrationStrategy
{
    public $_Handled;

    public function HandleLogin(User $user, IUserRepository $userRepository, IGroupRepository $groupRepository)
    {
        $this->_Handled = true;
        return $user;
    }
}
