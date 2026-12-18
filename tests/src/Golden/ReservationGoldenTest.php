<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use Date;
use FakeValidator;
use IDailyLayout;
use IReservationSlot;
use PHPUnit\Framework\Attributes\DataProvider;
use SchedulePeriod;
use SmartyRenderer;
use StaticDisplaySlotFactory;
use TestResourceDto;
use TwigRenderer;
use UserDto;

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Schedule/namespace.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'tests/fakes/FakeValidator.php');
require_once(ROOT_DIR . 'tests/fakes/TestResourceDto.php');

/**
 * The parts of the reservation page, the page that asks a guest for an email
 * address, the attachment error and the availability of users and resources.
 */
class ReservationGoldenTest extends GoldenTemplateTestCase
{
    private const AVAILABILITY = 'Reservation/availability';

    private const COLLECT_GUEST = 'Reservation/collect-guest';

    private const TIMEZONE = 'UTC';

    private const DAY = '2026-03-06';

    private const RESOURCE_ID = 1;

    private const OTHER_RESOURCE_ID = 2;

    private const OWNER_ID = 5;

    private const PARTICIPANT_ID = 6;

    private const INVITEE_ID = 7;

    /**
     * The type of the slots in each row of the availability table, by the
     * id that the layout is asked for. A user has the negative id.
     */
    private const SLOT_TYPES = [
        self::RESOURCE_ID => 'displayReservable',
        self::OTHER_RESOURCE_ID => 'displayPastTime',
        -self::OWNER_ID => 'displayMyReserved',
        -self::PARTICIPANT_ID => 'displayUnreservable',
        -self::INVITEE_ID => 'displayReserved',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $_SERVER['SCRIPT_NAME'] = '/Web/guest-reservation.php';
        $_SERVER['REQUEST_URI'] = '/Web/guest-reservation.php?rid=1';
    }

    protected function smartyRenderer(): SmartyRenderer
    {
        $renderer = parent::smartyRenderer();
        $this->registerValidators($renderer);

        return $renderer;
    }

    protected function twigRenderer(): TwigRenderer
    {
        $renderer = parent::twigRenderer();
        $this->registerValidators($renderer);

        return $renderer;
    }

