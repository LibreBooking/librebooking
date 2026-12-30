<?php

require_once(ROOT_DIR . 'Pages/Admin/AdminPage.php');
require_once(ROOT_DIR . 'Pages/IPageable.php');
require_once(ROOT_DIR . 'Pages/Ajax/AutoCompletePage.php');
require_once(ROOT_DIR . 'Presenters/Admin/ManageSchedulesPresenter.php');
require_once(ROOT_DIR . 'Domain/Access/ScheduleRepository.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');

use LibreBooking\Domain\Attribute\SubmittedAttributeValues;

interface IUpdateResourcePage
{
    public function GetResourceId(): ?int;

    public function GetScheduleId(): ?int;

    /**
     * @return string|null
     */
    public function GetResourceName();

    /**
     * @return UploadedFile
     */
    public function GetUploadedImage();

    /**
     * @return string|null
     */
    public function GetLocation();

    /**
     * @return string|null
     */
    public function GetContact();

    /**
     * @return string|null
     */
    public function GetDescription();

    /**
     * @return string|null
     */
    public function GetNotes();

    /**
     * @return string|null
     */
    public function GetMinimumDuration();

    /**
     * @return string|null
     */
    public function GetMaximumDuration();

    /**
     * @return string|null
     */
    public function GetBufferTime();

    public function GetAllowMultiday(): bool;

    /**
     * @return int|null 1 for yes, 0 for no, -1 to leave unchanged
     */
    public function GetBulkAllowMultiday(): ?int;

    public function GetRequiresApproval(): bool;

    /**
     * @return int|null 1 for yes, 0 for no, -1 to leave unchanged
     */
    public function GetBulkRequiresApproval(): ?int;

    public function GetAutoAssign(): bool;

    /**
     * @return int|null 1 for yes, 0 for no, -1 to leave unchanged
     */
    public function GetBulkAutoAssign(): ?int;

    /**
     * @return string|null
     */
    public function GetAutoAssignClear();

    /**
     * @return string|null
     */
    public function GetAllowSubscriptions();

    /**
     * @return string|null
     */
    public function GetStartNoticeMinutesAdd();

    /**
     * @return string|null
     */
    public function GetStartNoticeMinutesUpdate();

    /**
     * @return string|null
     */
    public function GetStartNoticeMinutesDelete();

    /**
     * @return string|null
     */
    public function GetEndNoticeMinutes();

    public function GetMaxParticipants(): ?int;

    public function GetAdminGroupId(): ?int;

    public function GetSortOrder(): ?int;

    public function GetResourceTypeId(): ?int;

    /**
     * @return bool
     */
    public function GetAllowConcurrentReservations();

    /**
     * @return int
     */
    public function GetMaxConcurrentReservations();
}

interface IManageResourcesPage extends IUpdateResourcePage, IActionPage, IPageable
{
    /**
     * @param BookableResource[] $resources
     */
    public function BindResources($resources);

    /**
     * @param array $schedules array of (id, schedule name)
     */
    public function BindSchedules($schedules);

    /**
     * @param Schedule[] $schedules
     */
    public function AllSchedules($schedules);

    /**
     * @param $adminGroups GroupItemView[]|array
     * @return void
     */
    public function BindAdminGroups($adminGroups);

    /**
     * @param $attributeList CustomAttribute[]
     */
    /**
     * @param CustomAttribute[] $attributeList
     * @param array<int, CustomAttribute[]> $attributesByResource the attributes that apply to each listed resource, by resource id
     */
    public function BindAttributeList($attributeList, array $attributesByResource);

    /**
     * The posted attribute values by attribute id.
     */
    public function GetAttributeValues(): SubmittedAttributeValues;

    /**
     * @param $resources AdminResourceJson[]
     */
    public function SetResourcesJson($resources);

    /**
     * @param $response mixed
     */
    public function SetJsonResponse($response);

    /**
     * @param $resourceTypes ResourceType[]
     */
    public function BindResourceTypes($resourceTypes);

    /**
     * @param $reasons ResourceStatusReason[]
     */
    public function BindResourceStatusReasons($reasons);

    public function GetStatusId(): ?int;

    public function GetStatusReasonId(): ?int;

    /**
     * @return string|null
     */
    public function GetNewStatusReason();

