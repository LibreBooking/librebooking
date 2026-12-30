<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use CustomAttribute;
use Date;
use FakeValidator;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeType;
use PHPUnit\Framework\Attributes\DataProvider;
use ReservationItemView;
use SmartyRenderer;
use TwigRenderer;

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'Pages/Ajax/AutoCompletePage.php');
require_once(ROOT_DIR . 'Presenters/ProfilePresenter.php');
require_once(ROOT_DIR . 'tests/fakes/FakeValidator.php');

/**
 * The pages of the menu "My Account": profile, password, notification
 * preferences and open invitations.
 */
class MyAccountGoldenTest extends GoldenTemplateTestCase
{
    private const TIMEZONE = 'America/New_York';

    private const PASSWORD_VALIDATORS = ['currentpassword', 'passwordmatch', 'passwordcomplexity'];

    private bool $isPasswordValid = true;

    protected function setUp(): void
    {
        parent::setUp();

        $_SERVER['SCRIPT_NAME'] = '/Web/a"b&c.php';
    }

    protected function smartyRenderer(): SmartyRenderer
    {
        $renderer = parent::smartyRenderer();
        foreach (self::PASSWORD_VALIDATORS as $id) {
            $renderer->validators()->Register(id: $id, validator: $this->passwordValidator());
        }

        return $renderer;
    }

    protected function twigRenderer(): TwigRenderer
    {
        $renderer = parent::twigRenderer();
        foreach (self::PASSWORD_VALIDATORS as $id) {
            $renderer->validators()->Register(id: $id, validator: $this->passwordValidator());
        }

        return $renderer;
    }

