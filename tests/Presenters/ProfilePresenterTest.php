<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/ProfilePage.php');
require_once(ROOT_DIR . 'Presenters/ProfilePresenter.php');

use LibreBooking\Domain\Attribute\SubmittedAttributeValues;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeValues;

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
        $this->attributeService->_ByCategory[CustomAttributeCategory::USER] = [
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

    /**
     * @param array<int, string> $values
     */
    private function Stored(array $values): void
    {
        $this->userRepository->_User->WithAttributeValues(values: AttributeValues::fromArray(values: $values));
    }
}
