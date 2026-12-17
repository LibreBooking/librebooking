<?php

require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'Presenters/ActionPresenter.php');
require_once(ROOT_DIR . 'lib/Application/Authentication/namespace.php');
require_once(ROOT_DIR . 'lib/Application/User/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Admin/UserImportCsv.php');
require_once(ROOT_DIR . 'lib/Application/Admin/CsvImportResult.php');
require_once(ROOT_DIR . 'lib/Application/Admin/ResourcePermissionService.php');
require_once(ROOT_DIR . 'lib/Application/Admin/ImpersonationService.php');
require_once(ROOT_DIR . 'lib/Application/Authorization/namespace.php');
require_once(ROOT_DIR . 'lib/Email/Messages/InviteUserEmail.php');
require_once(ROOT_DIR . 'lib/Email/Messages/AccountCreationForUserEmail.php');

use LibreBooking\Application\Attribute\AttributeViewerAccess;
use LibreBooking\Domain\Attribute\SubmittedAttributeValues;
use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeCheck;
use LibreBooking\Domain\Attribute\AttributeSubject;

class ManageUsersActions
{
    public const Activate = 'activate';
    public const AddUser = 'addUser';
    public const ChangeAttribute = 'changeAttribute';
    public const Deactivate = 'deactivate';
    public const DeleteUser = 'deleteUser';
    public const Password = 'password';
    public const Permissions = 'permissions';
    public const UpdateUser = 'updateUser';
    public const ChangeColor = 'changeColor';
    public const ImportUsers = 'importUsers';
    public const ChangeCredits = 'changeCredits';
    public const InviteUsers = 'inviteUsers';
    public const DeleteMultipleUsers = 'deleteMultipleUsers';
    public const Impersonate = 'impersonate';
}

interface IManageUsersPresenter
{
    public function AddUser();

    public function UpdateUser();
}

class ManageUsersPresenter extends ActionPresenter implements IManageUsersPresenter
{
    /**
     * @var IManageUsersPage
     */
    private $page;

    /**
     * @var IUserRepository
     */
    private $userRepository;

    private IResourceRepository $resourceRepository;

    /**
     * @var PasswordEncryption
     */
    private $passwordEncryption;

    /**
     * @var IManageUsersService
     */
    private $manageUsersService;

    /**
     * @var IAttributeService
     */
    private $attributeService;

    /**
     * @var IGroupRepository
     */
    private $groupRepository;

    /**
     * @var IGroupViewRepository
     */
    private $groupViewRepository;

    /**
     * @var IResourcePermissionService
     */
    private $resourcePermissionService;

    private IImpersonationService $impersonationService;

    /**
     * @param IGroupRepository $groupRepository
     */
    public function SetGroupRepository($groupRepository)
    {
        $this->groupRepository = $groupRepository;
    }

    /**
     * @param IGroupViewRepository $groupViewRepository
     */
    public function SetGroupViewRepository($groupViewRepository)
    {
        $this->groupViewRepository = $groupViewRepository;
    }

    /**
     * @param IAttributeService $attributeService
     */
    public function SetAttributeService($attributeService)
    {
        $this->attributeService = $attributeService;
    }

    /**
     * @param IManageUsersService $manageUsersService
     */
    public function SetManageUsersService($manageUsersService)
    {
        $this->manageUsersService = $manageUsersService;
    }

    public function SetResourceRepository(IResourceRepository $resourceRepository): void
    {
        $this->resourceRepository = $resourceRepository;
    }

    /**
     * @param IUserRepository $userRepository
     */
    public function SetUserRepository($userRepository)
    {
        $this->userRepository = $userRepository;
    }