    /**
     * @param array<string, mixed> $vars
     */
    #[DataProvider('profilePages')]
    public function testProfile(array $vars): void
    {
        $this->assertEnginesMatch(templateName: 'MyAccount/profile', vars: $vars + self::profileVariables());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function profilePages(): array
    {
        return [
            'nothing can be changed' => [[]],
            'everything can be changed' => [self::everyChangeAllowed()],
            'required fields' => [self::everyChangeAllowed() + [
                'RequirePhone' => true,
                'RequireOrganization' => true,
                'RequirePosition' => true,
            ]],
            'attribute' => [['Attributes' => [self::attribute(readonly: false)]]],
            'read-only attribute' => [['Attributes' => [self::attribute(readonly: true)]]],
        ];
    }

    public function testAReadOnlyAttributeIsShownWithoutAField(): void
    {
        $output = $this->twigRenderer()->render(
            templateName: 'MyAccount/profile.twig',
            vars: ['Attributes' => [self::attribute(readonly: true)]] + self::profileVariables()
        );

        $this->assertStringContainsString('blue &amp; green', $output);
        $this->assertStringNotContainsString('psiattribute[1]', $output);
    }

    /**
     * A required attribute with a value.
     *
     * @return array{definition: CustomAttribute, value: ?string, readonly: bool}
     */
    private static function attribute(bool $readonly): array
    {
        return ['definition' => new CustomAttribute(
            id: 1,
            label: 'Size &amp; color',
            type: AttributeType::SingleLineText->value,
            category: AttributeCategory::User->value,
            regex: '',
            required: true,
            possibleValues: '',
            sortOrder: 1
        ), 'value' => 'blue & green', 'readonly' => $readonly];
    }

    public function testFormShowsTheProfile(): void
    {
        $output = $this->twigRenderer()->render(
            templateName: 'MyAccount/profile.twig',
            vars: self::everyChangeAllowed() + self::profileVariables()
        );

        $this->assertStringContainsString('value="O&#039;Neil &amp; &lt;b&gt;"', $output);
        $this->assertStringContainsString('action="/Web/a&quot;b&amp;c.php"', $output);
    }

    /**
     * @param array<string, mixed> $vars
     */
    #[DataProvider('passwordPages')]
    public function testPassword(array $vars, bool $isValid): void
    {
        $this->isPasswordValid = $isValid;

        $this->assertEnginesMatch(templateName: 'MyAccount/password', vars: $vars + self::pageVariables());
    }

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function passwordPages(): array
    {
        return [
            'form' => [['AllowPasswordChange' => true], true],
            'wrong password' => [['AllowPasswordChange' => true], false],
            'password was changed' => [['AllowPasswordChange' => true, 'ResetPasswordSuccess' => true], true],
            'password cannot be changed' => [['AllowPasswordChange' => false], true],
        ];
    }

    /**
     * @param array<string, mixed> $vars
     */
    #[DataProvider('notificationPages')]
    public function testNotificationPreferences(array $vars): void
    {
        $preferences = [
            'EmailEnabled' => true,
            'Created' => false,
            'Updated' => false,
            'Deleted' => false,
            'Approved' => false,
            'ParticipantChanged' => false,
            'SeriesEnding' => false,
        ];

        $this->assertEnginesMatch(
            templateName: 'MyAccount/notification-preferences',
            vars: $vars + $preferences + self::pageVariables()
        );
    }

    /**
     * One event at a time, so that a mixed up name fails the test.
     *
     * @return array<string, array{array<string, mixed>}>
     */
    public static function notificationPages(): array
    {
        return [
            'e-mail is switched off' => [['EmailEnabled' => false]],
            'preferences were saved' => [['PreferencesUpdated' => true]],
            'created' => [['Created' => true]],
            'updated' => [['Updated' => true]],
            'deleted' => [['Deleted' => true]],
            'approved' => [['Approved' => true]],
            'participation changed' => [['ParticipantChanged' => true]],
            'series ending' => [['SeriesEnding' => true]],
        ];
    }

    /**
     * @param array<string, mixed> $vars
     */
    #[DataProvider('invitationPages')]
    public function testInvitations(array $vars): void
    {
        $this->assertEnginesMatch(
            templateName: 'MyAccount/participation',
            vars: $vars + ['Timezone' => self::TIMEZONE] + self::pageVariables()
        );
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invitationPages(): array
    {
        return [
            'none' => [['Reservations' => []]],
            'titles' => [['Reservations' => [
                self::reservation(title: 'Tom &amp; <b>Jerry</b>'),
                self::reservation(title: ''),
                self::reservation(title: '0'),
            ]]],
        ];
    }

    public function testErrorOfAnInvitationIsShown(): void
    {
        $vars = [
            'ActionResult' => 'A &amp; <b>B</b> is full',
            'Reservations' => [],
            'Timezone' => self::TIMEZONE,
        ] + self::pageVariables();

        $this->assertEnginesMatch(templateName: 'MyAccount/participation', vars: $vars);
        $this->assertStringContainsString(
            '<div>A &amp; &lt;b&gt;B&lt;/b&gt; is full</div>',
            $this->twigRenderer()->render(templateName: 'MyAccount/participation.twig', vars: $vars)
        );
    }

    public function testInvitationIsEscapedByBothEngines(): void
    {
        $vars = ['Reservations' => [self::reservation(title: 'Title')], 'Timezone' => self::TIMEZONE] + self::pageVariables();

        $smarty = $this->smartyRenderer()->render(templateName: 'MyAccount/participation.tpl', vars: $vars);
        $twig = $this->twigRenderer()->render(templateName: 'MyAccount/participation.twig', vars: $vars);

        foreach ([$smarty, $twig] as $output) {
            $this->assertStringContainsString('Room &amp; &lt;i&gt;Lab&lt;/i&gt;', $output);
            $this->assertStringContainsString('referenceNumber="ref&quot;1"', $output);
        }
    }

    private function passwordValidator(): FakeValidator
    {
        $validator = new FakeValidator();
        $validator->_IsValid = $this->isPasswordValid;

        return $validator;
    }

    private static function reservation(string $title): ReservationItemView
    {
        $reservation = new ReservationItemView(
            referenceNumber: 'ref"1',
            startDate: Date::Parse(dateString: '2026-03-06 14:00', timezone: 'UTC'),
            endDate: Date::Parse(dateString: '2026-03-06 15:30', timezone: 'UTC'),
            resourceName: 'Room &amp; <i>Lab</i>',
            title: $title
        );
        $reservation->OwnerFirstName = 'Ann';
        $reservation->OwnerLastName = 'O&#039;Neil';

        return $reservation;
    }

    /**
     * @return array<string, bool>
     */
    private static function everyChangeAllowed(): array
    {
        return [
            'AllowUsernameChange' => true,
            'AllowEmailAddressChange' => true,
            'AllowNameChange' => true,
            'AllowPhoneChange' => true,
            'AllowOrganizationChange' => true,
            'AllowPositionChange' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function profileVariables(): array
    {
        return [
            'AllowUsernameChange' => false,
            'AllowEmailAddressChange' => false,
            'AllowNameChange' => false,
            'AllowPhoneChange' => false,
            'AllowOrganizationChange' => false,
            'AllowPositionChange' => false,
            'RequirePhone' => false,
            'RequireOrganization' => false,
            'RequirePosition' => false,
            'Username' => 'ann',
            'Email' => 'ann@example.com',
            'FirstName' => 'Ann',
            'LastName' => 'O&#039;Neil & <b>',
            'Phone' => '555-1234',
            'Organization' => 'Smith &amp; Sons',
            'Position' => 'R&D',
            'HomepageValues' => [1, 2],
            'HomepageOutput' => ['Dashboard', 'Schedule'],
            'Homepage' => 2,
            'TimezoneValues' => [self::TIMEZONE, 'UTC'],
            'TimezoneOutput' => [self::TIMEZONE, 'UTC'],
            'Timezone' => 'UTC',
            'Attributes' => [],
        ] + self::pageVariables();
    }
}
