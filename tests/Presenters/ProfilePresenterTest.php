<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/ProfilePage.php');
require_once(ROOT_DIR . 'Presenters/ProfilePresenter.php');

class ProfilePresenterTest extends TestBase
{
    private const ATTRIBUTE_ID = 1;
    private const ADMIN_ONLY_ATTRIBUTE_ID = 2;

    private FakeUserRepository $userRepository;

    private FakeAttributeService $attributeService;

    private ProfilePresenter $presenter;

    public function setUp(): void
    {
        parent::setUp();

        $page = $this->createStub(IProfilePage::class);
        $page->method('GetAttributes')->willReturn([
            new AttributeFormElement(self::ATTRIBUTE_ID, 'mine'),
            new AttributeFormElement(self::ADMIN_ONLY_ATTRIBUTE_ID, 'not mine to set'),
        ]);

        $this->userRepository = new FakeUserRepository();
        $this->userRepository->_User = new FakeUser($this->fakeUser->UserId);
        $this->attributeService = new FakeAttributeService();

        $this->presenter = new ProfilePresenter($page, $this->userRepository, $this->attributeService);
    }

    public function testSavesSubmittedAttributes(): void
    {
        $this->presenter->UpdateProfile();

        $this->assertEquals(
            [
                new AttributeValue(self::ATTRIBUTE_ID, 'mine'),
                new AttributeValue(self::ADMIN_ONLY_ATTRIBUTE_ID, 'not mine to set'),
            ],
            $this->userRepository->_UpdatedUser->GetAddedAttributes()
        );
    }

    public function testDoesNotSaveAdminOnlyAttributes(): void
    {
        $this->attributeService->_AdminOnlyIds = [self::ADMIN_ONLY_ATTRIBUTE_ID];

        $this->presenter->UpdateProfile();

        $this->assertEquals(
            [new AttributeValue(self::ATTRIBUTE_ID, 'mine')],
            $this->userRepository->_UpdatedUser->GetAddedAttributes()
        );
    }
}