    /**
     * @param LBAttribute[] $attributeFilters
     * @param LBAttribute[] $bulkEditAttributes the attributes the bulk edit offers
     */
    public function BindAttributeFilters($attributeFilters, array $bulkEditAttributes);

    /**
     * @return bool
     */
    public function FilterButtonPressed();

    /**
     * @param ResourceFilterValues $values
     */
    public function SetFilterValues($values);

    /**
     * @return ResourceFilterValues
     */
    public function GetFilterValues();

    /**
     * @return int[]
     */
    public function GetBulkUpdateResourceIds();

    /**
     * @return bool
     */
    public function GetMinimumDurationNone();

    /**
     * @return bool
     */
    public function GetMaximumDurationNone();

    /**
     * @return bool
     */
    public function GetBufferTimeNone();

    /**
     * @return bool
     */
    public function GetStartNoticeNoneAdd();

    /**
     * @return bool
     */
    public function GetStartNoticeNoneUpdate();

    /**
     * @return bool
     */
    public function GetStartNoticeNoneDelete();

    /**
     * @return bool
     */
    public function GetEndNoticeNone();

    public function GetPermissionUserId(): ?int;

    public function GetPermissionGroupId(): ?int;

    public function GetPermissionType(): ?int;

    /**
     * @return string|array|null
     */
    public function GetValue();

    /**
     * @return int|null the submitted value as an integer, or null when it is not one
     */
    public function GetIntValue(): ?int;

    /**
     * @return string|null
     */
    public function GetName();

    /**
     * @return string|null
     */
    public function GetAttributeId();

    /**
     * @param BookableResource $resource
     */
    public function BindUpdatedDuration($resource);

    /**
     * @param BookableResource $resource
     */
    public function BindUpdatedCapacity($resource);

    /**
     * @param BookableResource $resource
     */
    public function BindUpdatedAccess($resource);

    /**
     * @param BookableResource $resource
     * @param ResourceGroup[] $groupList
     */
    public function BindUpdatedResourceGroups($resource, $groupList);

    public function SetAttributeValueAsJson($attributeValue);

    /**
     * @param ResourceGroupTree $resourceGroups
     */
    public function BindResourceGroups(ResourceGroupTree $resourceGroups);

    /**
     * @return int[]
     */
    public function GetResourceGroupIds();

    /**
     * @return string|null
     */
    public function GetColor();

    /**
     * @return bool
     */
    public function GetEnableCheckin();

    public function GetBulkEnableCheckin(): ?int;

    public function GetAutoReleaseMinutes(): ?int;

    public function GetCredits(): ?float;

    public function GetPeakCredits(): ?float;

    public function BindUpdatedResourceCredits(BookableResource $resource);

    public function ShowQRCode($qrCodeImageUrl, $resourceName);

    /**
     * @return UploadedFile
     */
    public function GetImportFile();

    /**
     * @param CustomAttribute[] $attributes
     */
    public function ShowTemplateCSV($attributes);

    /**
     * @param CsvImportResult $importResult
     */
    public function SetImportResult($importResult);

    public function ShowExportCsv();

    /**
     * @return bool
     */
    public function GetMaxParticipantsUnlimited();

    /**
     * @return bool
     */
    public function GetUpdateOnImport();

    /**
     * @param BookableResource $resource
     */
    public function BindResourceImages(BookableResource $resource);

    /**
     * @return string|null
     */
    public function GetImageName();

    /**
     * @param GroupPermissionItemView[] $groups
     */
    public function BindGroupPermissions($groups);

    /**
     * @param UserPermissionItemView[]|PageableData $users
     */
    public function BindUserPermissions($users);

    /**
     * @param BookableResource $resource
     */
    public function DisplayPublicSettings($resource);

    /**
     * @return bool
     */
    public function GetAllowConcurrentReservations();

    public function GetBulkAllowConcurrentReservations(): ?int;

    /**
     * @return int
     */
    public function GetMaxConcurrentReservations();

    /**
     * @return bool
     */
    public function SendStatusChangeMessage();

    public function StatusChangeDays(): ?int;

    /**
     * @return string|null
     */
    public function GetStatusChangeMessage();
}

class ManageResourcesPage extends ActionPage implements IManageResourcesPage
{
    /**
     * @var ManageResourcesPresenter
     */
    protected $presenter;
    protected $pageablePage;

