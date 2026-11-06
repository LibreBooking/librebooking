<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Email/Messages/ReservationSeriesEndingEmail.php');

class ReservationSeriesEndingEmailTest extends TestBase
{
    public function testBodyEscapesTitleAndDescriptionWithoutDoubleEncoding()
    {
        $this->fakeResources->SetDateFormat('reservation_email', 'Y-m-d H:i');
        $this->fakeResources->SetDateFormat('general_date', 'Y-m-d');

        $builder = new ExistingReservationSeriesBuilder();
        $series = $builder->Build();
        $series->WithTitle('<img src=x onerror=alert(1)> &quot;legacy&quot;');
        $series->WithDescription('<a href="https://evil.example">Verify</a> Smith &amp; Sons');

        $message = new ReservationSeriesEndingEmail($series, 'en_us', 'UTC', 'owner@example.com');
        $body = $message->Body();

        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt; &quot;legacy&quot;', $body);
        $this->assertStringContainsString('&lt;a href=&quot;https://evil.example&quot;&gt;Verify&lt;/a&gt; Smith &amp; Sons', $body);
        $this->assertStringNotContainsString('<img src=x', $body);
        $this->assertStringNotContainsString('<a href="https://evil.example"', $body);
        $this->assertStringNotContainsString('&amp;quot;', $body);
        $this->assertStringNotContainsString('&amp;amp;', $body);
    }
}
