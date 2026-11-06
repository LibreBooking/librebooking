<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Email/Messages/ReminderEmail.php');

class ReminderEmailTest extends TestBase
{
    public function testStartReminderBodyEscapesTitleAndDescriptionWithoutDoubleEncoding()
    {
        $message = new ReminderStartEmail($this->Reminder());

        $this->AssertTitleAndDescriptionEscaped($message->Body());
    }

    public function testEndReminderBodyEscapesTitleAndDescriptionWithoutDoubleEncoding()
    {
        $message = new ReminderEndEmail($this->Reminder());

        $this->AssertTitleAndDescriptionEscaped($message->Body());
    }

    private function Reminder(): ReminderNotice
    {
        $this->fakeResources->SetDateFormat('reservation_email', 'Y-m-d H:i');

        return new ReminderNotice(
            1,
            1,
            'referencenumber',
            Date::Now(),
            Date::Now()->AddHours(1),
            '<img src=x onerror=alert(1)> &quot;legacy&quot;',
            '<a href="https://evil.example">Verify</a> Smith &amp; Sons',
            'Room',
            'owner@example.com',
            'Owner',
            'Person',
            'UTC',
            15,
            'en_us'
        );
    }

    private function AssertTitleAndDescriptionEscaped(string $body): void
    {
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt; &quot;legacy&quot;', $body);
        $this->assertStringContainsString('&lt;a href=&quot;https://evil.example&quot;&gt;Verify&lt;/a&gt; Smith &amp; Sons', $body);
        $this->assertStringNotContainsString('<img src=x', $body);
        $this->assertStringNotContainsString('<a href="https://evil.example"', $body);
        $this->assertStringNotContainsString('&amp;quot;', $body);
        $this->assertStringNotContainsString('&amp;amp;', $body);
    }
}