    /**
     * @param IManageUsersPage $page
     * @param IUserRepository $userRepository
     * @param IResourceRepository $resourceRepository
     * @param PasswordEncryption $passwordEncryption
     * @param IManageUsersService $manageUsersService
     * @param IAttributeService $attributeService
     * @param IGroupRepository $groupRepository
     * @param IGroupViewRepository $groupViewRepository
     * @param IResourcePermissionService|null $resourcePermissionService
     * @param IImpersonationService|null $impersonationService
     */
    public function __construct(
        IManageUsersPage $page,
        IUserRepository $userRepository,
        IResourceRepository $resourceRepository,
        PasswordEncryption $passwordEncryption,
        IManageUsersService $manageUsersService,
        IAttributeService $attributeService,
        IGroupRepository $groupRepository,
        IGroupViewRepository $groupViewRepository,
        ?IResourcePermissionService $resourcePermissionService = null,
        ?IImpersonationService $impersonationService = null,
    ) {
        parent::__construct($page);

        $this->page = $page;
        $this->userRepository = $userRepository;
        $this->resourceRepository = $resourceRepository;
        $this->passwordEncryption = $passwordEncryption;
        $this->manageUsersService = $manageUsersService;
        $this->attributeService = $attributeService;
        $this->groupRepository = $groupRepository;
        $this->groupViewRepository = $groupViewRepository;
        $this->resourcePermissionService = $resourcePermissionService ?? new ResourcePermissionService($resourceRepository);
        $this->impersonationService = $impersonationService ?? new ImpersonationService(
            roleService: PluginManager::Instance()->LoadAuthorization(),
            userRepository: $userRepository
        );

        $this->AddAction(ManageUsersActions::Activate, 'Activate');
        $this->AddAction(ManageUsersActions::AddUser, 'AddUser');
        $this->AddAction(ManageUsersActions::Deactivate, 'Deactivate');
        $this->AddAction(ManageUsersActions::DeleteUser, 'DeleteUser');
        $this->AddAction(ManageUsersActions::Password, 'ResetPassword');
        $this->AddAction(ManageUsersActions::Permissions, 'ChangePermissions');
        $this->AddAction(ManageUsersActions::UpdateUser, 'UpdateUser');
        $this->AddAction(ManageUsersActions::ChangeAttribute, 'ChangeAttribute');
        $this->AddAction(ManageUsersActions::ChangeColor, 'ChangeColor');
        $this->AddAction(ManageUsersActions::ImportUsers, 'ImportUsers');
        $this->AddAction(ManageUsersActions::ChangeCredits, 'ChangeCredits');
        $this->AddAction(ManageUsersActions::InviteUsers, 'InviteUsers');
        $this->AddAction(ManageUsersActions::DeleteMultipleUsers, 'DeleteMultipleUsers');
        $this->AddAction(actionName: ManageUsersActions::Impersonate, actionMethod: 'Impersonate');
    }

    public function PageLoad()
    {
        $this->LoadUsers(pageNumber: $this->page->GetPageNumber(), pageSize: $this->page->GetPageSize());
    }

