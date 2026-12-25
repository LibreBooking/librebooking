<?php

require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Authentication/namespace.php');
require_once(ROOT_DIR . 'lib/Email/Messages/AccountDeletedEmail.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');

use LibreBooking\Application\Attribute\AttributeViewerAccess;
use LibreBooking\Domain\Attribute\SubmittedAttributeValues;
use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeSubject;
use LibreBooking\Domain\Attribute\AttributeCategory;

interface IManageUsersService
{
    /**
     * @param $username string
     * @param $email string
     * @param $firstName string
     * @param $lastName string
     * @param $password string
     * @param $timezone string
     * @param $language string
     * @param $homePageId int
     * @param $extraAttributes array|string[]
     * @param int[] $groupIds the groups the user is created in; attributes limited to them are checked for the user
     * @return User|null null when the current session is not an application administrator
     */
    public function AddUser(
        $username,
        $email,
        $firstName,
        $lastName,
        $password,
        $timezone,
        $language,
        $homePageId,
        $extraAttributes,
        SubmittedAttributeValues $customAttributes,
        array $groupIds = []
    );

    /**
     * @param $userId int
     * @param $username string
     * @param $email string
     * @param $firstName string
     * @param $lastName string
     * @param $timezone string
     * @param $extraAttributes string[]|array
     * @param int[]|null $groupIds the groups the user is saved with, which
     *                             decide where an attribute applies; null
     *                             for the user's current groups
     * @return User|null null when the current session is not an application administrator
     */
    public function UpdateUser($userId, $username, $email, $firstName, $lastName, $timezone, $extraAttributes, SubmittedAttributeValues $customAttributes, ?array $groupIds = null);

    /**
     * Changes one value and keeps the others.
     *
     * @param $userId int
     * @param array<int, string> $attribute the one value by attribute id
     */
    public function ChangeAttribute($userId, array $attribute);

    /**
     * Changes the given values and keeps the others.
     *
     * @param $userId int
     * @param array<int, string> $attributes by attribute id
     */
    public function ChangeAttributes($userId, array $attributes);

    /**
     * @param $userId int
     */
    public function DeleteUser($userId);

    /**
     * @param User|null $user nothing changes when null
     * @param int[]|null $groupIds nothing changes when null
     */
    public function ChangeGroups($user, $groupIds);

    /**
     * @param int $userId
     * @param string $password
     */
    public function UpdatePassword($userId, $password);

    /**
     * @param string $email
     * @return User
     */
    public function LoadUser($email);
}

class ManageUsersService implements IManageUsersService
{
    /**
     * @var IRegistration
     */
    private $registration;

    /**
     * @var IUserRepository
     */
    private $userRepository;

    /**
     * @var IGroupRepository
     */
    private $groupRepository;

    /**
     * @var IUserViewRepository
     */
    private $userViewRepository;

    /**
     * @var PasswordEncryption
     */
    private $passwordEncryption;

    private IAttributeService $attributeService;

    public function __construct(
        IRegistration $registration,
        IUserRepository $userRepository,
        IGroupRepository $groupRepository,
        IUserViewRepository $userViewRepository,
        PasswordEncryption $passwordEncryption,
        IAttributeService $attributeService
    ) {
        $this->registration = $registration;
        $this->userRepository = $userRepository;
        $this->groupRepository = $groupRepository;
        $this->userViewRepository = $userViewRepository;
        $this->passwordEncryption = $passwordEncryption;
        $this->attributeService = $attributeService;
    }

    public function AddUser(
        $username,
        $email,
        $firstName,
        $lastName,
        $password,
        $timezone,
        $language,
        $homePageId,
        $extraAttributes,
        SubmittedAttributeValues $customAttributes,
        array $groupIds = []
    ) {
        $currentUser = ServiceLocator::GetServer()->GetUserSession();
        if (!$currentUser->IsAdmin) {
            // only application administrators may create accounts
            Log::Error('AddUser denied. UserId=%s is not an application administrator', $currentUser->UserId);
            return null;
        }

        $groups = $groupIds === [] ? null : array_map(
            callback: static fn (int $groupId): UserGroup => new UserGroup(groupId: $groupId, groupName: ''),
            array: array_values(array_unique(array: array_map(callback: intval(...), array: $groupIds)))
        );

        $user = $this->registration->Register(
            login: $username,
            email: $email,
            firstName: $firstName,
            lastName: $lastName,
            password: $password,
            timezone: $timezone,
            language: $language,
            homepageId: $homePageId,
            additionalFields: $extraAttributes,
            attributeValues: $customAttributes,
            groups: $groups,
            acceptTerms: false,
            attributeAccess: self::AdminAccess()
        );

        return $user;
    }

    public function ChangeAttribute($userId, array $attribute)
    {
        $currentUser = ServiceLocator::GetServer()->GetUserSession();
        if (!$currentUser->IsAdmin) {
            // only application administrators may change user attributes
            Log::Error('ChangeAttribute denied. UserId=%s is not an application administrator. Target UserId=%s', $currentUser->UserId, $userId);
            return;
        }

        $this->ChangeAttributes(userId: $userId, attributes: $attribute);
    }