    public function __construct()
    {
        parent::__construct('ManageResources', 1);
        $this->presenter = new ManageResourcesPresenter(
            $this,
            new ResourceRepository(),
            new ScheduleRepository(),
            new ImageFactory(),
            new GroupRepository(),
            new AttributeService(new AttributeRepository()),
            new ReservationViewRepository()
        );

        /**
         * @todo(jlvillal): 2025-07-15: Convert this to `Page` for LibreBooking v4.0.0
         */
        $this->pageablePage = new PageablePage($this);
        $this->Set(
            'YesNoOptions',
            [
                '1' => Resources::GetInstance()->GetString('Yes'),
                '0' => Resources::GetInstance()->GetString('No')
            ]
        );
        $this->Set(
            'YesNoUnchangedOptions',
            [
                '-1' => Resources::GetInstance()->GetString('Unchanged'),
                '1' => Resources::GetInstance()->GetString('Yes'),
                '0' => Resources::GetInstance()->GetString('No')
            ]
        );

        $this->Set('CreditsEnabled', Configuration::Instance()->GetKey(ConfigKeys::CREDITS_ENABLED, new BooleanConverter()));
        $this->Set('IcsEnabled', Configuration::Instance()->GetKey(ConfigKeys::ICS_ENABLED, new BooleanConverter()));

        $url = $this->server->GetUrl();
        $exportUrl = BookedStringHelper::Contains($url, '?') ? $url . '&dr=export' : $this->server->GetRequestUri() . '?dr=export';
        $this->Set('ExportUrl', $exportUrl);

        // If the contact for a resource must be chosen from a list of registered users.
        $this->Set('ResourceContactIsUser', Configuration::Instance()->GetKey(ConfigKeys::RESOURCE_CONTACT_IS_USER, new BooleanConverter()));
    }

    public function ProcessPageLoad()
    {
        $this->presenter->PageLoad();

        $this->Display('Admin/Resources/manage_resources.tpl');
    }

    /**
     * @return int
     */
    public function GetPageNumber()
    {
        return $this->pageablePage->GetPageNumber();
    }

    /**
     * @return int
     */
    public function GetPageSize()
    {
        $pageSize = $this->pageablePage->GetPageSize();

        if ($pageSize > 10) {
            return 10;
        }
        return $pageSize;
    }

    /**
     * @param PageInfo $pageInfo
     * @return void
     */
    public function BindPageInfo(PageInfo $pageInfo)
    {
        $this->pageablePage->BindPageInfo($pageInfo);
    }

    public function BindResources($resources)
    {
        $this->Set('Resources', $resources);
    }

    public function BindSchedules($schedules)
    {
        $this->Set('Schedules', $schedules);
    }

    public function AllSchedules($schedules)
    {
        $this->Set('AllSchedules', $schedules);
    }

    public function ProcessAction()
    {
        $this->presenter->ProcessAction();
    }

    public function GetResourceId(): ?int
    {
        $id = $this->GetQuerystringInt(key: QueryStringKeys::RESOURCE_ID);
        if (empty($id)) {
            $id = $this->GetFormInt(key: FormKeys::PK);
        }

        return $id;
    }

    public function GetScheduleId(): ?int
    {
        return $this->GetFormInt(key: FormKeys::SCHEDULE_ID);
    }

    public function GetValue()
    {
        return $this->GetForm(FormKeys::VALUE);
    }

    public function GetIntValue(): ?int
    {
        return $this->GetFormInt(key: FormKeys::VALUE);
    }

    public function GetName(): ?string
    {
        return $this->GetFormString(key: FormKeys::NAME);
    }

    public function GetResourceName(): ?string
    {
        return $this->GetFormString(key: FormKeys::RESOURCE_NAME);
    }

    public function GetUploadedImage()
    {
        return $this->server->GetFile(FormKeys::RESOURCE_IMAGE);
    }

    public function GetLocation(): ?string
    {
        return $this->GetFormString(key: FormKeys::RESOURCE_LOCATION);
    }

    public function GetContact(): ?string
    {
        return $this->GetFormString(key: FormKeys::RESOURCE_CONTACT);
    }

    public function GetDescription(): ?string
    {
        return $this->GetFormString(key: FormKeys::RESOURCE_DESCRIPTION);
    }

    public function GetNotes(): ?string
    {
        return $this->GetFormString(key: FormKeys::RESOURCE_NOTES);
    }