    /**
     * Binds the user list and the data the page needs alongside it.
     * Null page number and size load every matching user.
     */
    private function LoadUsers(?int $pageNumber, ?int $pageSize): void
    {
        if ($this->page->GetUserId() != null) {
            $userList = $this->userRepository->GetList(
                pageNumber: 1,
                pageSize: 1,
                filter: new SqlFilterEquals(ColumnNames::USER_ID, $this->page->GetUserId())
            );
        } else {
            $userList = $this->userRepository->GetList(
                pageNumber: $pageNumber,
                pageSize: $pageSize,
                sortField: $this->page->GetSortField(),
                sortDirection: $this->page->GetSortDirection(),
                accountStatus: $this->page->GetFilterStatusId()
            );
        }

        $groups = $this->groupViewRepository->GetList();
        $groupResults = $groups->Results();
        $this->page->BindGroups(groups: $groupResults);

        $adminGroupIds = [];
        foreach ($groupResults as $group) {
            if ($group->IsAdmin()) {
                $adminGroupIds[] = $group->Id();
            }
        }

        $users = $userList->Results();
        foreach ($users as $user) {
            $user->IsApplicationAdmin = Configuration::Instance()->IsAdminEmail(emailAddress: $user->Email)
                || !empty(array_intersect($user->GroupIds, $adminGroupIds));
        }

        $this->page->BindUsers(users: $users);
        $this->page->BindPageInfo(pageInfo: $userList->PageInfo());

        $user = $this->userRepository->LoadById(ServiceLocator::GetServer()->GetUserSession()->UserId);

        $resources = $this->GetResourcesThatCurrentUserCanAdminister($user);
        $this->page->BindResources($resources);

        $attributeList = $this->attributeService->GetByCategory(CustomAttributeCategory::USER);
        $session = ServiceLocator::GetServer()->GetUserSession();
        $viewerAccess = new AttributeViewerAccess(userRepository: $this->userRepository);
        $attributesByUser = [];
        foreach ($users as $listedUser) {
            $attributesByUser[$listedUser->Id] = CustomAttribute::VisibleValues(
                attributes: $attributeList,
                subject: AttributeSubject::forUser(userId: (int) $listedUser->Id, groupIds: array_map(callback: intval(...), array: $listedUser->GroupIds)),
                viewer: $viewerAccess->forListedUser(viewer: $session, userId: (int) $listedUser->Id, groupIds: array_map(callback: intval(...), array: $listedUser->GroupIds)),
                values: $listedUser->AttributeValues(),
            );
        }
        $this->page->BindAttributeList(attributeList: $attributeList, attributesByUser: $attributesByUser);

        $this->page->BindStatusDescriptions();
    }

    public function Deactivate()
    {
        $userSession = ServiceLocator::GetServer()->GetUserSession();
        if (!$userSession->IsAdmin) {
            // only application administrators may deactivate accounts
            Log::Error('Deactivate denied. UserId=%s is not an application administrator. Target UserId=%s', $userSession->UserId, $this->page->GetUserId());
            return;
        }

        if ($this->page->GetUserId() != ServiceLocator::GetServer()->GetUserSession()->UserId) {
            $user = $this->userRepository->LoadById($this->page->GetUserId());
            $user->Deactivate();
            $this->userRepository->Update($user);
            $this->page->SetJsonResponse(Resources::GetInstance()->GetString('Inactive'));
        } else {
            $this->page->SetJsonResponse(Resources::GetInstance()->GetString('Active'));
        }
    }

    public function Activate()
    {
        $userSession = ServiceLocator::GetServer()->GetUserSession();
        if (!$userSession->IsAdmin) {
            // only application administrators may activate accounts
            Log::Error('Activate denied. UserId=%s is not an application administrator. Target UserId=%s', $userSession->UserId, $this->page->GetUserId());
            return;
        }

        $user = $this->userRepository->LoadById($this->page->GetUserId());
        $user->Activate();
        $this->userRepository->Update($user);
        $this->page->SetJsonResponse(Resources::GetInstance()->GetString('Active'));
    }

    public function AddUser()
    {
        $defaultHomePageId = Configuration::Instance()->GetKey(ConfigKeys::DEFAULT_HOMEPAGE, new IntConverter());
        $extraAttributes = [
            UserAttribute::Organization => $this->page->GetOrganization(),
            UserAttribute::Phone => $this->page->GetPhone(),
            UserAttribute::Position => $this->page->GetPosition()
        ];

        $user = $this->manageUsersService->AddUser(
            $this->page->GetUserName(),
            $this->page->GetEmail(),
            $this->page->GetFirstName(),
            $this->page->GetLastName(),
            $this->page->GetPassword(),
            $this->page->GetTimezone(),
            Configuration::Instance()->GetKey(ConfigKeys::DEFAULT_LANGUAGE),
            empty($defaultHomePageId) ? Pages::DEFAULT_HOMEPAGE_ID : $defaultHomePageId,
            $extraAttributes,
            $this->page->GetAttributeValues()
        );

        if ($user == null) {
            return;
        }

        $userId = $user->Id();
        $groupId = $this->page->GetUserGroup();

        if (!empty($groupId)) {
            $group = $this->groupRepository->LoadById($groupId);
            $group->AddUser($userId);
            $this->groupRepository->Update($group);
        }

        if ($this->page->SendEmailNotification()) {
            ServiceLocator::GetEmailService()->Send(new AccountCreationForUserEmail(
                $user,
                $this->page->GetPassword(),
                ServiceLocator::GetServer()->GetUserSession()
            ));
        }
    }