    public function ChangeAttributes($userId, array $attributes)
    {
        $currentUser = ServiceLocator::GetServer()->GetUserSession();
        if (!$currentUser->IsAdmin) {
            // only application administrators may change user attributes
            Log::Error('ChangeAttributes denied. UserId=%s is not an application administrator. Target UserId=%s', $currentUser->UserId, $userId);
            return;
        }

        $user = $this->userRepository->LoadById($userId);
        $this->ChangeAttributeValues(user: $user, userId: (int) $userId, submitted: SubmittedAttributeValues::fromArray(values: $attributes));
        $this->userRepository->Update($user);
    }

    public function DeleteUser($userId, $notify = true)
    {
        $currentUser = ServiceLocator::GetServer()->GetUserSession();
        if (!$currentUser->IsAdmin) {
            // only application administrators may delete accounts
            Log::Error('DeleteUser denied. UserId=%s is not an application administrator. Target UserId=%s', $currentUser->UserId, $userId);
            return;
        }

        if ($currentUser->UserId == $userId) {
            // don't delete own account
            return;
        }

        $user = $this->userRepository->LoadById($userId);
        $this->userRepository->DeleteById($userId);

        if ($notify && Configuration::Instance()->GetKey(ConfigKeys::REGISTRATION_NOTIFY_ADMIN, new BooleanConverter())) {
            $applicationAdmins = $this->userViewRepository->GetApplicationAdmins();
            $groupAdmins = $this->userViewRepository->GetGroupAdmins($userId);

            foreach ($applicationAdmins as $applicationAdmin) {
                ServiceLocator::GetEmailService()->Send(new AccountDeletedEmail($user, $applicationAdmin, $currentUser));
            }

            foreach ($groupAdmins as $groupAdmin) {
                ServiceLocator::GetEmailService()->Send(new AccountDeletedEmail($user, $groupAdmin, $currentUser));
            }
        }
    }

    public function UpdateUser($userId, $username, $email, $firstName, $lastName, $timezone, $extraAttributes, SubmittedAttributeValues $customAttributes, ?array $groupIds = null)
    {
        $currentUser = ServiceLocator::GetServer()->GetUserSession();
        if (!$currentUser->IsAdmin) {
            // only application administrators may update accounts
            Log::Error('UpdateUser denied. UserId=%s is not an application administrator. Target UserId=%s', $currentUser->UserId, $userId);
            return null;
        }

        $attributes = new UserAttribute($extraAttributes);
        $user = $this->userRepository->LoadById($userId);
        $user->ChangeName($firstName, $lastName);
        $user->ChangeEmailAddress($email);
        $user->ChangeUsername($username);
        $user->ChangeTimezone($timezone);
        $user->ChangeAttributes(
            $attributes->Get(UserAttribute::Phone),
            $attributes->Get(UserAttribute::Organization),
            $attributes->Get(UserAttribute::Position)
        );

        $this->ChangeAttributeValues(user: $user, userId: (int) $userId, submitted: $customAttributes, groupIds: $groupIds);
        $this->userRepository->Update($user);

        return $user;
    }

    /**
     * Applies the edit rule as the current session sees the user, as the
     * edit dialog shows it (see AttributeViewerAccess::forUser): values the
     * session may not edit for this user are kept.
     *
     * @param int[]|null $groupIds the groups the user is saved with; null for the current ones
     */
    private function ChangeAttributeValues(User $user, int $userId, SubmittedAttributeValues $submitted, ?array $groupIds = null): void
    {
        $user->ChangeAttributeValues(values: $this->attributeService->ApplyEdit(
            category: AttributeCategory::User->value,
            subject: $groupIds === null ? $user->AttributeSubject() : AttributeSubject::forUser(userId: $userId, groupIds: array_values(array_unique(array: array_map(callback: intval(...), array: $groupIds)))),
            access: (new AttributeViewerAccess())->forUser(viewer: ServiceLocator::GetServer()->GetUserSession(), userId: $userId),
            stored: $user->AttributeValues(),
            submitted: $submitted,
        ));
    }

    /**
     * Only application administrators may add users here.
     */
    private static function AdminAccess(): AccessContext
    {
        return AccessContext::admin();
    }

    public function ChangeGroups($user, $groupIds)
    {
        if (is_null($user) || is_null($groupIds)) {
            return;
        }

        $existingGroupIds = [];
        foreach ($user->Groups() as $group) {
            $existingGroupIds[] = $group->GroupId;
        }

        foreach ($groupIds as $targetGroupId) {
            if (!in_array($targetGroupId, $existingGroupIds)) {
                // add group
                $group = $this->groupRepository->LoadById($targetGroupId);
                $group->AddUser($user->Id());
                $this->groupRepository->Update($group);
            }
        }

        foreach ($existingGroupIds as $existingId) {
            if (!in_array($existingId, $groupIds)) {
                // remove user
                $group = $this->groupRepository->LoadById($existingId);
                $group->RemoveUser($user->Id());
                $this->groupRepository->Update($group);
            }
        }
    }

    public function UpdatePassword($userId, $password)
    {
        $currentUser = ServiceLocator::GetServer()->GetUserSession();
        if (!$currentUser->IsAdmin) {
            // only application administrators may change passwords
            Log::Error('UpdatePassword denied. UserId=%s is not an application administrator. Target UserId=%s', $currentUser->UserId, $userId);
            return;
        }

        $user = $this->userRepository->LoadById($userId);

        $encrypted = $this->passwordEncryption->EncryptPassword($password);

        $user->ChangePassword($encrypted->EncryptedPassword(), $encrypted->Salt());

        $this->userRepository->Update($user);
    }

    public function LoadUser($email)
    {
        return $this->userRepository->LoadByUsername($email);
    }
}
