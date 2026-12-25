<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Ajax/UserDetailsPopupPage.php');

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;

class UserDetailsPopupPresenterTest extends TestBase
{
    /**
     * @var UserDetailsPopupPresenter
     */
    private $presenter;

    /**
     * @var FakeUserDetailsPopupPage
     */
    private $page;

    /**
     * @var FakePrivacyFilter
     */
    private $privacyFilter;

    /**
     * @var FakeAttributeService
     */
    private $attributeService;

    /**
     * @var FakeUserRepository
     */
    private $userRepository;

    public function setUp(): void
    {
        parent::setup();

        $this->page = new FakeUserDetailsPopupPage();
        $this->privacyFilter = new FakePrivacyFilter();
        $this->userRepository = new FakeUserRepository();
        $this->attributeService = new FakeAttributeService();

        $this->presenter = new UserDetailsPopupPresenter($this->page, $this->privacyFilter, $this->userRepository, $this->attributeService);
    }

    public function testWhenUserCannotAccessDetails_ThenDoNotBindAnything()
    {
        $this->privacyFilter->_CanViewUser = false;

        $this->presenter->PageLoad($this->fakeUser);

        $this->assertFalse($this->page->_CanViewUser);
    }

    public function testWhenUserCannotAccessDetails_ThenBindUser()
    {
        $this->privacyFilter->_CanViewUser = true;

        $this->presenter->PageLoad($this->fakeUser);

        $this->assertTrue($this->page->_CanViewUser);
        $this->assertEquals($this->userRepository->_User, $this->page->_User);
    }

    public function testVisitorWhoIsNotSignedInSeesNothing(): void
    {
        $this->privacyFilter->_CanViewUser = true;

        $this->presenter->PageLoad(new NullUserSession());

        $this->assertFalse($this->page->_CanViewUser);
        $this->assertNull($this->page->_User);
        $this->assertNull($this->page->_Attributes);
    }

    public function testAdminOnlyAttributesAreHiddenFromRegularUsers(): void
    {
        $this->privacyFilter->_CanViewUser = true;
        $visible = new FakeCustomAttribute(id: 1);
        $adminOnly = new FakeCustomAttribute(id: 2, adminOnly: true);
        $this->attributeService->_ByCategory[AttributeCategory::User->value] = [$adminOnly, $visible];

        $this->presenter->PageLoad($this->fakeUser);

        $this->assertSame([$visible], $this->BoundDefinitions());
    }

    public function testAdminOnlyAttributesAreShownToAdministrators(): void
    {
        $this->privacyFilter->_CanViewUser = true;
        $attributes = [new FakeCustomAttribute(id: 1), new FakeCustomAttribute(id: 2, adminOnly: true)];
        $this->attributeService->_ByCategory[AttributeCategory::User->value] = $attributes;

        $this->presenter->PageLoad(new FakeUserSession(isAdmin: true));

        $this->assertSame($attributes, $this->BoundDefinitions());
    }

    public function testTheUserPopupAppliesScopeAndViewLevel(): void
    {
        $this->privacyFilter->_CanViewUser = true;
        $this->userRepository->_User = new FakeUser(5);
        $this->userRepository->_User->SetGroups([new UserGroup(groupId: 7, groupName: 'g')]);
        $everyone = self::UserAttribute(id: 1, viewLevel: AttributeAccessLevel::Everyone);
        $owner = self::UserAttribute(id: 2, viewLevel: AttributeAccessLevel::Owner);
        $inGroup = self::UserAttribute(id: 3, viewLevel: AttributeAccessLevel::Everyone, scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [7])]));
        $otherGroup = self::UserAttribute(id: 4, viewLevel: AttributeAccessLevel::Everyone, scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [8])]));
        $this->attributeService->_ByCategory[AttributeCategory::User->value] = [$everyone, $owner, $inGroup, $otherGroup];

        $this->presenter->PageLoad(new FakeUserSession(userId: 6));
        $this->assertSame([$everyone, $inGroup], $this->BoundDefinitions(), 'another user');

        $this->presenter->PageLoad(new FakeUserSession(userId: 5));
        $this->assertSame([$everyone, $owner, $inGroup], $this->BoundDefinitions(), 'the user');
    }

    /**
     * @return list<CustomAttribute>
     */
    private function BoundDefinitions(): array
    {
        return array_values(array_map(callback: static fn (array $attribute): CustomAttribute => $attribute['definition'], array: $this->page->_Attributes ?? []));
    }

    private static function UserAttribute(int $id, AttributeAccessLevel $viewLevel, AttributeScope $scope = new AttributeScope()): CustomAttribute
    {
        return CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: $id,
            label: "a$id",
            type: AttributeType::SingleLineText,
            category: AttributeCategory::User,
            scope: $scope,
            access: new AttributeAccess(viewLevel: $viewLevel, editLevel: AttributeAccessLevel::Admin),
        ));
    }
}

class FakeUserDetailsPopupPage implements IUserDetailsPopupPage
{
    /**
     * @var bool
     */
    public $_CanViewUser;

    /**
     * @var User
     */
    public $_User;

    /**
     * @var array<int, array{definition: CustomAttribute, value: ?string}>|null
     */
    public $_Attributes;

    public function SetCanViewUser($canView)
    {
        $this->_CanViewUser = $canView;
    }

    public function GetUserId()
    {
        return 1;
    }

    /**
     * @param array<int, array{definition: CustomAttribute, value: ?string}> $attributes
     */
    public function BindAttributes($attributes)
    {
        $this->_Attributes = $attributes;
    }

    /**
     * @param User $user
     */
    public function BindUser($user)
    {
        $this->_User = $user;
    }
}