    public function GetMinimumDuration(): ?string
    {
        return $this->GetFormString(key: FormKeys::MIN_DURATION);
    }

    public function GetMaximumDuration(): ?string
    {
        return $this->GetFormString(key: FormKeys::MAX_DURATION);
    }

    public function GetBufferTime(): ?string
    {
        return $this->GetFormString(key: FormKeys::BUFFER_TIME);
    }

    public function GetAllowMultiday(): bool
    {
        return $this->GetCheckbox(FormKeys::ALLOW_MULTIDAY);
    }

    public function GetRequiresApproval(): bool
    {
        return $this->GetCheckbox(FormKeys::REQUIRES_APPROVAL);
    }

    public function GetAutoAssign(): bool
    {
        return $this->GetCheckbox(FormKeys::AUTO_ASSIGN);
    }

    public function GetAutoAssignClear(): ?string
    {
        return $this->GetFormString(key: FormKeys::AUTO_ASSIGN_CLEAR);
    }

    public function GetStartNoticeMinutesAdd(): ?string
    {
        return $this->GetFormString(key: FormKeys::MIN_NOTICE_ADD);
    }

    public function GetStartNoticeMinutesUpdate(): ?string
    {
        return $this->GetFormString(key: FormKeys::MIN_NOTICE_UPDATE);
    }

    public function GetStartNoticeMinutesDelete(): ?string
    {
        return $this->GetFormString(key: FormKeys::MIN_NOTICE_DELETE);
    }

    public function GetEndNoticeMinutes(): ?string
    {
        return $this->GetFormString(key: FormKeys::MAX_NOTICE);
    }

    public function GetMaxParticipants(): ?int
    {
        return $this->GetFormInt(key: FormKeys::MAX_PARTICIPANTS);
    }

    public function GetAdminGroupId(): ?int
    {
        return $this->GetFormInt(key: FormKeys::RESOURCE_ADMIN_GROUP_ID);
    }

    /**
     * @param $adminGroups GroupItemView[]|array
     * @return void
     */
    public function BindAdminGroups($adminGroups)
    {
        $this->Set('AdminGroups', $adminGroups);
        $groupLookup = [];
        foreach ($adminGroups as $group) {
            $groupLookup[$group->Id] = $group;
        }
        $this->Set('GroupLookup', $groupLookup);
    }

    public function ProcessDataRequest($dataRequest)
    {
        $this->presenter->ProcessDataRequest($dataRequest);
    }

    /**
     * @param $attributeList CustomAttribute[]
     */
    public function BindAttributeList($attributeList, array $attributesByResource)
    {
        $this->Set('AttributeList', $attributeList);
        $this->Set('AttributesByResource', $attributesByResource);
    }

    public function GetAttributeValues(): SubmittedAttributeValues
    {
        return AttributeFormParser::GetAttributeValues(posted: $this->GetForm(FormKeys::ATTRIBUTE_PREFIX));
    }

    public function GetSortOrder(): ?int
    {
        return $this->GetFormInt(key: FormKeys::RESOURCE_SORT_ORDER);
    }

    /**
     * @param $resources AdminResourceJson[]
     */
    public function SetResourcesJson($resources)
    {
        $this->SetJson($resources);
    }

    public function SetJsonResponse($response)
    {
        parent::SetJson($response);
    }

    /**
     * @param $resourceTypes ResourceType[]
     */
    public function BindResourceTypes($resourceTypes)
    {
        $this->Set('ResourceTypes', $resourceTypes);
    }

    public function GetResourceTypeId(): ?int
    {
        return $this->GetFormInt(key: FormKeys::RESOURCE_TYPE_ID);
    }

    /**
     * @param $reasons ResourceStatusReason[]
     */
    public function BindResourceStatusReasons($reasons)
    {
        $this->Set('StatusReasons', $reasons);
    }

    public function GetStatusId(): ?int
    {
        return $this->GetFormInt(key: FormKeys::RESOURCE_STATUS_ID);
    }

    public function GetStatusReasonId(): ?int
    {
        return $this->GetFormInt(key: FormKeys::RESOURCE_STATUS_REASON_ID);
    }

    public function GetNewStatusReason(): ?string
    {
        return $this->GetFormString(key: FormKeys::RESOURCE_STATUS_REASON);
    }

