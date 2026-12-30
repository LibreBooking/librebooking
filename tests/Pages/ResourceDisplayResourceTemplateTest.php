<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Schedule/namespace.php');
require_once(ROOT_DIR . 'Domain/TermsOfService.php');

/**
 * Tests for the resource display. Slot labels are built from reservation
 * and profile data, which is stored either raw or HTML-encoded.
 */
class ResourceDisplayResourceTemplateTest extends TestBase
{
    private const TIMEZONE = 'UTC';
    private const DAY = '2026-03-06';
    private const LABEL = '<img src=x onerror=alert(1)> Smith &amp; Sons';
    private const ESCAPED_LABEL = '&lt;img src=x onerror=alert(1)&gt; Smith &amp; Sons';

    public function setUp(): void
    {
        parent::setUp();

        // FakeResources falls back to the key as the format, which FormatDate cannot translate
        $this->fakeResources->SetDateFormat('schedule_daily', 'Y-m-d');
    }

    public function testEscapesSlotLabelWithoutDoubleEncoding(): void
    {
        $output = $this->render();

        $this->assertStringContainsString(self::ESCAPED_LABEL, $output);
        $this->assertStringNotContainsString('<img src=x', $output);
        $this->assertStringNotContainsString('&amp;amp;', $output);
    }

    public function testLinkToTheTermsIsEscapedOnceAndHasNoOpener(): void
    {
        $output = $this->render(terms: TermsOfService::Create(
            termsText: '',
            termsUrl: 'https://example.com/?a="b"&c=1&amp;d=2',
            filename: '',
            applicability: TermsOfService::RESERVATION
        ));

        $this->assertStringContainsString('href="https://example.com/?a=&quot;b&quot;&amp;c=1&amp;d=2"', $output);
        $this->assertStringContainsString('target="_blank" rel="noopener noreferrer"', $output);
    }

    private function render(?TermsOfService $terms = null): string
    {
        $date = Date::Parse(self::DAY, self::TIMEZONE);

        $slot = $this->createStub(ReservationSlot::class);
        $slot->method('Label')->willReturn(self::LABEL);

        $dailyLayout = $this->createStub(IDailyLayout::class);
        $dailyLayout->method('GetLayout')->willReturn([$slot]);
        $dailyLayout->method('GetPeriods')->willReturn([]);

        $page = new SmartyPage();
        $page->assign('AllowReservations', true);
        $page->assign('DailyLayout', $dailyLayout);
        $page->assign('SlotLabelFactory', new NullSlotLabelFactory());
        $page->assign('ReservationDate', $date);
        $page->assign('ResourceId', 1);
        $page->assign('Timezone', self::TIMEZONE);
        $page->assign(tpl_var: 'Terms', value: $terms);
        $page->assign(tpl_var: 'TermsAccepted', value: false);

        return $page->fetch('ResourceDisplay/resource-display-resource.tpl');
    }
}
