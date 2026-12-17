<?php

require_once(ROOT_DIR . 'config/timezones.php');
require_once(ROOT_DIR . 'Pages/IPageable.php');
require_once(ROOT_DIR . 'Pages/Admin/AdminPage.php');
require_once(ROOT_DIR . 'Pages/Ajax/AutoCompletePage.php');
require_once(ROOT_DIR . 'Presenters/Admin/ManageUsersPresenter.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');

use LibreBooking\Domain\Attribute\SubmittedAttributeValues;

interface IManageUsersPage extends IPageable, IActionPage
{
    /**
     * @param UserItemView[] $users
     * @return void
     */
    public function BindUsers($users);

    public function GetUserId(): ?int;

    /**
     * @param BookableResource[] $resources
     * @return void
     */
    public function BindResources($resources);

    /**
     * @param mixed $objectToSerialize
     * @return void
     */
    public function SetJsonResponse($objectToSerialize);

    /**
     * @return string[]|null resource ids with permission type (e.g. "1_0" for full, "2_1" for view)
     */
    public function GetAllowedResourceIds();

    /**
     * @return string
     */
    public function GetPassword();

    /**
     * @return string|null
     */
    public function GetEmail();

    /**
     * @return string|null
     */
    public function GetUserName();

    /**
     * @return string|null
     */
    public function GetFirstName();

    /**
     * @return string|null
     */
    public function GetLastName();

    /**
     * @return string|null
     */
    public function GetTimezone();

    /**
     * @return string|null
     */
    public function GetPhone();

    /**
     * @return string|null
     */
    public function GetPosition();

    /**
     * @return string|null
     */
    public function GetOrganization();

    /**
     * @return string|null
     */
    public function GetLanguage();

    /**
     * @param CustomAttribute[] $attributeList
     * @param array<int, array<int, array{definition: CustomAttribute, value: ?string}>> $attributesByUser
     *        the values each listed user shows the viewer, by user id, then attribute id
     */
    public function BindAttributeList($attributeList, array $attributesByUser);

    /**
     * The posted attribute values by attribute id.
     */
    public function GetAttributeValues(): SubmittedAttributeValues;

    /**
     * @return AccountStatus|int
     */
    public function GetFilterStatusId();

    public function GetUserGroup(): ?int;

    /**
     * @param GroupItemView[] $groups
     */
    public function BindGroups($groups);

    /**
     * @return string|null
     */
    public function GetReservationColor();

    /**
     * @return string|array|null
     */
    public function GetValue();

    /**
     * @return string|null
     */
    public function GetName();

    /**
     * @param CustomAttribute[] $attributes
     */
    public function ShowTemplateCSV($attributes);

    /**
     * @return UploadedFile
     */
    public function GetImportFile();

    /**
     * @param CsvImportResult $importResult
     */
    public function SetImportResult($importResult);

    /**
     * @return string|null
     */
    public function GetInvitedEmails();

    public function ShowExportCsv();

    public function BindStatusDescriptions();

    /**
     * @return int[]
     */
    public function GetDeletedUserIds(): array;

    /**
     * @return bool
     */
    public function SendEmailNotification();

    /**
     * @return bool
     */
    public function GetUpdateOnImport();

    /**
     * @param User $user
     * @param array<int, array{definition: CustomAttribute, value: ?string}> $attributes the visible attributes with their values
     */
    public function ShowUserUpdate(User $user, $attributes);
}

class ManageUsersPage extends ActionPage implements IManageUsersPage
{
    /**
     * @var \ManageUsersPresenter
     */
    protected $_presenter;

    /**
     * @var \PageablePage
     */
    protected $pageable;

    public function __construct()
    {
        $serviceFactory = new ManageUsersServiceFactory();

        parent::__construct('ManageUsers', 1);
        $groupRepository = new GroupRepository();
        $this->_presenter = new ManageUsersPresenter(
            $this,
            new UserRepository(),
            new ResourceRepository(),
            new PasswordEncryption(),
            $serviceFactory->CreateAdmin(),
            new AttributeService(new AttributeRepository()),
            $groupRepository,
            $groupRepository
        );

        $this->pageable = new PageablePage($this);
    }

