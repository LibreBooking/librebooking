<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/Authorization/namespace.php');

class AuthorizationServiceTest extends TestBase
{
    /**
     * @var AuthorizationService
     */
    private $authorizationService;

    private IUserRepository&\PHPUnit\Framework\MockObject\Stub $userRepository;

    public function setUp(): void
    {
        parent::setup();

        $this->userRepository = $this->createStub('IUserRepository');
        $this->authorizationService = new AuthorizationService($this->userRepository);
    }

    public function testCanReserveForOthersIfUserIsAdminOrGroupAdmin()
    {
        $userId = 123;

        $adminUser = new FakeUserSession(true);
        $user = new FakeUserSession(false, null, $userId);

        $groupAdmin = $this->createMock('User');
        $normalDude = $this->createMock('User');

        $groupAdmin->expects($this->once())
                ->method('IsGroupAdmin')
                ->willReturn(true);

        $normalDude->expects($this->once())
                ->method('IsGroupAdmin')
                ->willReturn(false);

        $userRepository = $this->createMock('IUserRepository');
        $userRepository->expects($this->exactly(2))
                ->method('LoadById')
                ->with($this->equalTo($userId))
                ->willReturn($groupAdmin, $normalDude);
        $authorizationService = new AuthorizationService($userRepository);

        $asAdmin = $authorizationService->CanReserveForOthers($adminUser);
        $asGroupAdmin = $authorizationService->CanReserveForOthers($user);
        $asNormalDude = $authorizationService->CanReserveForOthers($user);

        $this->assertTrue($asAdmin);
        $this->assertTrue($asGroupAdmin);
        $this->assertFalse($asNormalDude);
    }

    public function testCanReserveForAnotherUserIfAdminOrGroupAdmin()
    {
        $userId = 123;
        $reserveForId = 222;

        $adminUser = new FakeUserSession(true);
        $user = new FakeUserSession(false, null, $userId);
        $user->IsGroupAdmin = true;

        $groupAdmin = $this->createMock('User');
        $normalDude = $this->createMock('User');
        $reserveForUser = $this->createStub('User');

        // group admin
        $userRepository = $this->createMock('IUserRepository');
        $userRepository->expects($this->exactly(4))
                ->method('LoadById')
                ->willReturn($groupAdmin, $reserveForUser, $normalDude, $reserveForUser);
        $authorizationService = new AuthorizationService($userRepository);

        $groupAdmin->expects($this->once())
                ->method('IsAdminFor')
                ->with($this->equalTo($reserveForUser))
                ->willReturn(true);

        $normalDude->expects($this->once())
                ->method('IsAdminFor')
                ->with($this->equalTo($reserveForUser))
                ->willReturn(false);

        $asAdmin = $authorizationService->CanReserveFor($adminUser, $reserveForId);
        $asGroupAdmin = $authorizationService->CanReserveFor($user, $reserveForId);
        $asNormalDude = $authorizationService->CanReserveFor($user, $reserveForId);

        $this->assertTrue($asAdmin);
        $this->assertTrue($asGroupAdmin);
        $this->assertFalse($asNormalDude);
    }

    public function testCanApproveForAnotherUserIfAdminOrGroupAdmin()
    {
        $userId = 123;
        $reserveForId = 222;

        $adminUser = new FakeUserSession(true);
        $user = new FakeUserSession(false, null, $userId);
        $user->IsGroupAdmin = true;

        $groupAdmin = $this->createMock('User');
        $normalDude = $this->createMock('User');

        $reserveForUser = $this->createStub('User');

        // group admin
        $userRepository = $this->createMock('IUserRepository');
        $userRepository->expects($this->exactly(4))
                ->method('LoadById')
                ->willReturn($groupAdmin, $reserveForUser, $normalDude, $reserveForUser);
        $authorizationService = new AuthorizationService($userRepository);

        $groupAdmin->expects($this->once())
                ->method('IsAdminFor')
                ->with($this->equalTo($reserveForUser))
                ->willReturn(true);

        // normal dude
        $normalDude->expects($this->once())
                ->method('IsAdminFor')
                ->with($this->equalTo($reserveForUser))
                ->willReturn(false);

        $asAdmin = $authorizationService->CanApproveFor($adminUser, $reserveForId);
        $asGroupAdmin = $authorizationService->CanApproveFor($user, $reserveForId);
        $asNormalDude = $authorizationService->CanApproveFor($user, $reserveForId);

        $this->assertTrue($asAdmin);
        $this->assertTrue($asGroupAdmin);
        $this->assertFalse($asNormalDude);
    }