    public function FilterButtonPressed()
    {
        return count($_GET) > 0;
    }

    public function SetFilterValues($values)
    {
        $this->Set('ResourceNameFilter', $values->ResourceNameFilter);
        $this->Set('ScheduleIdFilter', $values->ScheduleIdFilter);
        $this->Set('ResourceTypeFilter', $values->ResourceTypeFilter);
        $this->Set('ResourceStatusFilterId', $values->ResourceStatusFilterId == '' ? '' : intval($values->ResourceStatusFilterId));
        $this->Set('ResourceStatusReasonFilterId', $values->ResourceStatusReasonFilterId == '' ? '' : intval($values->ResourceStatusReasonFilterId));
        $this->Set('CapacityFilter', $values->CapacityFilter);
        $this->Set('RequiresApprovalFilter', $values->RequiresApprovalFilter);
        $this->Set('AutoPermissionFilter', $values->AutoPermissionFilter);
        $this->Set('AllowMultiDayFilter', $values->AllowMultiDayFilter);
    }

    public function GetFilterValues()
    {
        $filterValues = new ResourceFilterValues();

        $filterValues->ResourceNameFilter = $this->GetQuerystring(FormKeys::RESOURCE_NAME);
        $filterValues->ScheduleIdFilter = $this->GetQuerystring(FormKeys::SCHEDULE_ID);
        $filterValues->ResourceTypeFilter = $this->GetQuerystring(FormKeys::RESOURCE_TYPE_ID);
        $filterValues->ResourceStatusFilterId = $this->GetQuerystring(FormKeys::RESOURCE_STATUS_ID);
        $filterValues->ResourceStatusReasonFilterId = $this->GetQuerystring(FormKeys::RESOURCE_STATUS_REASON_ID);
        $filterValues->CapacityFilter = $this->GetQuerystring(FormKeys::MAX_PARTICIPANTS);
        $filterValues->RequiresApprovalFilter = $this->GetQuerystring(FormKeys::REQUIRES_APPROVAL);
        $filterValues->AutoPermissionFilter = $this->GetQuerystring(FormKeys::AUTO_ASSIGN);
        $filterValues->AllowMultiDayFilter = $this->GetQuerystring(FormKeys::ALLOW_MULTIDAY);
        $filterValues->SetAttributes(AttributeFormParser::GetAttributes($this->GetQuerystring(FormKeys::ATTRIBUTE_PREFIX)));

        return $filterValues;
    }

    public function BindAttributeFilters($attributeFilters, array $bulkEditAttributes)
    {
        $this->Set('AttributeFilters', $attributeFilters);
        $this->Set('BulkEditAttributes', $bulkEditAttributes);
    }

    /**
     * @return int[]
     */
    public function GetBulkUpdateResourceIds(): array
    {
        return $this->GetFormIntList(key: FormKeys::RESOURCE_ID);
    }

    public function GetAllowSubscriptions(): ?string
    {
        return $this->GetFormString(key: FormKeys::ALLOW_CALENDAR_SUBSCRIPTIONS);
    }

    public function GetMinimumDurationNone()
    {
        return $this->GetCheckbox(FormKeys::MIN_DURATION_NONE);
    }

    public function GetMaximumDurationNone()
    {
        return $this->GetCheckbox(FormKeys::MAX_DURATION_NONE);
    }

    public function GetBufferTimeNone()
    {
        return $this->GetCheckbox(FormKeys::BUFFER_TIME_NONE);
    }

    public function GetStartNoticeNoneAdd()
    {
        return $this->GetCheckbox(FormKeys::MIN_NOTICE_NONE_ADD);
    }

    public function GetStartNoticeNoneUpdate()
    {
        return $this->GetCheckbox(FormKeys::MIN_NOTICE_NONE_UPDATE);
    }

    public function GetStartNoticeNoneDelete()
    {
        return $this->GetCheckbox(FormKeys::MIN_NOTICE_NONE_UPDATE);
    }

    public function GetEndNoticeNone()
    {
        return $this->GetCheckbox(FormKeys::MAX_NOTICE_NONE);
    }

    /**
     * @param BookableResource $resource
     */
    public function BindUpdatedDuration($resource)
    {
        $this->Set('resource', $resource);
        $this->Display('Admin/Resources/manage_resources_duration.tpl');
    }

