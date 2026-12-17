<?php

require_once(ROOT_DIR . 'Pages/SecurePage.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/namespace.php');

use LibreBooking\Application\Attribute\AttributeViewerAccess;
use LibreBooking\Domain\Attribute\AttributeSubject;
use LibreBooking\Domain\Attribute\AttributeCategory;

interface IUserDetailsPopupPage
{
    /**
     * @return int the requested user id, or 0 when it is missing or not a
     *             whole number
     */
    public function GetUserId();

    /**
     * @param bool $canView
     */
    public function SetCanViewUser($canView);

    /**
     * @param array<int, array{definition: CustomAttribute, value: ?string}> $attributes the visible attributes with their values
     */
    public function BindAttributes($attributes);

    /**
     * @param User $user
     */
    public function BindUser($user);
}

class UserDetailsPopupPage extends Page implements IUserDetailsPopupPage
{
    /**
     * @param UserDetailsPopupPresenter $presenter
     */
    private $presenter;
    public function __construct()
    {
        parent::__construct('', 1);
        $this->presenter = new UserDetailsPopupPresenter($this, new PrivacyFilter(), new UserRepository(), new AttributeService(new AttributeRepository()));
    }

    public function PageLoad()
    {
        $this->presenter->PageLoad(ServiceLocator::GetServer()->GetUserSession());
        $this->Display('Ajax/user_popup.tpl');
    }

    public function SetCanViewUser($canView)
    {
        $this->Set('CanViewUser', $canView);
    }

    public function GetUserId()
    {
        return $this->GetQuerystringInt(QueryStringKeys::USER_ID) ?? 0;
    }

    /**
     * @param array<int, array{definition: CustomAttribute, value: ?string}> $attributes the visible attributes with their values
     */
    public function BindAttributes($attributes)
    {
        $this->Set('Attributes', $attributes);
    }

    /**
     * @param User $user
     */
    public function BindUser($user)
    {
        $this->Set('User', $user);
    }
}

class UserDetailsPopupPresenter
{
    /**
     * @var IUserDetailsPopupPage
     */
    private $page;
    /**
     * @var IPrivacyFilter
     */
    private $privacyFilter;
    /**
     * @var IUserRepository
     */
    private $userRepository;
    /**
     * @var IAttributeService
     */
    private $attributeService;

    public function __construct(IUserDetailsPopupPage $page, IPrivacyFilter $privacyFilter, IUserRepository $userRepository, IAttributeService $attributeService)
    {
        $this->page = $page;
        $this->privacyFilter = $privacyFilter;
        $this->userRepository = $userRepository;
        $this->attributeService = $attributeService;
    }
    /**
     * @param $currentUser UserSession
     */
    public function PageLoad($currentUser)
    {
        // Schedules can be public, but user details are never shown to
        // visitors who are not signed in.
        if (!$currentUser->IsLoggedIn()) {
            $this->page->SetCanViewUser(false);
            return;
        }

        $user = $this->userRepository->LoadById($this->page->GetUserId());

        if ($this->privacyFilter->CanViewUser($currentUser, null, $user->Id())) {
            $this->page->SetCanViewUser(true);
            $userId = (int) $user->Id();
            $this->page->BindAttributes(CustomAttribute::VisibleValues(
                attributes: $this->attributeService->GetByCategory(AttributeCategory::User->value),
                subject: $user->AttributeSubject(),
                viewer: (new AttributeViewerAccess())->forUser(viewer: $currentUser, userId: $userId),
                values: $user->AttributeValues(),
            ));
            $this->page->BindUser($user);
        } else {
            $this->page->SetCanViewUser(false);
        }
    }
}
