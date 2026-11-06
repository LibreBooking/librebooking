<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Reservation/ExistingReservationPage.php');

class ExistingReservationPageTest extends TestBase
{
    public function testSetTitleEscapesRawTitle()
    {
        $page = new TestableExistingReservationPage();

        $page->SetTitle('<img src=x onerror=alert(1)> Bob & "eric"');

        $this->assertSame('&lt;img src=x onerror=alert(1)&gt; Bob &amp; &quot;eric&quot;', $page->TitleForTest());
    }

    public function testSetTitleDoesNotDoubleEncodeLegacyTitle()
    {
        $page = new TestableExistingReservationPage();

        $page->SetTitle('Bob &amp; &quot;eric&quot;');

        $this->assertSame('Bob &amp; &quot;eric&quot;', $page->TitleForTest());
    }

    public function testSetTitleAcceptsNull()
    {
        $page = new TestableExistingReservationPage();

        $page->SetTitle(null);

        $this->assertSame('', $page->TitleForTest());
    }
}

class TestableExistingReservationPage extends ExistingReservationPage
{
    public function TitleForTest(): string
    {
        return $this->GetVar('ReservationTitle');
    }
}