    /**
     * @param BookableResource $resource
     */
    public function BindUpdatedCapacity($resource)
    {
        $this->Set('resource', $resource);
        $this->Display('Admin/Resources/manage_resources_capacity.tpl');
    }

    /**
     * @param BookableResource $resource
     */
    public function BindUpdatedAccess($resource)
    {
        $this->Set('resource', $resource);
        $this->Display('Admin/Resources/manage_resources_access.tpl');
    }

    /**
     * @param BookableResource $resource
     * @param ResourceGroup[] $groupList
     */
    public function BindUpdatedResourceGroups($resource, $groupList)
    {
        $this->Set('resource', $resource);
        $this->Set('ResourceGroupList', $groupList);
        $this->Display('Admin/Resources/manage_resources_groups.tpl');
    }

    public function GetAttributeId(): ?string
    {
        return $this->GetQuerystringString(key: QueryStringKeys::ATTRIBUTE_ID);
    }

    public function SetAttributeValueAsJson($attributeValue)
    {
        $this->SetJson($attributeValue);
    }

    public function GetPermissionUserId(): ?int
    {
        return $this->GetFormInt(key: FormKeys::USER_ID);
    }

    public function GetPermissionGroupId(): ?int
    {
        return $this->GetFormInt(key: FormKeys::GROUP_ID);
    }

    public function GetPermissionType(): ?int
    {
        return $this->GetFormInt(key: FormKeys::PERMISSION_TYPE);
    }

    /**
     * @param ResourceGroupTree $resourceGroups
     */
    public function BindResourceGroups(ResourceGroupTree $resourceGroups)
    {
        $this->SetScriptJson(var: 'ResourceGroups', value: $resourceGroups->GetGroups(false));
        $groupList = $resourceGroups->GetGroupList(false);
        $this->Set('ResourceGroupList', $groupList);
    }

    /**
     * @return int[]
     */
    public function GetResourceGroupIds(): array
    {
        return $this->GetFormIntList(key: FormKeys::GROUP_ID);
    }

    public function GetColor(): ?string
    {
        return $this->GetFormString(key: FormKeys::RESERVATION_COLOR);
    }

    public function GetEnableCheckin()
    {
        return $this->GetCheckbox(FormKeys::ENABLE_CHECK_IN);
    }

    public function GetBulkEnableCheckin(): ?int
    {
        return $this->GetFormInt(key: FormKeys::ENABLE_CHECK_IN);
    }

    public function GetAutoReleaseMinutes(): ?int
    {
        return $this->GetFormInt(key: FormKeys::AUTO_RELEASE_MINUTES);
    }

    public function GetCredits(): ?float
    {
        return $this->GetFormFloat(key: FormKeys::CREDITS);
    }

    public function GetPeakCredits(): ?float
    {
        return $this->GetFormFloat(key: FormKeys::PEAK_CREDITS);
    }

    public function BindUpdatedResourceCredits(BookableResource $resource)
    {
        $this->Set('resource', $resource);
        $this->Display('Admin/Resources/manage_resources_credits.tpl');
    }

    public function ShowQRCode($qrCodeImageUrl, $resourceName)
    {
        $this->Set('QRImageUrl', $qrCodeImageUrl);
        $this->Set('ResourceName', $resourceName);

        $this->Display('Admin/Resources/show_resource_qr.tpl');
    }

    public function GetBulkAllowMultiday(): ?int
    {
        return $this->GetFormInt(key: FormKeys::ALLOW_MULTIDAY);
    }

    public function GetBulkRequiresApproval(): ?int
    {
        return $this->GetFormInt(key: FormKeys::REQUIRES_APPROVAL);
    }

    public function GetBulkAutoAssign(): ?int
    {
        return $this->GetFormInt(key: FormKeys::AUTO_ASSIGN);
    }

    public function GetImportFile()
    {
        return $this->server->GetFile(FormKeys::RESOURCE_IMPORT_FILE);
    }

    public function ShowTemplateCSV($attributes)
    {
        $this->Set('attributes', $attributes);
        $this->DisplayCsv('Admin/Resources/import_resource_template_csv.tpl', 'resources.csv');
    }

    public function SetImportResult($importResult)
    {
        $this->SetJsonResponse($importResult);
    }

    public function ShowExportCsv()
    {
        $this->DisplayCsv('Admin/Resources/resources_csv.tpl', 'resources.csv');
    }

