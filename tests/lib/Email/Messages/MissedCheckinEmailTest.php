<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Email/Messages/MissedCheckinEmail.php');

class MissedCheckinEmailTest extends TestBase
{
    public function testBodyEscapesTitleAndDescriptionWithoutDoubleEncoding()
    {
        $this->fakeResources->SetDateFormat('reservation_email', 'Y-m-d H:i');

        $reservation = new TestReservationItemView(1, Date::Now(), Date::Now()->AddHours(1));
        $reservation->Title = '<img src=x onerror=alert(1)> &quot;legacy&quot;';
        $reservation->Description = '<a href="https://evil.example">Verify</a> Smith &amp; Sons';
        $reservation->ResourceName = 'Room';
        $reservation->OwnerLanguage = 'en_us';
        $reservation->OwnerTimezone = 'UTC';

        $message = new MissedCheckinEmail($reservation);
        $body = $message->Body();

        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt; &quot;legacy&quot;', $body);
        $this->assertStringContainsString('&lt;a href=&quot;https://evil.example&quot;&gt;Verify&lt;/a&gt; Smith &amp; Sons', $body);
        $this->assertStringNotContainsString('<img src=x', $body);
        $this->assertStringNotContainsString('<a href="https://evil.example"', $body);
        $this->assertStringNotContainsString('&amp;quot;', $body);
        $this->assertStringNotContainsString('&amp;amp;', $body);
    }
}
