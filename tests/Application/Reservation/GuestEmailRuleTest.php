<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once(ROOT_DIR . 'lib/Application/Reservation/Validation/namespace.php');

class GuestEmailRuleTest extends TestBase
{
    private const VALID_EMAIL = 'guest@example.com';
    private const SCRIPT_INJECTION = "a');alert('XSS-guest');('@x.com";

    private GuestEmailRule $rule;

    public function setUp(): void
    {
        parent::setUp();

        $this->rule = new GuestEmailRule();
    }

    public function testAllowsReservationWithoutGuests(): void
    {
        $series = $this->NewSeries(invitedGuests: [], participatingGuests: []);

        $this->assertTrue($this->rule->Validate($series, null)->IsValid());
    }

    public function testAllowsValidGuestAddresses(): void
    {
        $series = $this->NewSeries(invitedGuests: [self::VALID_EMAIL], participatingGuests: ['other.guest@example.org']);

        $this->assertTrue($this->rule->Validate($series, null)->IsValid());
    }

    public function testAllowsAddressHtmlEncodedByTheWebForm(): void
    {
        $series = $this->NewSeries(invitedGuests: [htmlspecialchars(string: "o'brien@example.com")], participatingGuests: []);

        $this->assertTrue($this->rule->Validate($series, null)->IsValid());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidGuests(): array
    {
        return [
            'script injection' => [self::SCRIPT_INJECTION],
            'markup' => ['<img src=x onerror=alert(1)>'],
            'no domain' => ['guest'],
            'empty' => [''],
        ];
    }

    #[DataProvider('invalidGuests')]
    public function testRejectsInvalidInvitedGuest(string $guest): void
    {
        $series = $this->NewSeries(invitedGuests: [self::VALID_EMAIL, $guest], participatingGuests: []);

        $result = $this->rule->Validate($series, null);

        $this->assertFalse($result->IsValid());
        $this->assertSame(Resources::GetInstance()->GetString('ValidEmailRequired'), $result->ErrorMessage());
    }

    #[DataProvider('invalidGuests')]
    public function testRejectsInvalidParticipatingGuest(string $guest): void
    {
        $series = $this->NewSeries(invitedGuests: [], participatingGuests: [self::VALID_EMAIL, $guest]);

        $this->assertFalse($this->rule->Validate($series, null)->IsValid());
    }

    public function testExistingInvalidGuestDoesNotBlockAnUpdate(): void
    {
        $builder = new ExistingReservationSeriesBuilder();
        $builder->currentInstance->WithInvitedGuest(self::SCRIPT_INJECTION);
        $series = $builder->Build();

        $series->ChangeGuests([self::SCRIPT_INJECTION, self::VALID_EMAIL], []);

        $this->assertTrue($this->rule->Validate($series, null)->IsValid());
    }

    public function testRejectsInvalidGuestAddedToAnExistingReservation(): void
    {
        $series = (new ExistingReservationSeriesBuilder())->Build();

        $series->ChangeGuests([], [self::SCRIPT_INJECTION]);

        $this->assertFalse($this->rule->Validate($series, null)->IsValid());
    }

    /**
     * @param string[] $invitedGuests
     * @param string[] $participatingGuests
     */
    private function NewSeries(array $invitedGuests, array $participatingGuests): TestReservationSeries
    {
        $series = new TestReservationSeries();
        $series->WithCurrentInstance(new TestReservation());
        $series->ChangeGuests($invitedGuests, $participatingGuests);

        return $series;
    }
}
