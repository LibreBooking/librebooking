<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/ProfilePage.php');
require_once(ROOT_DIR . 'Presenters/ProfilePresenter.php');

use LibreBooking\Domain\Attribute\SubmittedAttributeValues;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeValues;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;

class ProfilePresenterTest extends TestBase
{
    private const TEXT_ATTRIBUTE_ID = 1;
    private const ADMIN_ATTRIBUTE_ID = 2;
    private const CHECKBOX_ATTRIBUTE_ID = 3;

    private FakeUserRepository $userRepository;

    private FakeAttributeService $attributeService;

    private IProfilePage&\PHPUnit\Framework\MockObject\Stub $page;

    private ProfilePresenter $presenter;

    public function setUp(): void
    {
        parent::setUp();

        $this->page = $this->createStub(IProfilePage::class);

        $this->userRepository = new FakeUserRepository();
        $this->userRepository->_User = new FakeUser($this->fakeUser->UserId);
        $this->attributeService = new FakeAttributeService();
        $this->attributeService->_ByCategory[AttributeCategory::User->value] = [
            FakeAttributeService::UserAttribute(id: self::TEXT_ATTRIBUTE_ID),
            FakeAttributeService::UserAttribute(id: self::ADMIN_ATTRIBUTE_ID, editLevel: AttributeAccessLevel::Admin),
            FakeAttributeService::UserAttribute(id: self::CHECKBOX_ATTRIBUTE_ID, type: AttributeType::Checkbox),
        ];

        $this->presenter = new ProfilePresenter($this->page, $this->userRepository, $this->attributeService);
    }

    public function testAnUntickedCheckboxIsCleared(): void
    {
        $this->Stored(values: [self::CHECKBOX_ATTRIBUTE_ID => '1']);
        // the hidden field in front of the checkbox submits a blank
        $this->page->method('GetAttributeValues')->willReturn(SubmittedAttributeValues::fromArray(values: [self::CHECKBOX_ATTRIBUTE_ID => '']));

        $this->presenter->UpdateProfile();

        $this->assertFalse($this->userRepository->_UpdatedUser->AttributeValues()->has(attributeId: self::CHECKBOX_ATTRIBUTE_ID));
    }

    public function testTheProfileKeepsAnAdminValue(): void
    {
        $this->Stored(values: [self::ADMIN_ATTRIBUTE_ID => 'a']);
        $this->page->method('GetAttributeValues')->willReturn(SubmittedAttributeValues::fromArray(values: [self::ADMIN_ATTRIBUTE_ID => 'b']));

        $this->presenter->UpdateProfile();

        $user = $this->userRepository->_UpdatedUser;
        $this->assertSame('a', $user->GetAttributeValue(self::ADMIN_ATTRIBUTE_ID));
    }

    public function testTheProfileSavesAnEditableValue(): void
    {
        $this->Stored(values: [self::TEXT_ATTRIBUTE_ID => 'old']);
        $this->page->method('GetAttributeValues')->willReturn(SubmittedAttributeValues::fromArray(values: [self::TEXT_ATTRIBUTE_ID => 'mine']));

        $this->presenter->UpdateProfile();

        $this->assertSame('mine', $this->userRepository->_UpdatedUser->GetAttributeValue(self::TEXT_ATTRIBUTE_ID));
    }

    public function testAUserWhoLeftTheGroupKeepsTheValue(): void
    {
        $this->attributeService->_ByCategory[AttributeCategory::User->value][] = $this->GroupSevenAttribute();
        $this->userRepository->_User->WithGroups([new UserGroup(groupId: 8, groupName: 'other')]);
        $this->Stored(values: [4 => 'kept']);
        $this->page->method('GetAttributeValues')->willReturn(SubmittedAttributeValues::fromArray(values: [4 => 'changed']));

        $this->presenter->UpdateProfile();

        $user = $this->userRepository->_UpdatedUser;
        $this->assertSame('kept', $user->GetAttributeValue(4));
    }

    public function testOnlyAMemberOfTheGroupIsAsked(): void
    {
        $groupAttribute = $this->GroupSevenAttribute();
        $list = new AttributeList();
        $list->AddDefinition($groupAttribute);
        $this->attributeService->_EntityAttributeList = $list;
        $this->userRepository->_User->WithGroups([new UserGroup(groupId: 8, groupName: 'other')]);
        $page = $this->createMock(IProfilePage::class);
        $page->expects($this->once())->method('SetAttributes')->with([]);
        (new ProfilePresenter($page, $this->userRepository, $this->attributeService))->PageLoad();

        $this->userRepository->_User->WithGroups([new UserGroup(groupId: 7, groupName: 'members')]);
        $page = $this->createMock(IProfilePage::class);
        $page->expects($this->once())->method('SetAttributes')->with([['definition' => $groupAttribute, 'value' => null, 'readonly' => false]]);
        (new ProfilePresenter($page, $this->userRepository, $this->attributeService))->PageLoad();
    }

    private function GroupSevenAttribute(): CustomAttribute
    {
        return CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 4,
            label: 'group 7',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::User,
            scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [7])]),
        ));
    }

    public function testTheProfileShowsWhatTheOwnerMaySeeEvenToAnAdmin(): void
    {
        $this->fakeUser->IsAdmin = true;
        $list = new AttributeList();
        foreach (AttributeAccessLevel::cases() as $i => $viewLevel) {
            $list->AddDefinition(CustomAttribute::FromDefinition(definition: new AttributeDefinition(
                id: $i + 1,
                label: $viewLevel->value,
                type: AttributeType::SingleLineText,
                category: AttributeCategory::User,
                access: new AttributeAccess(viewLevel: $viewLevel, editLevel: AttributeAccessLevel::Admin),
            )));
        }
        $this->attributeService->_EntityAttributeList = $list;
        $page = $this->createMock(IProfilePage::class);
        $page->expects($this->once())->method('SetAttributes')->with($this->callback(
            static fn (array $attributes): bool => array_map(callback: static fn (array $a): string => $a['definition']->Label(), array: $attributes) === ['everyone', 'owner']
        ));

        (new ProfilePresenter($page, $this->userRepository, $this->attributeService))->PageLoad();
    }

    public function testAValueTheOwnerMayNotChangeIsShownReadOnly(): void
    {
        $list = new AttributeList();
        foreach ([AttributeAccessLevel::Owner, AttributeAccessLevel::Admin] as $i => $editLevel) {
            $list->addDefinition(CustomAttribute::FromDefinition(definition: new AttributeDefinition(
                id: $i + 1,
                label: $editLevel->value,
                type: AttributeType::SingleLineText,
                category: AttributeCategory::User,
                required: true,
                access: new AttributeAccess(viewLevel: AttributeAccessLevel::Everyone, editLevel: $editLevel),
            )));
        }
        $this->attributeService->_EntityAttributeList = $list;
        $page = $this->createMock(IProfilePage::class);
        $page->expects($this->once())->method('SetAttributes')->with($this->callback(
            static fn (array $attributes): bool => array_column(array: $attributes, column_key: 'readonly') === [false, true]
        ));

        (new ProfilePresenter($page, $this->userRepository, $this->attributeService))->PageLoad();
    }

    /**
     * @param array<int, string> $values
     */
    private function Stored(array $values): void
    {
        $this->userRepository->_User->WithAttributeValues(values: AttributeValues::fromArray(values: $values));
    }
}
