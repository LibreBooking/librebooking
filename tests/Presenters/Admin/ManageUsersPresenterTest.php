<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/Admin/ManageUsersPresenter.php');
require_once(ROOT_DIR . 'Pages/Admin/ManageUsersPage.php');

use LibreBooking\Domain\Attribute\SubmittedAttributeValues;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeValues;
use LibreBooking\Domain\Attribute\ScopeCase;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;

class ManageUsersPresenterTest extends TestBase
{
    /**
     * @var FakeManageUsersPage
     */
    private $page;

    /**
     * @var FakeUserRepository
     */
    public $userRepo;

    /**
     * @var FakeResourceRepository
     */
    public $resourceRepo;

    public IManageUsersService&\PHPUnit\Framework\MockObject\MockObject $manageUsersService;

    /**
     * @var ManageUsersPresenter
     */
    public $presenter;

    /**
     * @var FakeAttributeService
     */
    public $attributeService;

    public PasswordEncryption&\PHPUnit\Framework\MockObject\MockObject $encryption;

    public IGroupRepository&\PHPUnit\Framework\MockObject\MockObject $groupRepository;

    public IGroupViewRepository&\PHPUnit\Framework\MockObject\MockObject $groupViewRepository;

    public function setUp(): void
    {
        parent::setup();

        $this->page = new FakeManageUsersPage();
        $this->userRepo = new FakeUserRepository();
        $this->resourceRepo = new FakeResourceRepository();
        $this->encryption = $this->createMock('PasswordEncryption');
        $this->manageUsersService = $this->createMock('IManageUsersService');
        $this->attributeService = new FakeAttributeService();
        $this->groupRepository = $this->createMock('IGroupRepository');
        $this->groupViewRepository = $this->createMock('IGroupViewRepository');

        $this->presenter = new ManageUsersPresenter(
            $this->page,
            $this->userRepo,
            $this->resourceRepo,
            $this->encryption,
            $this->manageUsersService,
            $this->attributeService,
            $this->groupViewRepository
        );
    }

    public function teardown(): void
    {
        parent::teardown();
    }

    public function testBindsUsersAndAttributesAndGroups()
    {
        $userId = 123;
        $pageNumber = 1;
        $pageSize = 10;

        $result = new UserItemView();
        $result->Id = $userId;
        $results = [$result];
        $userList = new PageableData($results);

        $resourceList = [new FakeBookableResource(1)];

        $attributeList = [new FakeCustomAttribute(id: 1, isRequiredOk: true)];

        $user = new FakeUser();

        $this->page->_PageNumber = $pageNumber;
        $this->page->_PageSize = $pageSize;
        $this->page->_FilterStatusId = AccountStatus::ALL;

        $this->userRepo->_UserList = $userList;
        $this->userRepo->_User = $user;

        $this->resourceRepo->_ResourceList = $resourceList;

        $this->attributeService->_ByCategory[AttributeCategory::User->value] = $attributeList;

        $groups = [new GroupItemView(1, 'gn')];
        $groupList = new PageableData($groups);
        $this->groupViewRepository
                ->expects($this->once())
                ->method('GetList')
                ->willReturn($groupList);

        $this->presenter->PageLoad();

        $this->assertEquals($groups, $this->page->_BoundGroups);
        $this->assertEquals($userList->Results(), $this->page->_BoundUsers);
        $this->assertEquals($userList->PageInfo(), $this->page->_BoundPageInfo);
        $this->assertEquals($resourceList, $this->page->_BoundResources);
        $this->assertEquals($attributeList, $this->page->_BoundAttributes);
    }

