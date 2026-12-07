<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Admin/CreditLogPage.php');

class CreditLogPresenterTest extends TestBase
{
    public function testShowsAnErrorWithoutLoadingUsersWhenNoUserIsRequested(): void
    {
        $page = $this->createMock(ICreditLogPage::class);
        $page->method('GetUserId')->willReturn(null);
        $page->expects($this->once())->method('BindUserName')->with('');
        $page->expects($this->once())->method('ShowError');
        $page->expects($this->never())->method('BindCredits');

        $userRepository = $this->createMock(IUserRepository::class);
        $userRepository->expects($this->never())->method('LoadById');

        $presenter = new CreditLogPresenter(
            page: $page,
            creditRepository: $this->createMock(ICreditRepository::class),
            userRepository: $userRepository
        );
        $presenter->PageLoad(userSession: $this->fakeUser);
    }
}