    public function UpdateUser()
    {
        Log::Debug('Updating user %s', $this->page->GetUserId());

        $extraAttributes = [
            UserAttribute::Organization => $this->page->GetOrganization(),
            UserAttribute::Phone => $this->page->GetPhone(),
            UserAttribute::Position => $this->page->GetPosition()
        ];

        $this->manageUsersService->UpdateUser(
            userId: $this->page->GetUserId(),
            username: $this->page->GetUserName(),
            email: $this->page->GetEmail(),
            firstName: $this->page->GetFirstName(),
            lastName: $this->page->GetLastName(),
            timezone: $this->page->GetTimezone(),
            extraAttributes: $extraAttributes,
            customAttributes: $this->page->GetAttributeValues()
        );
    }

    public function DeleteUser()
    {
        $userId = $this->page->GetUserId();
        Log::Debug('Deleting user %s', $userId);

        $this->manageUsersService->DeleteUser($userId);
    }

    public function ChangePermissions()
    {
        $userSession = ServiceLocator::GetServer()->GetUserSession();
        if (!$userSession->IsAdmin) {
            // only application administrators may change resource permissions
            Log::Error('ChangePermissions denied. UserId=%s is not an application administrator. Target UserId=%s', $userSession->UserId, $this->page->GetUserId());
            return;
        }

        $currentUser = $this->userRepository->LoadById(ServiceLocator::GetServer()->GetUserSession()->UserId);
        $managedResourceIds = $this->resourcePermissionService->GetResourceIdsThatUserCanAdminister($currentUser);

        $user = $this->userRepository->LoadById($this->page->GetUserId());

        $permissionsByType = $this->resourcePermissionService->ParseSubmittedPermissions(
            $this->page->GetAllowedResourceIds(),
            $managedResourceIds,
        );

        $user->ChangeAllowedPermissions(
            $this->resourcePermissionService->MergeWithPreservedPermissions(
                existingIds: $user->GetFullAccessResourceIds(),
                managedResourceIds: $managedResourceIds,
                submittedIds: $permissionsByType['full'],
            )
        );
        $user->ChangeViewPermissions(
            $this->resourcePermissionService->MergeWithPreservedPermissions(
                existingIds: $user->GetViewAccessResourceIds(),
                managedResourceIds: $managedResourceIds,
                submittedIds: $permissionsByType['view'],
            )
        );

        $this->userRepository->Update($user);
    }

    public function ResetPassword()
    {
        $this->manageUsersService->UpdatePassword($this->page->GetUserId(), $this->page->GetPassword());
    }

    public function ChangeAttribute()
    {
        $userId = $this->page->GetUserId();

        $attributeValue = $this->GetInlineAttributeValue();
        if ($attributeValue === null) {
            Log::Debug('Not changing attributes, the submitted attribute name or value is not usable. UserId=%s', $userId);

            return;
        }

        $this->manageUsersService->ChangeAttribute($userId, $attributeValue);
    }

    public function ExportUsers()
    {
        $userSession = ServiceLocator::GetServer()->GetUserSession();
        if (!$userSession->IsAdmin) {
            // only application administrators may export users
            Log::Error('ExportUsers denied. UserId=%s is not an application administrator', $userSession->UserId);
            return;
        }

        $this->LoadUsers(pageNumber: null, pageSize: null);
        $this->page->ShowExportCsv();
    }