    public function ProcessPageLoad()
    {
        $this->_presenter->PageLoad();

        $config = Configuration::Instance();

        $this->Set('Timezone', $config->GetDefaultTimezone());
        $this->Set('Timezones', $GLOBALS['APP_TIMEZONES']);
        $this->Set('Languages', $GLOBALS['APP_TIMEZONES']);
        $this->Set('ManageGroupsUrl', Pages::MANAGE_GROUPS);
        $this->Set('ManageReservationsUrl', Pages::MANAGE_RESERVATIONS);
        $this->Set(var: 'DashboardUrl', value: $this->path . Pages::DEFAULT_LOGIN);
        $this->Set('FilterStatusId', $this->GetFilterStatusId());
        $this->Set('PerUserColors', $config->GetKey(ConfigKeys::SCHEDULE_USE_PER_USER_COLORS, new BooleanConverter()));
        $this->Set('CreditsEnabled', $config->GetKey(ConfigKeys::CREDITS_ENABLED, new BooleanConverter()));
        $this->Set(
            var: 'ImpersonateEnabled',
            value: $config->GetKey(configDef: ConfigKeys::ADMIN_IMPERSONATION_ENABLED, converter: new BooleanConverter())
        );
        $isApplicationAdmin = $this->server->GetUserSession()->IsAdmin;
        $this->Set('CanDeleteUsers', $isApplicationAdmin);
        $this->Set('CanChangePasswords', $isApplicationAdmin);
        $this->Set('CanEditUsers', $isApplicationAdmin);
        $this->Set('CanCreateUsers', $isApplicationAdmin);
        $this->Set('CanExportUsers', $isApplicationAdmin);
        $this->Set('CanChangeUserStatus', $isApplicationAdmin);
        $this->Set('CanChangeCredits', $isApplicationAdmin);
        $this->Set('CanChangeColors', $isApplicationAdmin);
        $this->Set('CanChangePermissions', $isApplicationAdmin);
        $this->Set('CanChangeAttributes', $isApplicationAdmin);
        $this->Set(var: 'CanImpersonateUsers', value: $isApplicationAdmin);
        $url = $this->server->GetUrl();
        $exportUrl = BookedStringHelper::Contains($url, '?') ? $url . '&dr=export' : $this->server->GetRequestUri() . '?dr=export';
        $this->Set('ExportUrl', $exportUrl);

        $this->RenderTemplate();
    }

    public function BindStatusDescriptions()
    {
        $resources = Resources::GetInstance();
        $this->Set(
            'statusDescriptions',
            [AccountStatus::ALL => $resources->GetString('All'), AccountStatus::ACTIVE => $resources->GetString('Active'), AccountStatus::AWAITING_ACTIVATION => $resources->GetString('Pending'), AccountStatus::INACTIVE => $resources->GetString('Inactive')]
        );
    }

    protected function RenderTemplate()
    {
        $this->Display('Admin/Users/manage_users.tpl');
    }

    public function BindPageInfo(PageInfo $pageInfo)
    {
        $this->pageable->BindPageInfo($pageInfo);
    }

    public function GetPageNumber()
    {
        return $this->pageable->GetPageNumber();
    }

    public function GetPageSize(): int
    {
        return $this->pageable->GetPageSize();
    }

    public function BindUsers($users)
    {
        $this->Set('users', $users);
    }

    public function ProcessAction()
    {
        $this->_presenter->ProcessAction();
    }

    public function ProcessDataRequest($dataRequest)
    {
        $this->_presenter->ProcessDataRequest($dataRequest);
    }

    public function GetUserId(): ?int
    {
        $id = $this->GetQuerystringInt(key: QueryStringKeys::USER_ID);
        if (empty($id)) {
            $id = $this->GetFormInt(key: FormKeys::PK);
        }

        return $id;
    }

    /**
     * @param BookableResource[] $resources
     * @return void
     */
    public function BindResources($resources)
    {
        $this->Set('resources', $resources);
    }

    /**
     * @return string[]|null resource ids with permission type (e.g. "1_0" for full, "2_1" for view)
     */
    public function GetAllowedResourceIds(): ?array
    {
        if ($this->GetForm(var: FormKeys::RESOURCE_ID) === null) {
            return null;
        }

        return $this->GetFormStringList(key: FormKeys::RESOURCE_ID);
    }