    public function GetMaxParticipantsUnlimited()
    {
        return $this->GetCheckbox(FormKeys::MAX_PARTICIPANTS_UNLIMITED);
    }

    public function GetUpdateOnImport()
    {
        return $this->GetCheckbox(FormKeys::UPDATE_ON_IMPORT);
    }

    public function BindResourceImages(BookableResource $resource)
    {
        $response = ['image' => null, 'images' => []];
        $template = $this->smarty->createTemplate('string:');

        if ($resource->HasImage()) {
            $response = ['image' => $this->smarty->GetResourceImage(['image' => $resource->GetImage()], $template), 'images' => []];
        }
        foreach ($resource->GetImages() as $image) {
            $response['images'][] = $this->smarty->GetResourceImage(['image' => $image], $template);
        }
        $this->SetJsonResponse($response);
    }

    public function GetImageName(): ?string
    {
        return $this->GetFormString(key: FormKeys::RESOURCE_IMAGE);
    }

    public function BindGroupPermissions($groups)
    {
        $this->Set('Groups', $groups);
        $this->Display('Admin/Resources/manage_resources_group_permissions.tpl');
    }

    public function BindUserPermissions($users)
    {
        $this->Set('Users', $users);
        $this->Display('Admin/Resources/manage_resources_user_permissions.tpl');
    }

    public function DisplayPublicSettings($resource)
    {
        $this->Set('resource', $resource);
        $this->Display('Admin/Resources/manage_resources_public.tpl');
    }

    public function GetAllowConcurrentReservations()
    {
        return $this->GetCheckbox(FormKeys::ALLOW_CONCURRENT_RESERVATIONS);
    }

    public function GetMaxConcurrentReservations()
    {
        $val = $this->GetForm(FormKeys::MAX_CONCURRENT_RESERVATIONS);
        return intval($val);
    }

    public function GetBulkAllowConcurrentReservations(): ?int
    {
        return $this->GetFormInt(key: FormKeys::ALLOW_CONCURRENT_RESERVATIONS);
    }

    public function SendStatusChangeMessage()
    {
        return $this->GetCheckbox(FormKeys::SEND_AS_EMAIL);
    }

    public function StatusChangeDays(): ?int
    {
        return $this->GetFormInt(key: FormKeys::DAY);
    }

    public function GetStatusChangeMessage(): ?string
    {
        return $this->GetFormString(key: FormKeys::EMAIL_CONTENTS);
    }
}

class ResourceFilterValues
{
    public $ResourceNameFilter;
    public $ScheduleIdFilter;
    public $ResourceTypeFilter;
    public $ResourceStatusFilterId;
    public $ResourceStatusReasonFilterId;
    public $CapacityFilter;
    public $RequiresApprovalFilter;
    public $AutoPermissionFilter;
    public $AllowMultiDayFilter;
    public $Attributes = [];

    /**
     * @param AttributeFormElement[] $attributeFormElements
     */
    public function SetAttributes($attributeFormElements)
    {
        foreach ($attributeFormElements as $e) {
            $this->SetAttributeValue($e->Id, $e->Value);
        }
    }

    public function SetAttributeValue($id, $value)
    {
        $this->Attributes[$id] = $value;
    }

    public function GetAttributeValue($id)
    {
        if (array_key_exists($id, $this->Attributes)) {
            return $this->Attributes[$id];
        }

        return null;
    }