    public function ProcessDataRequest($dataRequest)
    {
        if ($dataRequest == 'permissions') {
            $this->page->SetJsonResponse($this->GetUserResourcePermissions());
        } elseif ($dataRequest == 'groups') {
            $this->page->SetJsonResponse($this->GetUserGroups());
        } elseif ($dataRequest == 'all') {
            $users = $this->userRepository->GetAll();
            $this->page->SetJsonResponse($users);
        } elseif ($dataRequest == 'template') {
            $this->ShowTemplateCSV();
        } elseif ($dataRequest == 'export') {
            $this->ExportUsers();
        } elseif ($dataRequest == 'update') {
            $this->ShowUpdate();
        }
    }

    /**
     * @return array{full: int[], view: int[]}
     */
    public function GetUserResourcePermissions()
    {
        $user = $this->userRepository->LoadById($this->page->GetUserId());
        return ['full' => $user->GetFullAccessResourceIds(), 'view' => $user->GetViewAccessResourceIds()];
    }

    /**
     * @return array<int, string>|null the value by attribute id; null when the submitted attribute name or value is not usable
     */
    private function GetInlineAttributeValue(): ?array
    {
        return AttributeFormParser::GetInlineAttributeValue(
            name: $this->page->GetName(),
            value: $this->page->GetValue(),
        );
    }

    protected function LoadValidators($action)
    {
        Log::Debug('Loading validators for %s', $action);

        if ($action == ManageUsersActions::UpdateUser) {
            $this->page->RegisterValidator('emailformat', new EmailValidator($this->page->GetEmail()));
            $this->page->RegisterValidator(
                'uniqueemail',
                new UniqueEmailValidator($this->userRepository, $this->page->GetEmail(), $this->page->GetUserId())
            );
            $this->page->RegisterValidator(
                'uniqueusername',
                new UniqueUserNameValidator($this->userRepository, $this->page->GetUserName(), $this->page->GetUserId())
            );
            $this->page->RegisterValidator(
                'updateAttributeValidator',
                new AttributeValidator(
                    service: $this->attributeService,
                    category: CustomAttributeCategory::USER,
                    attributes: iterator_to_array(iterator: $this->page->GetAttributeValues()),
                    entityId: $this->page->GetUserId(),
                    isAdmin: true
                )
            );
        }

        if ($action == ManageUsersActions::AddUser) {
            $this->page->RegisterValidator('addUserEmailformat', new EmailValidator($this->page->GetEmail()));
            $this->page->RegisterValidator(
                'addUserUniqueemail',
                new UniqueEmailValidator($this->userRepository, $this->page->GetEmail())
            );
            $this->page->RegisterValidator(
                'addUserUsername',
                new UniqueUserNameValidator($this->userRepository, $this->page->GetUserName())
            );
            $this->page->RegisterValidator(
                'addAttributeValidator',
                new AttributeValidator(
                    service: $this->attributeService,
                    category: CustomAttributeCategory::USER,
                    attributes: iterator_to_array(iterator: $this->page->GetAttributeValues()),
                    entityId: null,
                    isAdmin: true
                )
            );
        }

        if ($action == ManageUsersActions::ChangeAttribute) {
            $this->page->RegisterValidator(
                'attributeValidator',
                new AttributeValidatorInline(
                    service: $this->attributeService,
                    category: CustomAttributeCategory::USER,
                    attribute: $this->GetInlineAttributeValue(),
                    entityId: $this->page->GetUserId(),
                    isAdmin: true
                )
            );
        }

        if ($action == ManageUsersActions::ImportUsers) {
            $this->page->RegisterValidator('fileExtensionValidator', new FileExtensionValidator('csv', $this->page->GetImportFile()));
        }
    }

    /***
     * @return array|int[]
     */
    public function GetUserGroups()
    {
        $userId = $this->page->GetUserId();

        $user = $this->userRepository->LoadById($userId);

        $groups = [];
        foreach ($user->Groups() as $group) {
            $groups[] = $group->GroupId;
        }

        return $groups;
    }