    public function testIsApplicationAdministratorIfAtLeastOneGroupCanAdministerApplication()
    {
        $userId = 123;
        $expectedIsAdmin = true;

        $groups = [
            new UserGroup(groupId: 1, groupName: 'group1', adminGroupId: null, roleLevel: RoleLevel::APPLICATION_ADMIN),
            new UserGroup(groupId: 3, groupName: 'group3', adminGroupId: null, roleLevel: RoleLevel::APPLICATION_ADMIN),
        ];

        $user = new User();
        $user->WithGroups($groups);


        $actualIsAdmin = $this->authorizationService->IsApplicationAdministrator($user);

        $this->assertEquals($expectedIsAdmin, $actualIsAdmin);
    }

    public function testIsApplicationAdminIfConfigured()
    {
        $email = 'abc123@email.com';
        $user = new User();
        $user->ChangeEmailAddress($email);

        $this->fakeConfig->SetKey(ConfigKeys::ADMIN_EMAIL, $email);
        $actualIsAdmin = $this->authorizationService->IsApplicationAdministrator($user);

        $this->assertTrue($actualIsAdmin);
    }

    public function testIsResourceAdminIfAtLeastOneGroupHasResourceAdminRole()
    {
        $userId = 123;
        $expectedIsAdmin = true;

        $groups = [
            new UserGroup(groupId: 1, groupName: 'group1', adminGroupId: null, roleLevel: RoleLevel::APPLICATION_ADMIN),
            new UserGroup(groupId: 3, groupName: 'group3', adminGroupId: null, roleLevel: RoleLevel::RESOURCE_ADMIN),
        ];

        $user = new User();
        $user->WithGroups($groups);

        $actualIsAdmin = $this->authorizationService->IsResourceAdministrator($user);

        $this->assertEquals($expectedIsAdmin, $actualIsAdmin);
    }

    public function testIsGroupAdminIfAtLeastOneGroupHasResourceAdminRole()
    {
        $userId = 123;
        $expectedIsAdmin = true;

        $groups = [
            new UserGroup(groupId: 1, groupName: 'group1', adminGroupId: null, roleLevel: RoleLevel::APPLICATION_ADMIN),
            new UserGroup(groupId: 3, groupName: 'group3', adminGroupId: null, roleLevel: RoleLevel::GROUP_ADMIN),
        ];

        $user = new User();
        $user->WithGroups($groups);

        $actualIsAdmin = $this->authorizationService->IsGroupAdministrator($user);

        $this->assertEquals($expectedIsAdmin, $actualIsAdmin);
    }

    public function testCanEditReservationOnResourceIfUserIsAdminOfThatResource()
    {
        $userId = 1234;
        $userSession = new UserSession($userId);
        $userSession->IsResourceAdmin = true;

        $groupAdmin = $this->createMock('User');
        $resource = $this->createStub('IResource');

        $userRepository = $this->createMock('IUserRepository');
        $userRepository->expects($this->once())
                ->method('LoadById')
                ->with($this->equalTo($userId))
                ->willReturn($groupAdmin);
        $authorizationService = new AuthorizationService($userRepository);

        $groupAdmin->expects($this->once())
                ->method('IsResourceAdminFor')
                ->with($this->equalTo($resource))
                ->willReturn(true);

        $canEdit = $authorizationService->CanEditForResource($userSession, $resource);

        $this->assertTrue($canEdit, 'should be able to edit because user is in admin group');
    }

    public function testCanApproveReservationOnResourceIfUserIsAdminOfThatResource()
    {
        $userId = 1234;
        $userSession = new UserSession($userId);
        $userSession->IsResourceAdmin = true;

        $groupAdmin = $this->createMock('User');
        $resource = $this->createStub('IResource');

        $userRepository = $this->createMock('IUserRepository');
        $userRepository->expects($this->once())
                ->method('LoadById')
                ->with($this->equalTo($userId))
                ->willReturn($groupAdmin);
        $authorizationService = new AuthorizationService($userRepository);

        $groupAdmin->expects($this->once())
                ->method('IsResourceAdminFor')
                ->with($this->equalTo($resource))
                ->willReturn(true);

        $canApprove = $authorizationService->CanApproveForResource($userSession, $resource);

        $this->assertTrue($canApprove, 'should be able to approve because user is in admin group');
    }
}
