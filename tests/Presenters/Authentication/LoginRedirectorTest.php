<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/Authentication/LoginRedirector.php');

class LoginRedirectorTest extends TestBase
{
    public function testRedirectsToTheDecodedResumeUrl(): void
    {
        $page = new FakePageBase();

        LoginRedirector::Redirect(page: $page, resumeUrl: '/Web/schedule.php?sid=1&amp;sd=2026-01-01');

        $this->assertSame('/Web/schedule.php?sid=1&sd=2026-01-01', $page->_RedirectDestination);
    }

    public function testRedirectsToTheHomePageWithoutResumeUrl(): void
    {
        $page = new FakePageBase();

        LoginRedirector::Redirect(page: $page, resumeUrl: null);

        $this->assertSame(Pages::UrlFromId(pageId: $this->fakeUser->HomepageId), $page->_RedirectDestination);
    }
}