    /**
     * @param CustomAttribute[] $customAttributes
     * @return ISqlFilter
     */
    public function AsFilter($customAttributes)
    {
        $filter = new SqlFilterNull();
        if (!empty($this->ResourceNameFilter)) {
            $filter->_And(new SqlFilterLike(
                new SqlFilterColumn(
                    TableNames::RESOURCES_ALIAS,
                    ColumnNames::RESOURCE_NAME
                ),
                $this->ResourceNameFilter
            ));
        }
        if (!empty($this->ScheduleIdFilter)) {
            $filter->_And(new SqlFilterEquals(new SqlFilterColumn(
                TableNames::RESOURCES_ALIAS,
                ColumnNames::SCHEDULE_ID
            ), $this->ScheduleIdFilter));
        }
        if (!empty($this->ResourceTypeFilter)) {
            $filter->_And(new SqlFilterEquals(
                new SqlFilterColumn(
                    TableNames::RESOURCES_ALIAS,
                    ColumnNames::RESOURCE_TYPE_ID
                ),
                $this->ResourceTypeFilter
            ));
        }
        if ($this->ResourceStatusFilterId != '') {
            $filter->_And(new SqlFilterEquals(
                new SqlFilterColumn(
                    TableNames::RESOURCES_ALIAS,
                    ColumnNames::RESOURCE_STATUS_ID
                ),
                $this->ResourceStatusFilterId
            ));
        }
        if ($this->ResourceStatusReasonFilterId != '') {
            $filter->_And(new SqlFilterEquals(
                new SqlFilterColumn(
                    TableNames::RESOURCES_ALIAS,
                    ColumnNames::RESOURCE_STATUS_REASON_ID
                ),
                $this->ResourceStatusReasonFilterId
            ));
        }
        if (!empty($this->CapacityFilter)) {
            $filter->_And(new SqlFilterGreaterThan(
                new SqlFilterColumn(
                    TableNames::RESOURCES_ALIAS,
                    ColumnNames::RESOURCE_MAX_PARTICIPANTS
                ),
                $this->CapacityFilter,
                true
            ));
        }
        if ($this->RequiresApprovalFilter != '') {
            $filter->_And(new SqlFilterEquals(
                new SqlFilterColumn(
                    TableNames::RESOURCES_ALIAS,
                    ColumnNames::RESOURCE_REQUIRES_APPROVAL
                ),
                $this->RequiresApprovalFilter
            ));
        }
        if ($this->AutoPermissionFilter != '') {
            $filter->_And(new SqlFilterEquals(
                new SqlFilterColumn(
                    TableNames::RESOURCES_ALIAS,
                    ColumnNames::RESOURCE_AUTOASSIGN
                ),
                $this->AutoPermissionFilter
            ));
        }
        if ($this->AllowMultiDayFilter != '') {
            $filter->_And(new SqlFilterEquals(
                new SqlFilterColumn(
                    TableNames::RESOURCES_ALIAS,
                    ColumnNames::RESOURCE_ALLOW_MULTIDAY
                ),
                $this->AllowMultiDayFilter
            ));
        }

        if (!empty($this->Attributes)) {
            $filteringAttributes = false;
            $attributeDefinitions = [];
            foreach ($customAttributes as $a) {
                $attributeDefinitions[$a->Id()] = $a;
            }

            $f = new SqlFilterFreeForm('`' . ColumnNames::RESOURCE_ID . '` IN (SELECT `a0`.`' . ColumnNames::ATTRIBUTE_ENTITY_ID . '` FROM `' . TableNames::CUSTOM_ATTRIBUTE_VALUES . '` `a0` ');

            $attributeFragment = new SqlFilterNull();

            /** @var mixed $value */
            foreach ($this->Attributes as $id => $value) {
                if ($value == null || $value == '' || !array_key_exists($id, $attributeDefinitions)) {
                    continue;
                }
                $filteringAttributes = true;
                $attribute = $attributeDefinitions[$id];
                $attributeId = new SqlRepeatingFilterColumn("a$id", ColumnNames::CUSTOM_ATTRIBUTE_ID, $id);
                $attributeValue = new SqlRepeatingFilterColumn("a$id", ColumnNames::CUSTOM_ATTRIBUTE_VALUE, $id);

                $idEquals = new SqlFilterEquals($attributeId, $id);
                $f->AppendSql('LEFT JOIN `' . TableNames::CUSTOM_ATTRIBUTE_VALUES . '` `a' . $id . '` ON `a0`.`entity_id` = `a' . $id . '`.`entity_id` ');
                if ($attribute->Type() == CustomAttributeTypes::MULTI_LINE_TEXTBOX || $attribute->Type() == CustomAttributeTypes::SINGLE_LINE_TEXTBOX) {
                    $attributeFragment->_And($idEquals->_And(new SqlFilterLike($attributeValue, $value)));
                } else {
                    $attributeFragment->_And($idEquals->_And(new SqlFilterEquals($attributeValue, $value)));
                }
            }

            $f->AppendSql('WHERE [attribute_list_token] )');
            $f->Substitute('attribute_list_token', $attributeFragment);

            if ($filteringAttributes) {
                $filter->_And($f);
            }
        }

        return $filter;
    }
}
