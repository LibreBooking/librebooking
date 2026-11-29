<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/LoginPage.php');

class LoginPageTest extends TestBase
{
    public function testResumeUrlComesFromTheFormOrTheQueryString(): void
    {
        $this->fakeServer->SetQuerystring(name: QueryStringKeys::REDIRECT, value: '/Web/schedule.php');
        $this->assertSame('/Web/schedule.php', $this->CreatePage()->GetResumeUrl());

        $this->fakeServer->SetForm(name: FormKeys::RESUME, value: '/Web/dashboard.php');
        $this->assertSame('/Web/dashboard.php', $this->CreatePage()->GetResumeUrl());
    }

    public function testResumeUrlSentAsArrayCountsAsMissing(): void
    {
        $this->fakeServer->SetForm(name: FormKeys::RESUME, value: ['/Web/dashboard.php']);
        $this->fakeServer->SetQuerystring(name: QueryStringKeys::REDIRECT, value: ['/Web/schedule.php']);

        $this->assertNull($this->CreatePage()->GetResumeUrl());
    }

    private function CreatePage(): LoginPage
    {
        /** @var LoginPage $page */
        $page = (new ReflectionClass(objectOrClass: LoginPage::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(class: Page::class, property: 'server'))->setValue(objectOrValue: $page, value: $this->fakeServer);

        return $page;
    }
}