    public function ChangeColor()
    {
        $userSession = ServiceLocator::GetServer()->GetUserSession();
        if (!$userSession->IsAdmin) {
            // only application administrators may change reservation colors
            Log::Error('ChangeColor denied. UserId=%s is not an application administrator. Target UserId=%s', $userSession->UserId, $this->page->GetUserId());
            return;
        }

        $userId = $this->page->GetUserId();
        Log::Debug('Changing reservation color for userId: %s', $userId);

        $color = $this->page->GetReservationColor();
        if (!$this->IsValidReservationColor($color)) {
            Log::Error('ChangeColor denied. Invalid reservation color. UserId=%s, Target UserId=%s', $userSession->UserId, $this->page->GetUserId());
            return;
        }

        $user = $this->userRepository->LoadById($userId);
        $user->ChangePreference(UserPreferences::RESERVATION_COLOR, $color);

        $this->userRepository->Update($user);
    }

    public function ChangeCredits()
    {
        $userSession = ServiceLocator::GetServer()->GetUserSession();
        if (!$userSession->IsAdmin) {
            // only application administrators may change credits
            Log::Error('ChangeCredits denied. UserId=%s is not an application administrator. Target UserId=%s', $userSession->UserId, $this->page->GetUserId());
            return;
        }

        $userId = $this->page->GetUserId();
        $creditCount = $this->page->GetValue();

        Log::Debug('Changing credit count for userId: %s to %s', $userId, $creditCount);

        $user = $this->userRepository->LoadById($userId);
        $user->ChangeCurrentCredits(
            $creditCount,
            Resources::GetInstance()->GetString('CreditsUpdatedLog', [ServiceLocator::GetServer()->GetUserSession()])
        );
        $this->userRepository->Update($user);
    }

    /**
     * @param User $user
     * @return BookableResource[]
     */
    private function GetResourcesThatCurrentUserCanAdminister($user)
    {
        $resources = [];
        $allResources = $this->resourceRepository->GetResourceList();
        foreach ($allResources as $resource) {
            if ($user->IsResourceAdminFor($resource)) {
                $resources[] = $resource;
            }
        }
        return $resources;
    }

