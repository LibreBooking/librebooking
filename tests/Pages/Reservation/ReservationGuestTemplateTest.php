<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Common/namespace.php');

/**
 * The reservation form prints guest addresses inside an inline JavaScript
 * string. Addresses are stored HTML-encoded by the web form and raw by the API.
 * The whole page needs too much set up to render here, so this renders the
 * guest lines of the template on their own.
 */
class ReservationGuestTemplateTest extends TestBase
{
    private const TEMPLATE = 'tpl/Reservation/create.tpl';
    private const GUEST_LINES = '/\{foreach from=\$ParticipatingGuests.*?\{\/foreach\}.*?\{foreach from=\$InvitedGuests.*?\{\/foreach\}/s';

    public function testGuestAddressCannotCloseTheJavascriptString(): void
    {
        $guest = "a');alert('XSS-guest');('@x.com";

        $output = $this->render(participatingGuests: [$guest], invitedGuests: [$guest]);

        $escaped = "a\\');alert(\\'XSS-guest\\');(\\'@x.com";
        $this->assertStringContainsString("reservation.addParticipatingGuest('" . $escaped . "');", $output);
        $this->assertStringContainsString("reservation.addInvitedGuest('" . $escaped . "');", $output);
        $this->assertStringNotContainsString("alert('XSS-guest')", $output);
    }

    public function testGuestAddressCannotCloseTheScriptElement(): void
    {
        $output = $this->render(participatingGuests: [], invitedGuests: ['</script><script>alert(1)</script>']);

        $this->assertStringNotContainsString('</script>', $output);
    }

    public function testHtmlEncodedAddressIsDecodedOnce(): void
    {
        $output = $this->render(participatingGuests: [htmlspecialchars(string: "o'brien@example.com")], invitedGuests: []);

        $this->assertStringContainsString("reservation.addParticipatingGuest('o\\'brien@example.com');", $output);
    }

    /**
     * @param string[] $participatingGuests
     * @param string[] $invitedGuests
     */
    private function render(array $participatingGuests, array $invitedGuests): string
    {
        $template = file_get_contents(filename: ROOT_DIR . self::TEMPLATE);
        $this->assertSame(1, preg_match(pattern: self::GUEST_LINES, subject: $template, matches: $matches), 'guest lines not found in ' . self::TEMPLATE);

        $page = new SmartyPage();
        $page->assign('ParticipatingGuests', $participatingGuests);
        $page->assign('InvitedGuests', $invitedGuests);

        return $page->fetch('string:' . $matches[0]);
    }
}
