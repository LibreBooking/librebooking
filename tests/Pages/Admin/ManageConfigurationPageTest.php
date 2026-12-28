<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Admin/ManageConfigurationPage.php');

/**
 * Reads through the real Server, not FakeServer: the behaviour under test is
 * what happens to a field the browser did not post.
 */
class ManageConfigurationPageTest extends TestBase
{
    public function tearDown(): void
    {
        unset(
            $_POST['setting_names'],
            $_POST['app__title|'],
            $_POST['phpmailer__smtp__host|phpmailer'],
            $_POST['uri|ldap'],
            $_POST['version|ldap']
        );

        parent::tearDown();
    }

    public function testASettingThatWasNotPostedIsLeftOut(): void
    {
        // A disabled field is not posted by the browser.
        $_POST['setting_names'] = 'app__title|,phpmailer__smtp__host|phpmailer';
        $_POST['app__title|'] = 'Booking';

        $settings = $this->CreatePage()->GetSubmittedSettings();

        $this->assertCount(1, $settings);
        $this->assertSame('app.title', $settings[0]->Key);
        $this->assertSame('Booking', $settings[0]->Value);
    }

    public function testAnEmptyPostedSettingIsKept(): void
    {
        $_POST['setting_names'] = 'app__title|';
        $_POST['app__title|'] = '';

        $settings = $this->CreatePage()->GetSubmittedSettings();

        $this->assertCount(1, $settings);
        $this->assertSame('', $settings[0]->Value);
    }

    public function testASettingPostedAsAnArrayIsLeftOut(): void
    {
        $_POST['setting_names'] = 'app__title|';
        $_POST['app__title|'] = ['Booking'];

        $this->assertSame([], $this->CreatePage()->GetSubmittedSettings());
    }

    public function testSavingAPluginSettingKeepsTheFileValueOfALockedOne(): void
    {
        // LB_LDAP_URI locks ldap.uri, so the browser posts only the version.
        // Configurator knows only the core keys, so it cannot tell that
        // ldap.uri is set by the environment; leaving it out keeps it.
        $_POST['setting_names'] = 'uri|ldap,version|ldap';
        $_POST['version|ldap'] = '3';

        $newSettings = [];
        foreach ($this->CreatePage()->GetSubmittedSettings() as $setting) {
            // As ManageConfigurationPresenter::Update() maps a plugin file.
            $newSettings[$setting->Key] = $setting->Value;
        }
        $merged = (new Configurator())->BuildConfig(
            currentSettings: ['uri' => 'ldap://ldap.example.com', 'version' => '2'],
            newSettings: $newSettings,
            keepMissingKeys: true
        );

        $this->assertSame(['uri' => 'ldap://ldap.example.com', 'version' => '3'], $merged);
    }

    public function testASubsectionFollowsItsParentSection(): void
    {
        $vars = $this->LoadPage(sections: ['reservation.notify', 'schedule', 'reservation', 'reservation.labels']);

        $this->assertSame(
            ['reservation', 'reservation.labels', 'reservation.notify', 'schedule'],
            array_keys(array: $vars['SectionSettings'])
        );
    }

    public function testPageLoadWithoutSettingsPassesAnEmptyListOfSections(): void
    {
        // The presenter returns before adding settings when the page is disabled.
        $vars = $this->LoadPage(sections: []);

        $this->assertSame([], $vars['SectionSettings']);
    }

    /**
     * Runs PageLoad with the configuration page disabled, so that the presenter
     * adds nothing, and returns what the page hands to the template.
     *
     * @param list<string> $sections Sections added before the page loads
     * @return array<string, mixed>
     */
    private function LoadPage(array $sections): array
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PAGES_CONFIGURATION_ENABLED, value: 'false');
        $page = new class () extends ManageConfigurationPage {
            /** @var array<string, mixed> */
            public array $vars = [];

            public function Set(string $var, mixed $value): void
            {
                $this->vars[$var] = $value;
            }

            protected function Display($templateName)
            {
            }
        };

        foreach ($sections as $section) {
            $page->AddSectionSetting(new ConfigSetting(Key: 'key', Section: $section, Value: 'value'));
        }
        $page->ProcessPageLoad();

        return $page->vars;
    }

    private function CreatePage(): ManageConfigurationPage
    {
        return new class () extends ManageConfigurationPage {
            public function __construct()
            {
                $this->server = new Server();
            }
        };
    }
}
