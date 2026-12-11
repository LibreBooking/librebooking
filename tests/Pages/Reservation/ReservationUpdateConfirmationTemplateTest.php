<?php

declare(strict_types=1);

class ReservationUpdateConfirmationTemplateTest extends TestBase
{
    public function testRemovalOnlyConfirmationOmitsBookingDetails(): void
    {
        $page = new SmartyPage();
        $page->assign('Instances', []);
        $page->assign('ReferenceNumber', null);
        $page->assign('RequiresApproval', true);
        $page->assign('Warnings', []);
        $page->assign('Resources', [BookableResource::CreateNew(resourceName: 'Room', scheduleId: 1)]);

        $html = $page->fetch('Ajax/reservation/update_successful.tpl');

        $this->assertStringContainsString('ReservationUpdateAllSkipped', $html);
        $this->assertStringContainsString('id="reservation-updated"', $html);
        $this->assertStringContainsString('id="btnSaveSuccessful"', $html);
        $this->assertStringNotContainsString('id="reference-number"', $html);
        $this->assertStringNotContainsString('class="resources"', $html);
        $this->assertStringNotContainsString('id="approval-message"', $html);
    }
}