    public function testTheListShowsEachUserTheAttributesThatApplyToThem(): void
    {
        $everywhere = FakeAttributeService::UserAttribute(id: 1);
        $forUser1 = new CustomAttribute(id: 2, label: 'user 1', type: AttributeType::SingleLineText->value, category: AttributeCategory::User->value, regex: null, required: false, possibleValues: null, sortOrder: 0, entityIds: [1]);
        // user 1, or a member of group 7
        $twoCases = CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 3,
            label: 'two cases',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::User,
            scope: new AttributeScope(cases: [
                new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [1])]),
                new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [7])]),
            ]),
        ));
        $this->attributeService->_ByCategory[AttributeCategory::User->value] = [$everywhere, $forUser1, $twoCases];
        $users = [];
        foreach ([1 => [], 2 => ['7'], 3 => ['8']] as $userId => $groupIds) {
            $users[] = $user = new UserItemView();
            $user->Id = $userId;
            $user->GroupIds = $groupIds;
        }
        $this->userRepo->_UserList = new PageableData($users);
        $this->userRepo->_User = new FakeUser();
        $this->groupViewRepository->method('GetList')->willReturn(new PageableData([]));

        $this->presenter->PageLoad();

        $everywhereValue = ['definition' => $everywhere, 'value' => null];
        $twoCasesValue = ['definition' => $twoCases, 'value' => null];
        $this->assertSame(
            [1 => [1 => $everywhereValue, 2 => ['definition' => $forUser1, 'value' => null], 3 => $twoCasesValue], 2 => [1 => $everywhereValue, 3 => $twoCasesValue], 3 => [1 => $everywhereValue]],
            $this->page->_BoundAttributesByUser
        );
    }

    public function testTheListShowsOnlyTheValuesTheViewerMaySee(): void
    {
        $everyone = FakeAttributeService::UserAttribute(id: 1);
        $adminOnly = CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 2,
            label: 'admin only',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::User,
            access: new AttributeAccess(viewLevel: AttributeAccessLevel::Admin, editLevel: AttributeAccessLevel::Admin),
        ));
        $this->attributeService->_ByCategory[AttributeCategory::User->value] = [$everyone, $adminOnly];
        $user = new UserItemView();
        $user->Id = 5;
        $user->Attributes->Add(1, 'open');
        $user->Attributes->Add(2, 'secret');
        $this->userRepo->_UserList = new PageableData([$user]);
        $this->userRepo->_User = new FakeUser();
        $this->groupViewRepository->method('GetList')->willReturn(new PageableData([]));
        $authorization = new FakeAuthorizationService();
        $this->fakePluginManager->authorizationPlugin = $authorization;
        $shown = fn (): array => array_column(array: $this->page->_BoundAttributesByUser[5], column_key: 'value');

        $this->presenter->PageLoad();
        $this->assertSame(['open'], $shown(), 'not an admin for the user');

        $this->fakeUser->IsAdmin = true;
        $this->presenter->PageLoad();
        $this->assertSame(['open', 'secret'], $shown(), 'an admin for the user');

        $this->fakeUser->AllowAdminPrivileges = false;
        $this->presenter->PageLoad();
        $this->assertSame(['open'], $shown(), 'admin rights stripped from the session');
    }

    public function testGetsSelectedResourcesFromPageAndAssignsPermission()
    {
        $this->fakeUser->IsAdmin = true;

        $resourcesThatShouldRemainUnchanged = [5, 10];
        $adminManageableIds = [1, 2, 4, 20, 30];
        $submittedResourceIds = ['1_0', '4_0'];
        $currentFullAccessIds = [1, 20, 30];

        $expectedFullAccessIds = [1, 4, 5, 10];

        $allResourceIds = array_unique(array_merge($resourcesThatShouldRemainUnchanged, $adminManageableIds, [1, 4], $currentFullAccessIds));

        $resources = [];
        foreach ($allResourceIds as $rid) {
            $resources[] = new FakeBookableResource($rid);
        }

        $userId = 9928;
        $adminUserId = $this->fakeUser->UserId;

        $user = new FakeUser();
        $user->WithAllowedPermissions(array_merge($resourcesThatShouldRemainUnchanged, $currentFullAccessIds));

        $adminUser = new FakeUser();
        $adminUser->_ResourceAdminResourceIds = $adminManageableIds;
        $adminUser->_IsResourceAdmin = false;

        $this->page->_UserId = $userId;
        $this->page->_AllowedResourceIds = $submittedResourceIds;

        $this->resourceRepo->_ResourceList = $resources;

        $this->userRepo->_UserById[$adminUserId] = $adminUser;
        $this->userRepo->_UserById[$userId] = $user;

        $this->presenter->ChangePermissions();

        $actualFullAccess = $user->GetFullAccessResourceIds();
        sort($expectedFullAccessIds);
        sort($actualFullAccess);
        $this->assertEquals($expectedFullAccessIds, $actualFullAccess);
        $this->assertEquals($this->userRepo->_UpdatedUser, $user);
    }

    public function testViewPermissionsPreservedSeparatelyFromFullPermissions()
    {
        $this->fakeUser->IsAdmin = true;

        // Admin can manage resources [1, 2, 3]
        // User has full=[1, 5], view=[2, 6]
        // Admin submits full=[1], view=[3]
        // Expected: full=[1, 5], view=[3, 6]
        $adminManageableIds = [1, 2, 3];
        $submittedResourceIds = ['1_0', '3_1'];

        $allResourceIds = [1, 2, 3, 5, 6];
        $resources = [];
        foreach ($allResourceIds as $rid) {
            $resources[] = new FakeBookableResource($rid);
        }

        $userId = 9928;
        $adminUserId = $this->fakeUser->UserId;

        $user = new FakeUser();
        $user->WithAllowedPermissions([1, 5]);
        $user->WithViewablePermission([2, 6]);

        $adminUser = new FakeUser();
        $adminUser->_ResourceAdminResourceIds = $adminManageableIds;
        $adminUser->_IsResourceAdmin = false;

        $this->page->_UserId = $userId;
        $this->page->_AllowedResourceIds = $submittedResourceIds;

        $this->resourceRepo->_ResourceList = $resources;

        $this->userRepo->_UserById[$adminUserId] = $adminUser;
        $this->userRepo->_UserById[$userId] = $user;

        $this->presenter->ChangePermissions();

        $actualFull = $user->GetFullAccessResourceIds();
        $actualView = $user->GetViewAccessResourceIds();
        sort($actualFull);
        sort($actualView);
        $this->assertEquals([1, 5], $actualFull);
        $this->assertEquals([3, 6], $actualView);
        $this->assertEquals($this->userRepo->_UpdatedUser, $user);
    }

    public function testActivateIsDeniedWhenNotApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;
        $this->page->_UserId = 809;

        $this->presenter->Activate();

        $this->assertNull($this->userRepo->_UpdatedUser);
    }

    public function testActivatesUserWhenApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = true;
        $userId = 809;
        $user = new FakeUser($userId);
        $user->SetStatus(AccountStatus::INACTIVE);

        $this->page->_UserId = $userId;
        $this->userRepo->_User = $user;

        $this->presenter->Activate();

        $this->assertEquals(AccountStatus::ACTIVE, $user->StatusId());
        $this->assertSame($user, $this->userRepo->_UpdatedUser);
        $this->assertEquals(Resources::GetInstance()->GetString('Active'), $this->page->_JsonResponse);
    }

    public function testDeactivateIsDeniedWhenNotApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;
        $this->page->_UserId = 809;

        $this->presenter->Deactivate();

        $this->assertNull($this->userRepo->_UpdatedUser);
    }

    public function testDeactivatesUserWhenApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = true;
        $userId = 809;
        $user = new FakeUser($userId);

        $this->page->_UserId = $userId;
        $this->userRepo->_User = $user;

        $this->presenter->Deactivate();

        $this->assertEquals(AccountStatus::INACTIVE, $user->StatusId());
        $this->assertSame($user, $this->userRepo->_UpdatedUser);
        $this->assertEquals(Resources::GetInstance()->GetString('Inactive'), $this->page->_JsonResponse);
    }

    public function testChangeColorIsDeniedWhenNotApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;
        $this->page->_UserId = 809;

        $this->presenter->ChangeColor();

        $this->assertNull($this->userRepo->_UpdatedUser);
    }

    public function testChangesColorWhenApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = true;
        $this->fakeConfig->SetKey(ConfigKeys::SCHEDULE_USE_PER_USER_COLORS, 'true');
        $userId = 809;
        $color = '#123456';
        $user = new FakeUser($userId);

        $this->page->_UserId = $userId;
        $this->page->_ReservationColor = $color;
        $this->userRepo->_User = $user;

        $this->presenter->ChangeColor();

        $this->assertEquals($color, $user->GetPreferences()->Get(UserPreferences::RESERVATION_COLOR));
        $this->assertSame($user, $this->userRepo->_UpdatedUser);
    }

    public function testChangeColorRejectsInvalidColor()
    {
        $this->fakeUser->IsAdmin = true;
        $this->fakeConfig->SetKey(ConfigKeys::SCHEDULE_USE_PER_USER_COLORS, 'true');
        $userId = 809;
        $user = new FakeUser($userId);

        $this->page->_UserId = $userId;
        $this->page->_ReservationColor = '#123456\" onmouseover=\"alert(1)';
        $this->userRepo->_User = $user;

        $this->presenter->ChangeColor();

        $this->assertNull($user->GetPreferences()->Get(UserPreferences::RESERVATION_COLOR));
        $this->assertNull($this->userRepo->_UpdatedUser);
    }

    public function testChangeCreditsIsDeniedWhenNotApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;
        $this->page->_UserId = 809;

        $this->presenter->ChangeCredits();

        $this->assertNull($this->userRepo->_UpdatedUser);
    }

    public function testChangesCreditsWhenApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = true;
        $userId = 809;
        $creditCount = 25;
        $user = new FakeUser($userId);

        $this->page->_UserId = $userId;
        $this->page->_Value = $creditCount;
        $this->userRepo->_User = $user;

        $this->presenter->ChangeCredits();

        $this->assertEquals($creditCount, $user->GetCurrentCredits());
        $this->assertSame($user, $this->userRepo->_UpdatedUser);
    }

    public function testChangePermissionsIsDeniedWhenNotApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;
        $this->page->_UserId = 809;

        $this->presenter->ChangePermissions();

        $this->assertNull($this->userRepo->_UpdatedUser);
    }

    public function testExportUsersIsDeniedWhenNotApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;

        $this->presenter->ExportUsers();

        $this->assertFalse($this->page->_ShowedExportCsv);
    }

    public function testPageLoadRequestsCurrentPage()
    {
        $this->page->_PageNumber = 3;
        $this->page->_PageSize = 20;
        $this->userRepo->_UserList = new PageableData([]);
        $this->userRepo->_User = new FakeUser();
        $this->groupViewRepository->method('GetList')->willReturn(new PageableData([]));

        $this->presenter->PageLoad();

        $this->assertSame([3, 20], $this->userRepo->_GetListPaging);
    }

    public function testPageLoadMarksApplicationAdminsByEmailAndGroup()
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::ADMIN_EMAIL, value: 'admin@example.com');

        $byEmail = new UserItemView();
        $byEmail->Email = 'Admin@example.com';
        $byEmail->GroupIds = [];
        $byGroup = new UserItemView();
        $byGroup->Email = 'group-admin@example.com';
        $byGroup->GroupIds = [7];
        $regular = new UserItemView();
        $regular->Email = 'user@example.com';
        $regular->GroupIds = [8];

        $this->userRepo->_UserList = new PageableData([$byEmail, $byGroup, $regular]);
        $this->userRepo->_User = new FakeUser();
        $this->groupViewRepository->method('GetList')->willReturn(new PageableData([
            new GroupItemView(groupId: 7, groupName: 'admins', adminGroupName: null, isDefault: 0, roles: [RoleLevel::APPLICATION_ADMIN]),
            new GroupItemView(groupId: 8, groupName: 'group admins', adminGroupName: null, isDefault: 0, roles: [RoleLevel::GROUP_ADMIN]),
        ]));

        $this->presenter->PageLoad();

        $this->assertTrue($byEmail->IsApplicationAdmin);
        $this->assertTrue($byGroup->IsApplicationAdmin);
        $this->assertFalse($regular->IsApplicationAdmin);
    }

    public function testExportUsersLoadsAllUsers()
    {
        $this->fakeUser->IsAdmin = true;
        $this->page->_PageNumber = 3;
        $this->page->_PageSize = 20;
        $this->userRepo->_UserList = new PageableData([]);
        $this->userRepo->_User = new FakeUser();
        $this->groupViewRepository->method('GetList')->willReturn(new PageableData([]));

        $this->presenter->ExportUsers();

        $this->assertSame([null, null], $this->userRepo->_GetListPaging);
        $this->assertTrue($this->page->_ShowedExportCsv);
    }

    public function testImportUsersIsDeniedWhenNotApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;

        $this->manageUsersService->expects($this->never())
                                 ->method('AddUser');
        $this->manageUsersService->expects($this->never())
                                 ->method('LoadUser');

        $this->presenter->ImportUsers();

        $this->assertEquals(0, $this->page->_ImportResult->importCount);
        $this->assertEquals(['User is not an admin'], $this->page->_ImportResult->messages);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function importedLabels(): array
    {
        return [
            'html in the label is escaped' => ['<b>Colour</b>', 'Invalid value for &lt;b&gt;Colour&lt;/b&gt; in row 1'],
            'an encoded label is not encoded twice' => ['R&amp;D', 'Invalid value for R&amp;D in row 1'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('importedLabels')]
    public function testAnInvalidImportedValueNamesTheLabelAsText(string $label, string $message): void
    {
        [, $result] = $this->ImportUsersWithColourAttribute(label: $label, possibleValues: 'a,b', csvRows: ['u1,u1@example.com,c']);

        $this->assertSame([$message], $result->messages);
    }

    public function testTheReportedRowIsTheCsvRowEvenAfterASkippedRow()
    {
        [$users, $result] = $this->ImportUsersWithColourAttribute(
            label: 'Colour',
            possibleValues: 'a,b',
            csvRows: ['u1,u1@example.com,a', 'u2,,a', 'u3,u3@example.com,c']
        );

        $this->assertSame(2, $result->importCount);
        $this->assertSame([2], $result->skippedRows);
        $this->assertSame('a', $users[0]->GetAttributeValue(7));
        $this->assertNull($users[1]->GetAttributeValue(7));
        $this->assertSame(['Invalid value for Colour in row 3'], $result->messages);
    }

    public function testAnImportedValueWithSpecialCharactersMatchesTheStoredOption()
    {
        // the admin page stores options HTML-encoded, and the CSV row class
        // encodes the cell the same way
        [$users, $result] = $this->ImportUsersWithColourAttribute(label: 'Colour', possibleValues: 'R&amp;D,b', csvRows: ['u1,u1@example.com,R&D']);

        $this->assertSame([], $result->messages);
        $this->assertSame('R&amp;D', $users[0]->GetAttributeValue(7));
    }

    /**
     * Imports one user per CSV row (a row without an email is skipped) for
     * a select attribute with the given options.
     *
     * @param string[] $csvRows username,email,value
     * @return array{0: FakeUser[], 1: CsvImportResult}
     */
    private function ImportUsersWithColourAttribute(string $label, string $possibleValues, array $csvRows): array
    {
        $this->fakeUser->IsAdmin = true;
        $this->attributeService->_ByCategory[AttributeCategory::User->value] = [
            new CustomAttribute(
                id: 7,
                label: $label,
                type: AttributeType::Select->value,
                category: AttributeCategory::User->value,
                regex: null,
                required: false,
                possibleValues: $possibleValues,
                sortOrder: 0
            ),
        ];
        $this->page->_ImportFile = new FakeUploadedFile();
        $this->page->_ImportFile->Contents = implode(separator: "\n", array: ["username,email,{$label}", ...$csvRows]);
        $this->groupViewRepository->method('GetList')->willReturn(new PageableData([]));

        $users = array_map(
            fn (int $id): FakeUser => new FakeUser(userId: $id, email: "u{$id}@example.com"),
            range(start: 1, end: count($csvRows))
        );
        $this->manageUsersService->method('AddUser')->willReturnOnConsecutiveCalls(...$users);

        $this->presenter->ImportUsers();

        return [$users, $this->page->_ImportResult];
    }

    public function testInviteUsersIsDeniedWhenNotApplicationAdmin()
    {
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;
        $this->page->_InvitedEmails = 'invitee@email.com';

        $this->presenter->InviteUsers();

        $this->assertEquals(0, count($this->fakeEmailService->_Messages));
    }

    public function testInvitesEachSubmittedEmail(): void
    {
        $this->fakeUser->IsAdmin = true;
        // The trailing separators must not produce an invitation with no recipient.
        $this->page->_InvitedEmails = "one@email.com, two@email.com;\n";

        $this->presenter->InviteUsers();

        $this->assertCount(2, $this->fakeEmailService->_Messages);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function unusableInvitedEmailsProvider(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'separators only' => [', ;'],
            'submitted as name[]' => [['invitee@email.com']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unusableInvitedEmailsProvider')]
    public function testInvitesNobodyWithoutEmails(mixed $invitedEmails): void
    {
        $this->fakeUser->IsAdmin = true;
        $this->page->_InvitedEmails = $invitedEmails;

        $this->presenter->InviteUsers();

        $this->assertCount(0, $this->fakeEmailService->_Messages);
    }

    public function testChangesAttribute(): void
    {
        $this->fakeUser->IsAdmin = true;
        $this->attributeService->_ByCategory[AttributeCategory::User->value] = [
            FakeAttributeService::UserAttribute(id: 5),
            FakeAttributeService::UserAttribute(id: 6),
        ];
        $this->userRepo->_User = new FakeUser(9);
        $this->userRepo->_User->WithAttributeValues(values: AttributeValues::fromArray(values: [5 => 'old', 6 => 'other']));
        $this->page->_UserId = 9;
        $this->page->_Name = FormKeys::ATTRIBUTE_PREFIX . '5';
        $this->page->_Value = 'value';

        $this->PresenterWithService()->ChangeAttribute();

        $values = $this->userRepo->_UpdatedUser->AttributeValues();
        $this->assertSame('value', $values->value(attributeId: 5));
        $this->assertSame('other', $values->value(attributeId: 6));
    }

    public function testTheAdminDialogClearsASubmittedBlank(): void
    {
        $this->fakeUser->IsAdmin = true;
        $this->attributeService->_ByCategory[AttributeCategory::User->value] = [FakeAttributeService::UserAttribute(id: 5)];
        $this->userRepo->_User = new FakeUser(9);
        $this->userRepo->_User->WithAttributeValues(values: AttributeValues::fromArray(values: [5 => 'old']));
        $this->page->_UserId = 9;
        // an unticked checkbox submits the blank of its hidden field
        $this->page->_Attributes = [5 => ''];

        $this->PresenterWithService()->UpdateUser();

        $this->assertFalse($this->userRepo->_UpdatedUser->AttributeValues()->has(attributeId: 5));
    }

    public function testImportStoresZero(): void
    {
        [$users] = $this->ImportUsersWithColourAttribute(label: 'Colour', possibleValues: '0,1', csvRows: ['u1,u1@example.com,0']);

        $this->assertSame('0', $users[0]->GetAttributeValue(7));
    }

    /**
     * The presenter with a real user service over the fakes.
     */
    private function PresenterWithService(): ManageUsersPresenter
    {
        return new ManageUsersPresenter(
            $this->page,
            $this->userRepo,
            $this->resourceRepo,
            $this->encryption,
            new ManageUsersService(
                registration: new FakeRegistration(),
                userRepository: $this->userRepo,
                groupRepository: $this->groupRepository,
                userViewRepository: $this->userRepo,
                passwordEncryption: $this->encryption,
                attributeService: $this->attributeService,
            ),
            $this->attributeService,
            $this->groupViewRepository
        );
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function missingAttributeNameProvider(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'prefix only' => [FormKeys::ATTRIBUTE_PREFIX],
            'no prefix' => ['foo'],
            'submitted as name[]' => [[FormKeys::ATTRIBUTE_PREFIX . '5']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('missingAttributeNameProvider')]
    public function testDoesNotChangeAttributeWithoutAttributeName(mixed $attributeName): void
    {
        $this->page->_UserId = 9;
        $this->page->_Name = $attributeName;
        $this->page->_Value = 'value';

        $this->manageUsersService->expects($this->never())
            ->method('ChangeAttribute');

        $this->presenter->ChangeAttribute();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('missingAttributeNameProvider')]
    public function testAttributeChangeWithoutAttributeNameFailsValidation(mixed $attributeName): void
    {
        $this->page->_Action = ManageUsersActions::ChangeAttribute;
        $this->page->_UserId = 9;
        $this->page->_Name = $attributeName;
        $this->page->_Value = 'value';
        $this->page->_IsValid = false;

        $this->manageUsersService->expects($this->never())
            ->method('ChangeAttribute');

        $this->presenter->ProcessAction();

        $validator = $this->page->_Validators['attributeValidator'];
        $this->assertInstanceOf(AttributeValidatorInline::class, $validator);
        $validator->Validate();
        $this->assertFalse($validator->IsValid());
        $this->assertSame(['CustomAttributeInvalidAttribute'], $validator->Messages());
    }

    public function testResetPasswordDelegatesToService()
    {
        $password = 'password';
        $userId = 123;

        $this->page->_UserId = $userId;
        $this->page->_Password = $password;

        $this->manageUsersService->expects($this->once())
                                 ->method('UpdatePassword')
                                 ->with($this->equalTo($userId), $this->equalTo($password));

        $this->presenter->ResetPassword();
    }

    public function testCanUpdateUser()
    {
        $userId = 1029380;
        $fname = 'f';
        $lname = 'l';
        $username = 'un';
        $email = 'e@mail.com';
        $timezone = 'America/Chicago';
        $phone = '123-123-1234';
        $organization = 'ou';
        $position = 'position';

        $user = new FakeUser($userId);

        $attributeId = 1;
        $attributeValue = 'value';
        $attributeFormElements = [$attributeId => $attributeValue];
        $this->page->_UserId = $userId;
        $this->page->_FirstName = $fname;
        $this->page->_LastName = $lname;
        $this->page->_UserName = $username;
        $this->page->_Email = $email;
        $this->page->_Timezone = $timezone;
        $this->page->_Phone = $phone;
        $this->page->_Organization = $organization;
        $this->page->_Position = $position;
        $this->page->_Attributes = $attributeFormElements;

        $extraAttributes = [
            UserAttribute::Organization => $organization,
            UserAttribute::Phone => $phone,
            UserAttribute::Position => $position];

        $this->manageUsersService->expects($this->once())
                                 ->method('UpdateUser')
                                 ->with(
                                     $this->equalTo($userId),
                                     $this->equalTo($username),
                                     $this->equalTo($email),
                                     $this->equalTo($fname),
                                     $this->equalTo($lname),
                                     $this->equalTo($timezone),
                                     $this->equalTo($extraAttributes),
                                     $this->equalTo(SubmittedAttributeValues::fromArray(values: [$attributeId => $attributeValue]))
                                 )
                                 ->willReturn($user);

        $this->presenter->UpdateUser();
    }

    public function testDeletesUser()
    {
        $userId = 809;
        $this->page->_UserId = $userId;

        $this->manageUsersService->expects($this->once())
                                 ->method('DeleteUser')
                                 ->with($this->equalTo($userId));

        $this->presenter->DeleteUser();
    }

    public function testDeletesUsers()
    {
        $userIds = [809, 909];
        $this->page->_DeletedUserIds = $userIds;

        $matcher = $this->exactly(2);
        $this->manageUsersService->expects($matcher)
                                 ->method('DeleteUser')
                                 ->willReturnCallback(function ($userId) use ($matcher) {
                                     match ($matcher->numberOfInvocations()) {
                                         1 => $this->assertEquals(809, $userId),
                                         2 => $this->assertEquals(909, $userId),
                                         default => $this->fail('Unexpected invocation ' . $matcher->numberOfInvocations()),
                                     };
                                 });

        $this->presenter->DeleteMultipleUsers();
    }

    public function testAddsUser()
    {
        $fname = 'f';
        $lname = 'l';
        $username = 'un';
        $email = 'e@mail.com';
        $timezone = 'America/Chicago';
        $lang = 'foo';
        $password = 'pw';

        $attributeId = 1;
        $attributeValue = 'value';
        $attributeFormElements = [$attributeId => $attributeValue];

        $userId = 1090;
        $groupId = 111;

        $user = new FakeUser($userId);

        $this->fakeConfig->SetKey(ConfigKeys::DEFAULT_LANGUAGE, $lang);

        $this->page->_FirstName = $fname;
        $this->page->_LastName = $lname;
        $this->page->_UserName = $username;
        $this->page->_Email = $email;
        $this->page->_Timezone = $timezone;
        $this->page->_Password = $password;
        $this->page->_Attributes = $attributeFormElements;
        $this->page->_UserGroup = $groupId;

        $this->manageUsersService->expects($this->once())
                                 ->method('AddUser')
                                 ->with(
                                     $this->equalTo($username),
                                     $this->equalTo($email),
                                     $this->equalTo($fname),
                                     $this->equalTo($lname),
                                     $this->equalTo($password),
                                     $this->equalTo($timezone),
                                     $this->equalTo($lang),
                                     $this->equalTo(Pages::DEFAULT_HOMEPAGE_ID),
                                     $this->equalTo([
                                         UserAttribute::Organization => null,
                                         UserAttribute::Phone => null,
                                         UserAttribute::Position => null]),
                                     $this->equalTo(SubmittedAttributeValues::fromArray(values: [$attributeId => $attributeValue])),
                                     $this->equalTo([$groupId])
                                 )
                                 ->willReturn($user);

        $this->presenter->AddUser();
    }

    public function testAddsUserWithoutGroupWhenNoneIsChosen(): void
    {
        $this->page->_UserGroup = null;

        $this->manageUsersService->expects($this->once())
            ->method('AddUser')
            ->with(
                $this->anything(),
                $this->anything(),
                $this->anything(),
                $this->anything(),
                $this->anything(),
                $this->anything(),
                $this->anything(),
                $this->anything(),
                $this->anything(),
                $this->anything(),
                $this->equalTo([])
            )
            ->willReturn(new FakeUser(5));

        $this->presenter->AddUser();
    }

    public function testAddUserChecksAttributeValuesForTheChosenGroup(): void
    {
        $this->page->_Action = ManageUsersActions::AddUser;
        $this->page->_UserGroup = 111;
        $this->page->_Attributes = [1 => 'value'];
        $this->attributeService->_DefaultGroupIds = [7];
        $this->attributeService->_ValidationResult = new AttributeServiceValidationResult(isValid: true, errors: []);

        $this->presenter->ProcessAction();

        $this->page->_Validators['addAttributeValidator']->Validate();

        $this->assertCount(1, $this->attributeService->_ValidatedSubjects);
        $this->assertSame([111, 7], $this->attributeService->_ValidatedSubjects[0]->ids(ScopeDimension::Group));
    }

    public function testGetsAllUsers()
    {
        $users = [new UserDto(1, 'f', 'l', 'e')];

        $this->userRepo->_AllUsers = $users;

        $this->presenter->ProcessDataRequest('all');

        $this->assertEquals($users, $this->page->_JsonResponse);
    }

    public function testParsesImportWithHeader()
    {
        $file = new FakeUploadedFile();
        $file->Contents = "username,email,first name,last name,password,phone,organization,position,timezone,language,groups\nu1,e1,f1,l1,p1,ph1,o1,po1,t1,l1,g1";
        $csv = new UserImportCsv($file, []);

        $rows = $csv->GetRows();

        $this->assertCount(1, $rows);

        $row1 = $rows[0];
        $this->assertEquals('u1', $row1->username);
        $this->assertEquals('e1', $row1->email);
        $this->assertEquals('f1', $row1->firstName);
        $this->assertEquals('l1', $row1->lastName);
        $this->assertEquals('p1', $row1->password);
        $this->assertEquals('ph1', $row1->phone);
        $this->assertEquals('o1', $row1->organization);
        $this->assertEquals('po1', $row1->position);
        $this->assertEquals('t1', $row1->timezone);
        $this->assertEquals('l1', $row1->language);
        $this->assertEquals(['g1'], $row1->groups);
    }

    public function testDefaultsMissingColumns()
    {
        $file = new FakeUploadedFile();
        $file->Contents = "email,username,password,first name,last name\ne1,u1,p1,f1,l1";
        $csv = new UserImportCsv($file, []);

        $rows = $csv->GetRows();
        $this->assertCount(1, $rows);

        $row1 = $rows[0];
        $this->assertEquals('u1', $row1->username);
        $this->assertEquals('e1', $row1->email);
        $this->assertEquals('f1', $row1->firstName);
        $this->assertEquals('l1', $row1->lastName);
        $this->assertEquals('p1', $row1->password);
        $this->assertEquals('', $row1->phone);
        $this->assertEquals('', $row1->organization);
        $this->assertEquals('', $row1->position);
        $this->assertEquals('', $row1->timezone);
        $this->assertEquals('', $row1->language);
        $this->assertEquals([], $row1->groups);
    }

    public function testDefaultsMissingValuesInRow()
    {
        $file = new FakeUploadedFile();
        $file->Contents = "email,username,password,first name,last name\ne1,u1";
        $csv = new UserImportCsv($file, []);

        $rows = $csv->GetRows();
        $this->assertCount(1, $rows);

        $row1 = $rows[0];
        $this->assertEquals('u1', $row1->username);
        $this->assertEquals('e1', $row1->email);
        $this->assertEquals('', $row1->firstName);
        $this->assertEquals('', $row1->lastName);
        $this->assertEquals('', $row1->password);
        $this->assertEquals('', $row1->phone);
        $this->assertEquals('', $row1->organization);
        $this->assertEquals('', $row1->position);
        $this->assertEquals('', $row1->timezone);
        $this->assertEquals('', $row1->language);
        $this->assertEquals([], $row1->groups);
    }

    public function testInvalidRowsAreSkipped()
    {
        $file = new FakeUploadedFile();
        $file->Contents = "email,username,password,first name,last name\ne\ne";
        $csv = new UserImportCsv($file, []);

        $rows = $csv->GetRows();
        $skippedRowNumbers = $csv->GetSkippedRowNumbers();

        $this->assertEquals(0, count($rows));
        $this->assertEquals([1, 2], $skippedRowNumbers);
    }

    public function testShowsUserUpdate()
    {
        $userId = 1;
        $this->page->_UserId = $userId;

        $user = new FakeUser();
        $this->userRepo->_User = $user;
        $attribute = FakeAttributeService::UserAttribute(id: 1);
        $this->attributeService->_ByCategory[AttributeCategory::User->value] = [$attribute];

        $this->presenter->ShowUpdate();

        $this->assertEquals($this->page->_BoundUpdateUser, $user);
        $this->assertEquals([1 => ['definition' => $attribute, 'value' => null]], $this->page->_BoundUpdateAttributes);
    }

    public function testTheUpdateDialogListsTheAttributesThatApplyToTheUser(): void
    {
        $this->page->_UserId = 1;
        $user = new FakeUser(1);
        $user->WithGroups([new UserGroup(groupId: 7, groupName: 'members')]);
        $this->userRepo->_User = $user;
        $everywhere = FakeAttributeService::UserAttribute(id: 1);
        $forUser1 = self::LimitedUserAttribute(id: 2, dimension: ScopeDimension::User, ids: [1]);
        $forUser2 = self::LimitedUserAttribute(id: 3, dimension: ScopeDimension::User, ids: [2]);
        $forGroup7 = self::LimitedUserAttribute(id: 4, dimension: ScopeDimension::Group, ids: [7]);
        $forGroup8 = self::LimitedUserAttribute(id: 5, dimension: ScopeDimension::Group, ids: [8]);
        $this->attributeService->_ByCategory[AttributeCategory::User->value] = [$everywhere, $forUser1, $forUser2, $forGroup7, $forGroup8];

        $this->presenter->ShowUpdate();

        $this->assertSame([1, 2, 4], array_keys($this->page->_BoundUpdateAttributes));
    }

    public function testTheImportGivesANewUserTheDefaultGroupsForItsAttributes(): void
    {
        $this->fakeUser->IsAdmin = true;
        $this->attributeService->_ByCategory[AttributeCategory::User->value] = [
            self::LimitedUserAttribute(id: 7, dimension: ScopeDimension::Group, ids: [7]),
        ];
        $this->attributeService->_DefaultGroupIds = [7];
        $this->page->_ImportFile = new FakeUploadedFile();
        $this->page->_ImportFile->Contents = implode(separator: "\n", array: ['username,email,Colour', 'u1,u1@example.com,a']);
        $this->groupViewRepository->method('GetList')->willReturn(new PageableData([]));
        $user = new FakeUser(userId: 1, email: 'u1@example.com');
        $this->manageUsersService->method('AddUser')->willReturn($user);

        $this->presenter->ImportUsers();

        $this->assertSame('a', $user->GetAttributeValue(7));
    }

    /**
     * @param int[] $ids
     */
    private static function LimitedUserAttribute(int $id, ScopeDimension $dimension, array $ids): CustomAttribute
    {
        return CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: $id,
            label: $id === 7 ? 'Colour' : "attribute {$id}",
            type: AttributeType::SingleLineText,
            category: AttributeCategory::User,
            scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: $dimension, ids: $ids)]),
        ));
    }

    private function CreatePresenterWithImpersonationService($impersonationService)
    {
        return new ManageUsersPresenter(
            $this->page,
            $this->userRepo,
            $this->resourceRepo,
            $this->encryption,
            $this->manageUsersService,
            $this->attributeService,
            $this->groupViewRepository,
            impersonationService: $impersonationService,
        );
    }

    public function testImpersonateDeniedWhenNotPost()
    {
        $this->page->_IsPostBack = false;

        $impersonationService = $this->createMock('IImpersonationService');
        $impersonationService->expects($this->never())->method('StartImpersonation');
        $presenter = $this->CreatePresenterWithImpersonationService($impersonationService);

        $this->page->_UserId = 55;
        $presenter->Impersonate();

        $this->assertNull($this->page->_JsonResponse);
    }

    public function testImpersonateRespondsWithoutSuccessWhenServiceDenies()
    {
        $this->page->_IsPostBack = true;
        $targetUser = new FakeUser(55);
        $this->userRepo->_UserById[55] = $targetUser;

        $impersonationService = $this->createMock('IImpersonationService');
        $impersonationService->expects($this->once())->method('StartImpersonation')->with($targetUser)->willReturn(false);
        $presenter = $this->CreatePresenterWithImpersonationService($impersonationService);

        $this->page->_UserId = 55;
        $presenter->Impersonate();

        $this->assertNull($this->page->_JsonResponse);
    }

    public function testImpersonateRespondsWithSuccessWhenServiceStarts()
    {
        $this->page->_IsPostBack = true;
        $targetUser = new FakeUser(55);
        $this->userRepo->_UserById[55] = $targetUser;

        $impersonationService = $this->createMock('IImpersonationService');
        $impersonationService->expects($this->once())->method('StartImpersonation')->with($targetUser)->willReturn(true);
        $presenter = $this->CreatePresenterWithImpersonationService($impersonationService);

        $this->page->_UserId = 55;
        $presenter->Impersonate();

        $this->assertEquals(['success' => true], $this->page->_JsonResponse);
    }
}

class FakeManageUsersPage extends FakeActionPageBase implements IManageUsersPage
{
    /**
     * @var array<int, array<int, array{definition: CustomAttribute, value: ?string}>>
     */
    public array $_BoundAttributesByUser = [];

    /**
     * @var CsvImportResult
     */
    public $_ImportResult;
    /**
     * @var bool
     */
    public $_ShowedExportCsv = false;
    /**
     * @var mixed
     */
    public $_InvitedEmails = '';
    /**
     * @var int
     */
    public $_UserId;
    /**
     * @var int
     */
    public $_PageNumber;
    /**
     * @var int
     */
    public $_PageSize;
    /**
     * @var PageInfo
     */
    public $_BoundPageInfo;
    /**
     * @var UserItemView[]
     */
    public $_BoundUsers;
    /**
     * @var BookableResource[]
     */
    public $_BoundResources;
    /**
     * @var GroupItemView[]
     */
    public $_BoundGroups;
    /**
     * @var CustomAttribute[]
     */
    public $_BoundAttributes;
    /**
     * @var int
     */
    public $_FilterStatusId;
    /**
     * @var string[]
     */
    public $_AllowedResourceIds;
    /**
     * @var string
     */
    public $_Password;
    /**
     * @var string
     */
    public $_FirstName;
    /**
     * @var string
     */
    public $_LastName;
    /**
     * @var string
     */
    public $_UserName;
    /**
     * @var string
     */
    public $_Email;
    /**
     * @var string
     */
    public $_Timezone;
    /**
     * @var string
     */
    public $_Phone;
    /**
     * @var string
     */
    public $_Organization;
    /**
     * @var string
     */
    public $_Position;
    /**
     * @var int[]
     */
    public $_DeletedUserIds;
    public $_Language;
    /**
     * @var array<int, string>
     */
    public $_Attributes = [];
    /**
     * @var int
     */
    public ?int $_UserGroup = null;
    public $_JsonResponse;
    public $_ReservationColor = '';
    public $_Value = '';
    /**
     * @var mixed
     */
    public $_Name = '';
    /**
     * @var string|null
     */
    public $_Action;
    /**
     * @var User
     */
    public $_BoundUpdateUser;
    /**
     * @var array<int, array{definition: CustomAttribute, value: ?string}>
     */
    public $_BoundUpdateAttributes;

    public function GetPageNumber()
    {
        return $this->_PageNumber;
    }

    public function GetPageSize()
    {
        return $this->_PageSize;
    }

    public function BindPageInfo(PageInfo $pageInfo)
    {
        $this->_BoundPageInfo = $pageInfo;
    }

    public function BindUsers($users)
    {
        $this->_BoundUsers = $users;
    }

    public function GetUserId(): ?int
    {
        return $this->_UserId;
    }

    public function BindResources($resources)
    {
        $this->_BoundResources = $resources;
    }

    public function SetJsonResponse($objectToSerialize)
    {
        $this->_JsonResponse = $objectToSerialize;
    }

    /**
     * @return string[]|null
     */
    public function GetAllowedResourceIds()
    {
        return $this->_AllowedResourceIds;
    }

    public function GetPassword()
    {
        return $this->_Password;
    }

    public function GetEmail()
    {
        return $this->_Email;
    }

    public function GetUserName()
    {
        return $this->_UserName;
    }

    public function GetFirstName()
    {
        return $this->_FirstName;
    }

    public function GetLastName()
    {
        return $this->_LastName;
    }

    public function GetTimezone()
    {
        return $this->_Timezone;
    }

    public function GetPhone()
    {
        return $this->_Phone;
    }

    public function GetPosition()
    {
        return $this->_Position;
    }

    public function GetOrganization()
    {
        return $this->_Organization;
    }

    public function GetLanguage()
    {
        return $this->_Language;
    }

    public function BindAttributeList($attributeList, array $attributesByUser)
    {
        $this->_BoundAttributes = $attributeList;
        $this->_BoundAttributesByUser = $attributesByUser;
    }

    public function GetAttributeValues(): SubmittedAttributeValues
    {
        return SubmittedAttributeValues::fromArray(values: $this->_Attributes);
    }

    public function GetFilterStatusId()
    {
        return $this->_FilterStatusId;
    }

    public function GetUserGroup(): ?int
    {
        return $this->_UserGroup;
    }

    public function BindGroups($groups)
    {
        $this->_BoundGroups = $groups;
    }

    public function GetReservationColor()
    {
        return $this->_ReservationColor;
    }

    public function GetValue()
    {
        return $this->_Value;
    }

    public function GetName()
    {
        return $this->_Name;
    }

    public function GetAction()
    {
        return $this->_Action;
    }

    public function ShowTemplateCSV($attributes)
    {
        // TODO: Implement ShowTemplateCSV() method.
    }

    public ?UploadedFile $_ImportFile = null;

    public function GetImportFile()
    {
        return $this->_ImportFile ?? new UploadedFile([
            'name' => 'users.csv',
            'tmp_name' => __FILE__,
            'type' => 'text/csv',
            'size' => filesize(__FILE__),
            'error' => UPLOAD_ERR_OK,
        ]);
    }

    public function SetImportResult($importResult)
    {
        $this->_ImportResult = $importResult;
    }

    public function GetInvitedEmails()
    {
        return $this->_InvitedEmails;
    }

    public function ShowExportCsv()
    {
        $this->_ShowedExportCsv = true;
    }

    public function BindStatusDescriptions()
    {
        // TODO: Implement BindStatusDescriptions() method.
    }

    public function GetDeletedUserIds(): array
    {
        return $this->_DeletedUserIds;
    }

    public function SendEmailNotification()
    {
        return false;
    }

    public function GetUpdateOnImport()
    {
        return false;
    }

    public function ShowUserUpdate(User $user, $attributes)
    {
        $this->_BoundUpdateUser = $user;
        $this->_BoundUpdateAttributes = $attributes;
    }
}