    public function ImportUsers()
    {
        $userSession = ServiceLocator::GetServer()->GetUserSession();
        if (!$userSession->IsAdmin) {
            $this->page->SetImportResult(new CsvImportResult(0, [], 'User is not an admin'));
            return;
        }

        ini_set('max_execution_time', 600);

        $attributes = $this->attributeService->GetByCategory(CustomAttributeCategory::USER);
        /** @var CustomAttribute[] $attributesIndexed */
        $attributesIndexed = [];
        /** @var CustomAttribute $attribute */
        foreach ($attributes as $attribute) {
            if (!$attribute->LimitedToEntities()) {
                $attributesIndexed[strtolower($attribute->Label())] = $attribute;
            }
        }

        $groupsList = $this->groupViewRepository->GetList();
        /** @var GroupItemView[] $groups */
        $groups = $groupsList->Results();
        $groupsIndexed = [];
        foreach ($groups as $group) {
            $groupsIndexed[$group->Name()] = $group->Id();
        }

        $importFile = $this->page->GetImportFile();
        $csv = new UserImportCsv($importFile, $attributesIndexed);

        $importCount = 0;
        $messages = [];

        $rows = $csv->GetRows();

        if (count($rows) == 0) {
            $this->page->SetImportResult(new CsvImportResult(0, [], 'Empty file or missing header row'));
            return;
        }

        for ($i = 0; $i < count($rows); $i++) {
            $shouldUpdate = $this->page->GetUpdateOnImport();

            $row = $rows[$i];
            try {
                $emailValidator = new EmailValidator($row->email);
                $uniqueEmailValidator = new UniqueEmailValidator($this->userRepository, $row->email);
                $uniqueUsernameValidator = new UniqueUserNameValidator($this->userRepository, $row->username);

                $emailValidator->Validate();
                if (!$emailValidator->IsValid()) {
                    $evMsgs = $emailValidator->Messages();
                    $messages[] = $evMsgs[0] . " ({$row->email})";
                    continue;
                }

                if (!$shouldUpdate) {
                    $uniqueEmailValidator->Validate();
                    $uniqueUsernameValidator->Validate();

                    if (!$uniqueEmailValidator->IsValid()) {
                        $uevMsgs = $uniqueEmailValidator->Messages();
                        $messages[] = $uevMsgs[0] . " ({$row->email})";
                        continue;
                    }
                    if (!$uniqueUsernameValidator->IsValid()) {
                        $uuvMsgs = $uniqueUsernameValidator->Messages();
                        $messages[] = $uuvMsgs[0] . " ({$row->username})";
                        continue;
                    }
                }

                $timezone = empty($row->timezone) ? Configuration::Instance()->GetKey(ConfigKeys::DEFAULT_TIMEZONE) : $row->timezone;
                $password = empty($row->password) ? 'password' : $row->password;
                $language = empty($row->language) ? 'en_us' : $row->language;
                $status = empty($row->status) ? AccountStatus::ACTIVE : $this->DetermineStatus($row->status);

                $user = null;
                if ($shouldUpdate) {
                    $user = $this->manageUsersService->LoadUser($row->email);
                    if ($user->Id() == null) {
                        $shouldUpdate = false;
                    } else {
                        $user->ChangeName($row->firstName, $row->lastName);
                        if ($row->password !== 'password') {
                            $password = $this->passwordEncryption->EncryptPassword($row->password);
                            $user->ChangePassword($password->EncryptedPassword(), $password->Salt());
                        }
                        $user->ChangeTimezone($timezone);
                        $user->ChangeAttributes($row->phone, $row->organization, $row->position);
                        if ($status == AccountStatus::ACTIVE) {
                            $user->Activate();
                        } else {
                            $user->Deactivate();
                        }
                    }
                }
                if (!$shouldUpdate) {
                    $user = $this->manageUsersService->AddUser(
                        $row->username,
                        $row->email,
                        $row->firstName,
                        $row->lastName,
                        $password,
                        $timezone,
                        $language,
                        Configuration::Instance()->GetKey(ConfigKeys::DEFAULT_HOMEPAGE),
                        [UserAttribute::Phone => $row->phone, UserAttribute::Organization => $row->organization, UserAttribute::Position => $row->position],
                        SubmittedAttributeValues::none()
                    );
                }

                $userGroups = [];
                foreach ($row->groups as $groupName) {
                    if (array_key_exists($groupName, $groupsIndexed)) {
                        Log::Debug('Importing user %s with group %s', $row->username, $groupName);
                        $userGroups[] = new UserGroup($groupsIndexed[$groupName], $groupName);
                    }
                }

                if ($user !== null) {
                    if (count($userGroups) > 0) {
                        $user->ChangeGroups($userGroups);
                    }

                    if ($row->credits != null) {
                        $user->ChangeCurrentCredits($row->credits);
                    }

                    if ($row->color != null) {
                        if ($this->IsValidReservationColor($row->color)) {
                            $user->ChangePreference(UserPreferences::RESERVATION_COLOR, $row->color);
                        } else {
                            Log::Error('Ignoring invalid reservation color during user import. Username=%s', $row->username);
                        }
                    }

                    $submitted = [];
                    foreach ($row->attributes as $label => $value) {
                        if ($value === '') {
                            continue;
                        }
                        if (array_key_exists($label, $attributesIndexed)) {
                            $attribute = $attributesIndexed[$label];
                            $reason = AttributeCheck::checkValue(definition: $attribute->Definition(), value: $value);
                            if ($reason !== null) {
                                $messages[] = sprintf('Invalid value for %s in row %d', htmlspecialchars(string: $attribute->Label(), flags: ENT_QUOTES, double_encode: false), $row->rowNumber);
                                continue;
                            }
                            $submitted[$attribute->Id()] = $value;
                        }
                    }
                    $user->ChangeAttributeValues(values: $this->attributeService->ApplyEdit(
                        category: CustomAttributeCategory::USER,
                        // A new user also has the default groups, which UserRepository::Add adds.
                        subject: $shouldUpdate
                            ? $user->AttributeSubject()
                            : $this->attributeService->NewUserSubject(groupIds: UserGroup::Ids(groups: $user->Groups())),
                        access: AccessContext::admin(),
                        stored: $user->AttributeValues(),
                        submitted: SubmittedAttributeValues::fromArray(values: $submitted),
                    ));

                    if (count($userGroups) > 0 || count($row->attributes) > 0 || $shouldUpdate) {
                        $this->userRepository->Update($user);
                    }
                }

                $importCount++;
            } catch (Exception $ex) {
                Log::Error('Error importing users. %s', $ex);
            }
        }

        $this->page->SetImportResult(new CsvImportResult($importCount, $csv->GetSkippedRowNumbers(), $messages));
    }

