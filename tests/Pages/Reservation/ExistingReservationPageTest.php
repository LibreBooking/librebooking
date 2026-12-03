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

    /**
     * @return array<string, array{0: bool}>
     */
    public static function visibilityDecisions(): array
    {
        return [
            'may view the reservation' => [true],
            'may not view the reservation' => [false],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('visibilityDecisions')]
    public function testGivesTheTemplateTheVisibilityDecision(bool $canView): void
    {
        // tpl/Reservation/view.tpl hides the details unless this is true
        $page = new TestableExistingReservationPage();

        $page->SetCanViewReservation(canViewReservation: $canView);

        $this->assertSame($canView, $page->CanViewReservationForTest());
    }
}

class TestableExistingReservationPage extends ExistingReservationPage
{
    public function CanViewReservationForTest(): mixed
    {
        return $this->GetVar(var: 'CanViewReservation');
    }

    public function TitleForTest(): string
    {
        return $this->GetVar('ReservationTitle');
    }
}