    /**
     * @return string
     */
    public function GetPassword()
    {
        $password = $this->GetRawForm(FormKeys::PASSWORD);

        return is_string($password) ? $password : '';
    }

    /**
     * @param mixed $objectToSerialize
     * @return void
     */
    public function SetJsonResponse($objectToSerialize)
    {
        parent::SetJson($objectToSerialize);
    }

    public function GetEmail(): ?string
    {
        return $this->GetFormString(key: FormKeys::EMAIL);
    }

    public function GetUserName(): ?string
    {
        return $this->GetFormString(key: FormKeys::USERNAME);
    }

    public function GetFirstName(): ?string
    {
        return $this->GetFormString(key: FormKeys::FIRST_NAME);
    }

    public function GetLastName(): ?string
    {
        return $this->GetFormString(key: FormKeys::LAST_NAME);
    }

    public function GetTimezone(): ?string
    {
        return $this->GetFormString(key: FormKeys::TIMEZONE);
    }

    public function GetPhone(): ?string
    {
        return $this->GetFormString(key: FormKeys::PHONE);
    }

    public function GetPosition(): ?string
    {
        return $this->GetFormString(key: FormKeys::POSITION);
    }

    public function GetOrganization(): ?string
    {
        return $this->GetFormString(key: FormKeys::ORGANIZATION);
    }

    public function GetLanguage(): ?string
    {
        return $this->GetFormString(key: FormKeys::LANGUAGE);
    }

    public function BindAttributeList($attributeList, array $attributesByUser)
    {
        $this->Set('AttributeList', $attributeList);
        $this->Set('AttributesByUser', $attributesByUser);
    }

    public function GetAttributeValues(): SubmittedAttributeValues
    {
        return AttributeFormParser::GetAttributeValues(posted: $this->GetForm(FormKeys::ATTRIBUTE_PREFIX));
    }

    public function GetFilterStatusId()
    {
        $statusId = $this->GetQuerystring(QueryStringKeys::ACCOUNT_STATUS);
        return empty($statusId) ? AccountStatus::ALL : $statusId;
    }

    public function GetUserGroup(): ?int
    {
        return $this->GetFormInt(key: FormKeys::GROUP_ID);
    }

    public function BindGroups($groups)
    {
        $gs = [];
        foreach ($groups as $g) {
            $gs[$g->Id()] = $g;
        }
        $this->Set('Groups', $gs);
    }

    public function GetReservationColor(): ?string
    {
        return $this->GetFormString(key: FormKeys::RESERVATION_COLOR);
    }

    public function GetValue()
    {
        return $this->GetForm(FormKeys::VALUE);
    }

    public function GetName(): ?string
    {
        return $this->GetFormString(key: FormKeys::NAME);
    }


    public function ShowTemplateCSV($attributes)
    {
        $this->Set('attributes', $attributes);
        $this->DisplayCsv('Admin/Users/import_user_template_csv.tpl', 'users.csv');
    }

    public function GetImportFile()
    {
        return $this->server->GetFile(FormKeys::USER_IMPORT_FILE);
    }

    public function SetImportResult($importResult)
    {
        $this->SetJsonResponse($importResult);
    }

    public function GetInvitedEmails(): ?string
    {
        return $this->GetFormString(key: FormKeys::INVITED_EMAILS);
    }

    public function ShowExportCsv()
    {
        $this->DisplayCsv('Admin/Users/users_csv.tpl', 'users.csv');
    }

    public function GetDeletedUserIds(): array
    {
        return $this->GetFormIntList(key: FormKeys::USER_ID);
    }

    public function SendEmailNotification()
    {
        return $this->GetCheckbox(FormKeys::SEND_AS_EMAIL);
    }

    public function GetUpdateOnImport()
    {
        return $this->GetCheckbox(FormKeys::UPDATE_ON_IMPORT);
    }

    public function ShowUserUpdate(User $user, $attributes)
    {
        $this->Set('Timezones', $GLOBALS['APP_TIMEZONES']);
        $this->Set('Languages', $GLOBALS['APP_TIMEZONES']);
        $this->Set('User', $user);
        $this->Set('Attributes', $attributes);
        $this->Display('Admin/Users/user-update.tpl');
    }
}