    public function InviteUsers()
    {
        $userSession = ServiceLocator::GetServer()->GetUserSession();
        if (!$userSession->IsAdmin) {
            // only application administrators may invite new accounts
            Log::Error('InviteUsers denied. UserId=%s is not an application administrator', $userSession->UserId);
            return;
        }

        $emailList = $this->page->GetInvitedEmails();
        if (!is_string($emailList)) {
            Log::Debug('Not inviting users, no email list was submitted');

            return;
        }

        $emails = preg_split(
            pattern: '/[,;\s\n]+/',
            subject: $emailList,
            flags: PREG_SPLIT_NO_EMPTY,
        );
        foreach ($emails as $email) {
            ServiceLocator::GetEmailService()->Send(new InviteUserEmail(trim($email), ServiceLocator::GetServer()->GetUserSession()));
        }
    }

    public function DeleteMultipleUsers()
    {
        $ids = $this->page->GetDeletedUserIds();
        Log::Debug('User multiple delete. Ids=%s', implode(',', $ids));
        foreach ($ids as $id) {
            $this->manageUsersService->DeleteUser($id);
        }
    }

    public function Impersonate(): void
    {
        // Starting an impersonation changes state, so only a POST may do it.
        if (!$this->page->IsPostBack()) {
            Log::Error('Impersonate denied. Request is not a POST.');
            return;
        }

        $targetUser = $this->userRepository->LoadById(userId: (int) $this->page->GetUserId());
        if ($this->impersonationService->StartImpersonation(targetUser: $targetUser)) {
            $this->page->SetJsonResponse(objectToSerialize: ['success' => true]);
        }
    }

    private function ShowTemplateCSV()
    {
        $attributes = $this->attributeService->GetByCategory(CustomAttributeCategory::USER);
        $importAttributes = [];
        foreach ($attributes as $attribute) {
            if (!$attribute->LimitedToEntities()) {
                $importAttributes[] = $attribute;
            }
        }
        $this->page->ShowTemplateCSV($importAttributes);
    }

    private function DetermineStatus($status)
    {
        if ($status == AccountStatus::INACTIVE || strtolower($status) == 'inactive') {
            return AccountStatus::INACTIVE;
        }

        return AccountStatus::ACTIVE;
    }

    private function IsValidReservationColor($color): bool
    {
        return is_string($color) && ($color === '' || preg_match('/^#[0-9a-fA-F]{6}\z/', $color) === 1);
    }

    public function ShowUpdate()
    {
        $userId = $this->page->GetUserId();
        $user = $this->userRepository->LoadById($userId);
        $this->page->ShowUserUpdate(user: $user, attributes: CustomAttribute::VisibleValues(
            attributes: $this->attributeService->GetByCategory(CustomAttributeCategory::USER),
            subject: $user->AttributeSubject(),
            viewer: (new AttributeViewerAccess())->forUser(viewer: ServiceLocator::GetServer()->GetUserSession(), userId: (int) $userId),
            values: $user->AttributeValues(),
        ));
    }
}
