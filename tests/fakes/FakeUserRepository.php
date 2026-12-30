<?php

declare(strict_types=1);

class FakeUserRepository implements IUserRepository
{
    /**
     * @var User
     */
    public $_User;
    /**
     * @var User
     */
    public $_UpdatedUser;
    /**
     * @var User
     */
    public $_AddedUser;

    /**
     * @var int|null
     */
    public $_Exists = null;

    /**
     * @var array<int, UserGroup[]> what LoadGroups() returns, by user id
     */
    public array $_GroupsByUserId = [];

    /**
     * @var array{0:mixed, 1:mixed}|null Page number and size passed to GetList()
     */
    public $_GetListPaging = null;

    /**
     * @var UserDto
     */
    public $_UserDto;
    /**
     * @var UserDto[]
     */
    public $_UserDtos;
    /**
     * @var PageableData
     */
    public $_UserList;
    /**
     * @var User[]
     */
    public $_UserById = [];
    /**
     * @var UserDto[]
     */
    public $_AllUsers = [];
    public $_DeletedUserId;
    /**
     * @var User|null
     */
    public $_LoginDataUpdatedUser = null;

    public function __construct()
    {
        $this->_User = new FakeUser(123);
    }
    /**
     * @param int $userId
     * @return User
     */
    public function LoadById($userId)
    {
        if ($userId !== null && array_key_exists($userId, $this->_UserById)) {
            return $this->_UserById[$userId];
        }
        return $this->_User;
    }

    /**
     * @param string $publicId
     * @return User
     */
    public function LoadByPublicId($publicId)
    {
        return $this->_User;
    }

    /**
     * @param string $userName
     * @return User
     */
    public function LoadByUsername($userName)
    {
        return $this->_User;
    }

    /**
     * @var array<string, User> users found by e-mail address
     */
    public $_UserByEmail = [];

    public function FindByEmail($emailAddress): ?User
    {
        return $this->_UserByEmail[$emailAddress] ?? null;
    }

    /**
     * @param User $user
     * @return void
     */
    public function Update(User $user)
    {
        $this->_UpdatedUser = $user;
    }

    public function UpdateLoginData(User $user, ?string $language): void
    {
        $this->_LoginDataUpdatedUser = $user;
    }

    /**
     * @param User $user
     * @return int
     */
    public function Add(User $user)
    {
        $this->_AddedUser = $user;
        return 1;
    }

    /**
     * @param $userId int
     * @return void
     */
    public function DeleteById($userId)
    {
        $this->_DeletedUserId = $userId;
    }

    /**
     * @param int $userId
     * @return UserDto
     */
    public function GetById($userId)
    {
        if ($this->_UserDto != null) {
            return $this->_UserDto;
        }

        return $this->_UserDtos[$userId];
    }

    /**
     * @return UserDto[]
     */
    public function GetAll()
    {
        return $this->_AllUsers;
    }

    /**
     * @param int $pageNumber
     * @param int $pageSize
     * @param null|string $sortField
     * @param null|string $sortDirection
     * @param null|ISqlFilter $filter
     * @param AccountStatus|int $accountStatus
     * @return PageableData|UserItemView[]
     */
    public function GetList(
        $pageNumber,
        $pageSize,
        $sortField = null,
        $sortDirection = null,
        $filter = null,
        $accountStatus = AccountStatus::ALL
    ) {
        $this->_GetListPaging = [$pageNumber, $pageSize];
        return $this->_UserList;
    }

    /**
     * @param int $resourceId
     * @return array|UserDto[]
     */
    public function GetResourceAdmins($resourceId)
    {
        return [];
    }

    /**
     * @return array|UserDto[]
     */
    public function GetApplicationAdmins()
    {
        return [];
    }

    /**
     * @param int $userId
     * @return array|UserDto[]
     */
    public function GetGroupAdmins($userId)
    {
        return [];
    }

    /**
     * @param $userId int
     * @param $roleLevels int|null|array|int[]
     * @return array|UserGroup[]
     */
    public function LoadGroups($userId, $roleLevels = null)
    {
        return $this->_GroupsByUserId[$userId] ?? [];
    }

    /**
     * @param string $emailAddress
     * @param string $userName
     * @return int|null
     */
    public function UserExists($emailAddress, $userName)
    {
        return $this->_Exists;
    }

    /**
     * @return int
     */
    public function GetCount()
    {
        return 0;
    }
}