    #[DataProvider('partsWithoutVariables')]
    public function testPartWithoutVariables(string $templateName): void
    {
        $this->assertEnginesMatch(templateName: $templateName, vars: []);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function partsWithoutVariables(): array
    {
        return [
            'participants' => ['Reservation/participation'],
            'PDF libraries' => ['Reservation/pdf_libraries'],
        ];
    }

    #[DataProvider('inviteeOptions')]
    public function testInvitees(bool $allowGuests, bool $allowJoining): void
    {
        $this->assertEnginesMatch(
            templateName: 'Reservation/invitees',
            vars: ['AllowGuestParticipation' => $allowGuests, 'AllowParticipantsToJoin' => $allowJoining]
        );
    }

    /**
     * @return array<string, array{bool, bool}>
     */
    public static function inviteeOptions(): array
    {
        return ['guests only' => [true, false], 'joining only' => [false, true]];
    }

    /**
     * The configuration is printed as it is: ReservationPage encodes it for
     * a script.
     */
    public function testPdfConfigurationIsNotEscaped(): void
    {
        $json = '{"title":"R\u0026D \u003Cb\u003E","logoUrl":"http://localhost/Web/img/logo.png"}';

        $this->assertEnginesMatch(templateName: 'Reservation/pdf', vars: ['ReservationPdfConfigJson' => $json]);
    }

    public function testAttachmentError(): void
    {
        $this->assertEnginesMatch(templateName: 'Reservation/attachment-error', vars: self::pageVariables());
    }

    /**
     * Both validators fail. The form posts to the address of the request,
     * which both engines escape.
     */
    public function testCollectGuest(): void
    {
        $_SERVER['REQUEST_URI'] = '/Web/guest-reservation.php?rid=1&sd="><b>';
        $vars = ['LoggedIn' => false, 'CanViewAdmin' => false, 'Email' => 'guest@example.com']
            + self::pageVariables();

        $this->assertEnginesMatch(templateName: self::COLLECT_GUEST, vars: $vars);
        $this->assertStringContainsString(
            'action="/Web/guest-reservation.php?rid=1&amp;sd=&quot;&gt;&lt;b&gt;"',
            $this->twigRenderer()->render(templateName: self::COLLECT_GUEST . '.twig', vars: $vars)
        );
    }

    /**
     * Every row has slots of another type and width, and the second day has
     * twice as many slots as the first. A row that asks the layout for
     * another id or date is different, and so is a slot that the factory is
     * not asked about with access allowed. The names and the label of a
     * period are escaped by both engines.
     */
    public function testAvailability(): void
    {
        $vars = $this->availabilityVariables();

        $this->assertEnginesMatch(templateName: self::AVAILABILITY, vars: $vars);

        $twig = $this->twigRenderer()->render(templateName: self::AVAILABILITY . '.twig', vars: $vars);
        $escaped = [
            // Names are stored with entities
            '<span>Room &amp; &lt;i&gt;Lab&lt;/i&gt;</span>',
            '&lt;b&gt;Owner&lt;/b&gt;',
            '&lt;b&gt;Participant&lt;/b&gt;',
            '&lt;b&gt;Invitee&lt;/b&gt;',
            '>Early &amp; &lt;i&gt;late&lt;/i&gt;</td>',
        ];
        foreach ($escaped as $text) {
            $this->assertStringContainsString($text, $twig);
        }
    }

    private function registerValidators(SmartyRenderer|TwigRenderer $renderer): void
    {
        // A FakeValidator fails
        $renderer->validators()->Register(id: 'emailformat', validator: new FakeValidator());
        $renderer->validators()->Register(id: 'uniqueemail', validator: new FakeValidator());
    }

    /**
     * @return array<string, mixed>
     */
    private function availabilityVariables(): array
    {
        $slots = [];
        $typesBySpan = [];
        foreach (array_keys(self::SLOT_TYPES) as $row => $layoutId) {
            $span = $row + 1;
            $slot = $this->createStub(IReservationSlot::class);
            $slot->method('PeriodSpan')->willReturn($span);
            $slots[$layoutId] = $slot;
            $typesBySpan[$span] = self::SLOT_TYPES[$layoutId];
        }

        $layout = $this->createStub(IDailyLayout::class);
        $layout->method('GetPeriods')->willReturn([
            self::period(begin: '08:00', end: '09:30', label: 'Early &amp; <i>late</i>'),
            self::period(begin: '09:30', end: '11:00'),
        ]);
        $layout->method('GetLayout')->willReturnCallback(
            static function (Date $date, $resourceId) use ($slots): array {
                $slot = $slots[$resourceId] ?? null;
                if ($slot === null) {
                    return [];
                }

                return $date->Format('Y-m-d') === self::DAY ? [$slot] : [$slot, $slot];
            }
        );

        $factory = $this->createStub(StaticDisplaySlotFactory::class);
        $factory->method('GetFunction')->willReturnCallback(
            static fn (IReservationSlot $slot, $accessAllowed = false): string => $accessAllowed === true
                ? $typesBySpan[$slot->PeriodSpan()]
                : 'displayRestricted'
        );

        return [
            'BoundDates' => [self::date('00:00'), self::date('00:00')->AddDays(1)],
            'DailyLayout' => $layout,
            'DisplaySlotFactory' => $factory,
            'Resources' => [
                new TestResourceDto(id: self::RESOURCE_ID, name: 'Room &amp; <i>Lab</i>'),
                new TestResourceDto(id: self::OTHER_RESOURCE_ID, name: 'Car'),
            ],
            'User' => self::user(id: self::OWNER_ID, firstName: '<b>Owner</b>'),
            'Participants' => [self::user(id: self::PARTICIPANT_ID, firstName: '<b>Participant</b>')],
            'Invitees' => [self::user(id: self::INVITEE_ID, firstName: '<b>Invitee</b>')],
        ];
    }

    private static function user(int $id, string $firstName): UserDto
    {
        return new UserDto(
            userId: $id,
            firstName: $firstName,
            lastName: 'O&#039;Neil',
            emailAddress: 'user' . $id . '@example.com'
        );
    }

    private static function period(string $begin, string $end, string $label = ''): SchedulePeriod
    {
        return new SchedulePeriod(begin: self::date($begin), end: self::date($end), label: $label);
    }

    private static function date(string $time): Date
    {
        return Date::Parse(dateString: self::DAY . ' ' . $time, timezone: self::TIMEZONE);
    }
}
