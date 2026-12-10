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
