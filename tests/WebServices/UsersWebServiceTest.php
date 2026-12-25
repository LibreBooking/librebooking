<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'WebServices/UsersWebService.php');

use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use LibreBooking\Domain\Attribute\AttributeValues;

class UsersWebServiceTest extends TestBase
{
    /**
     * @var FakeRestServer
     */
    private $server;

    /**
     * @var UsersWebService
     */
    private $service;

    /**
     * @var IUserRepository|PHPUnit\Framework\MockObject\MockObject
     */
    private $userRepository;

    /**
     * @var IUserRepositoryFactory|PHPUnit\Framework\MockObject\MockObject
     */
    private $userRepositoryFactory;

    /**
     * @var IAttributeService|PHPUnit\Framework\MockObject\MockObject
     */
    private $attributeService;

    public function setUp(): void
    {
        parent::setup();

        $this->server = new FakeRestServer();
        $this->userRepository = $this->createMock('IUserRepository');
        $this->userRepositoryFactory = $this->createMock('IUserRepositoryFactory');
        $this->attributeService = $this->createMock('IAttributeService');

        $this->service = new UsersWebService($this->server, $this->userRepositoryFactory, $this->attributeService);
    }

    public function testGetsAllUsers()
    {
        $userId = 123232;
        $userItemView = new UserItemView();
        $userItemView->Id = $userId;
        $userItemView->DateCreated = Date::Now();
        $userItemView->LastLogin = Date::Now();

        $userList = [$userItemView];
        $users = new PageableData($userList);
        $attributes = self::UserAttributes();

        $username = 'username';
        $position = 'position';
        $att1 = 'att1';

        $this->server->SetQueryString(WebServiceQueryStringKeys::USERNAME, $username);
        $this->server->SetQueryString(WebServiceQueryStringKeys::POSITION, $position);
        $this->server->SetQueryString('att1', $att1);

        $expectedFilter = new UserFilter(username: $username, position: $position, attributeValues: [1 => $att1], attributeDefinitions: [$attributes[0]]);

        $this->userRepositoryFactory->expects($this->once())
                ->method('Create')
                ->with($this->equalTo($this->server->GetSession()))
                ->willReturn($this->userRepository);

        $this->userRepository->expects($this->once())
                ->method('GetList')
                ->with($this->isNull(), $this->isNull(), $this->isNull(), $this->isNull(), $expectedFilter->GetFilter(), AccountStatus::ACTIVE)
                ->willReturn($users);

        $this->attributeService->expects($this->once())
                ->method('GetByCategory')
                ->with($this->equalTo(AttributeCategory::User->value))
                ->willReturn($attributes);

        $expectedResponse = new UsersResponse($this->server, $userList, $attributes, $this->server->GetSession());

        $this->service->GetUsers();

        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    public function testGetsASingleUserIfAllowed()
    {
        $sessionUserId = $this->server->GetSession()->UserId;

        $userId = 999;
        $this->HideUsers(true);

        $user = new FakeUser($userId);
        $me = new FakeUser($sessionUserId);
        $me->_SetIsAdminForUser(true);

        $attributes = $this->createMock('IEntityAttributeList');

        $this->userRepositoryFactory->expects($this->once())
                ->method('Create')
                ->with($this->equalTo($this->server->GetSession()))
                ->willReturn($this->userRepository);

        $this->userRepository->expects($this->exactly(2))
                ->method('LoadById')
                ->willReturnMap(
                    [
                        [$userId, $user],
                        [$sessionUserId, $me]
                    ]
                );

        $this->attributeService->expects($this->once())
                ->method('GetAttributes')
                ->with($this->equalTo(AttributeCategory::User->value), $this->equalTo([$userId]))
                ->willReturn($attributes);

        $expectedResponse = new UserResponse($this->server, $user, $attributes, AccessContext::nobody());

        $this->service->GetUser($userId);

        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    public function testGetsASingleUserIfCurrentUserIdMatches()
    {
        $userId = $this->server->GetSession()->UserId;
        $user = new FakeUser($userId);

        $this->HideUsers(true);

        $attributes = $this->createMock('IEntityAttributeList');

        $this->userRepositoryFactory->expects($this->once())
                ->method('Create')
                ->with($this->equalTo($this->server->GetSession()))
                ->willReturn($this->userRepository);

        $this->userRepository->expects($this->once())
                ->method('LoadById')
                ->with($this->equalTo($userId))
                ->willReturn($user);

        $this->attributeService->expects($this->once())
                ->method('GetAttributes')
                ->with($this->equalTo(AttributeCategory::User->value), $this->equalTo([$userId]))
                ->willReturn($attributes);

        $expectedResponse = new UserResponse($this->server, $user, $attributes, AccessContext::nobody());

        $this->service->GetUser($userId);

        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    public function testWhenUserIsNotFound()
    {
        $userId = 999;
        $this->HideUsers(false);

        $this->userRepositoryFactory->expects($this->once())
                ->method('Create')
                ->with($this->equalTo($this->server->GetSession()))
                ->willReturn($this->userRepository);

        $this->userRepository->expects($this->once())
                ->method('LoadById')
                ->with($this->equalTo($userId))
                ->willReturn(User::Null());

        $expectedResponse = RestResponse::NotFound();

        $this->service->GetUser($userId);

        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
        $this->assertEquals(RestResponse::NOT_FOUND_CODE, $this->server->_LastResponseCode);
    }

    public function testWhenNotAllowedToGetUser()
    {
        $sessionUserId = $this->server->GetSession()->UserId;

        $userId = 999;
        $this->HideUsers(true);

        $user = new FakeUser($userId);
        $me = new FakeUser($sessionUserId);
        $me->_SetIsAdminForUser(false);
        $attributes = $this->createMock('IEntityAttributeList');

        $this->userRepositoryFactory->expects($this->once())
                ->method('Create')
                ->with($this->equalTo($this->server->GetSession()))
                ->willReturn($this->userRepository);

        $this->userRepository->expects($this->exactly(2))
                ->method('LoadById')
                ->willReturnMap(
                    [
                        [$userId, $user],
                        [$sessionUserId, $me]
                    ]
                );

        $this->attributeService->expects($this->once())
                ->method('GetAttributes')
                ->with($this->equalTo(AttributeCategory::User->value), $this->equalTo([$userId]))
                ->willReturn($attributes);

        $this->service->GetUser($userId);

        $this->assertEquals(RestResponse::Unauthorized(), $this->server->_LastResponse);
        $this->assertEquals(RestResponse::UNAUTHORIZED_CODE, $this->server->_LastResponseCode);
    }

    public function testWhenNotHidingUserDetails()
    {
        $this->HideUsers(false);

        $userId = 999;
        $user = new FakeUser($userId);

        $attributes = $this->createMock('IEntityAttributeList');

        $this->userRepositoryFactory->expects($this->once())
                ->method('Create')
                ->with($this->equalTo($this->server->GetSession()))
                ->willReturn($this->userRepository);

        $this->userRepository->expects($this->once())
                ->method('LoadById')
                ->with($this->equalTo($userId))
                ->willReturn($user);

        $this->attributeService->expects($this->once())
                ->method('GetAttributes')
                ->with($this->equalTo(AttributeCategory::User->value), $this->equalTo([$userId]))
                ->willReturn($attributes);

        $expectedResponse = new UserResponse($this->server, $user, $attributes, AccessContext::nobody());

        $this->service->GetUser($userId);

        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    public function testTheUserListFilterIgnoresAttributesTheCallerMayNotSeeOnEveryUser(): void
    {
        $this->attributeService->method('GetByCategory')->willReturn(self::UserAttributes());
        $this->userRepositoryFactory->method('Create')->willReturn($this->userRepository);
        $filters = [];
        $this->userRepository->method('GetList')->willReturnCallback(
            function ($pageNumber, $pageSize, $sortField, $sortDirection, ISqlFilter $filter) use (&$filters): PageableData {
                $filters[] = array_map(callback: static fn (Criteria $criteria): mixed => $criteria->Value, array: $filter->Criteria());

                return new PageableData([]);
            }
        );
        $this->server->SetQueryString('att1', 'a');
        $this->server->SetQueryString('att3', 'secret');
        $this->server->SetQueryString('att4', 'mine');

        $this->service->GetUsers();
        $session = $this->server->GetSession();
        $session->IsAdmin = true;
        $this->service->GetUsers();
        $session->AllowAdminPrivileges = false;
        $this->service->GetUsers();

        $this->assertSame([1, 2, '%a%'], $filters[0], 'as a user: owner and admin values of others are not filtered by');
        $this->assertSame([1, 2, '%a%', 3, 2, '%secret%', 4, 2, '%mine%'], $filters[1], 'as an application admin');
        $this->assertSame([1, 2, '%a%'], $filters[2], 'as an application admin without admin rights');
    }

    public function testTheUserListApiAppliesScopeAndViewLevel(): void
    {
        $authorization = new FakeAuthorizationService();
        $this->fakePluginManager->authorizationPlugin = $authorization;
        $me = $this->server->GetSession()->UserId;
        $other = 999;
        $this->attributeService->method('GetByCategory')->willReturn(self::UserAttributes());
        $this->userRepositoryFactory->method('Create')->willReturn($this->userRepository);
        $this->userRepository->method('GetList')->willReturn(new PageableData([
            self::ListedUser(userId: $me, groupIds: ['7']),
            self::ListedUser(userId: $other, groupIds: []),
        ]));
        $values = function (): array {
            $this->assertInstanceOf(UsersResponse::class, $this->server->_LastResponse);

            return array_map(
                callback: static fn (UserItemResponse $user): array => array_map(
                    callback: static fn (CustomAttributeResponse $attribute): ?string => $attribute->value,
                    array: $user->customAttributes,
                ),
                array: $this->server->_LastResponse->users,
            );
        };

        $this->service->GetUsers();
        $this->assertSame([['everyone', 'group 7', 'owner'], ['everyone']], $values(), 'as a user');

        $this->server->GetSession()->IsAdmin = true;
        $this->service->GetUsers();
        $this->assertSame([['everyone', 'group 7', 'admin', 'owner'], ['everyone', 'admin', 'owner']], $values(), 'as their admin');
    }

    public function testTheUserApiAppliesScopeAndViewLevel(): void
    {
        $authorization = new FakeAuthorizationService();
        $this->fakePluginManager->authorizationPlugin = $authorization;
        $userId = 999;
        $user = new FakeUser($userId);
        $attributes = new AttributeList();
        $entityValues = [];
        foreach (self::UserAttributes() as $attribute) {
            $attributes->AddDefinition($attribute);
            $entityValues[$attribute->Id()] = $attribute->Label();
        }
        $attributes->AddValues(entityId: $userId, values: AttributeValues::fromArray(values: $entityValues));
        $this->attributeService->method('GetAttributes')->willReturn($attributes);
        $this->userRepositoryFactory->method('Create')->willReturn($this->userRepository);
        $this->userRepository->method('LoadById')->willReturn($user);
        $values = function (): array {
            $this->assertInstanceOf(UserResponse::class, $this->server->_LastResponse);

            return array_map(callback: static fn (CustomAttributeResponse $attribute): ?string => $attribute->value, array: $this->server->_LastResponse->customAttributes);
        };

        $this->service->GetUser($userId);
        $this->assertSame(['everyone'], $values(), 'as another user');

        $authorization->_IsAdminFor = true;
        $this->service->GetUser($userId);
        $this->assertSame(['everyone', 'admin', 'owner'], $values(), 'as their admin');

        $user->SetGroups([new UserGroup(groupId: 7, groupName: 'g')]);
        $this->service->GetUser($userId);
        $this->assertSame(['everyone', 'group 7', 'admin', 'owner'], $values(), 'as the admin of a member of group 7');
    }

    /**
     * @return CustomAttribute[]
     */
    private static function UserAttributes(): array
    {
        $attribute = static fn (int $id, string $label, AttributeAccessLevel $viewLevel, AttributeScope $scope = new AttributeScope()): CustomAttribute => CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: $id,
            label: $label,
            type: AttributeType::SingleLineText,
            category: AttributeCategory::User,
            scope: $scope,
            access: new AttributeAccess(viewLevel: $viewLevel, editLevel: AttributeAccessLevel::Admin),
        ));

        return [
            $attribute(id: 1, label: 'everyone', viewLevel: AttributeAccessLevel::Everyone),
            $attribute(id: 2, label: 'group 7', viewLevel: AttributeAccessLevel::Everyone, scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [7])])),
            $attribute(id: 3, label: 'admin', viewLevel: AttributeAccessLevel::Admin),
            $attribute(id: 4, label: 'owner', viewLevel: AttributeAccessLevel::Owner),
        ];
    }

    /**
     * @param string[] $groupIds as the user list query returns them
     */
    private static function ListedUser(int $userId, array $groupIds): UserItemView
    {
        $user = new UserItemView();
        $user->Id = $userId;
        $user->DateCreated = Date::Now();
        $user->LastLogin = Date::Now();
        $user->GroupIds = $groupIds;
        foreach (self::UserAttributes() as $attribute) {
            $user->Attributes->Add($attribute->Id(), $attribute->Label());
        }

        return $user;
    }

    private function HideUsers($hide)
    {
        $this->fakeConfig->SetKey(ConfigKeys::PRIVACY_HIDE_USER_DETAILS, $hide);
    }
}
