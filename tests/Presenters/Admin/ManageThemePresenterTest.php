<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Admin/ManageThemePage.php');

class ManageThemePresenterTest extends TestBase
{
    private string $uploadDir;
    private ManageThemePresenter $presenter;

    public function setUp(): void
    {
        parent::setUp();
        $this->uploadDir = sys_get_temp_dir() . '/theme-upload-' . bin2hex(random_bytes(length: 4));
        mkdir(directory: $this->uploadDir);
        $this->fakeConfig->SetKey(ConfigKeys::UPLOAD_IMAGE_DIRECTORY, $this->uploadDir);
        $this->presenter = new ManageThemePresenter(page: $this->createMock(ManageThemePage::class));
    }

    public function teardown(): void
    {
        array_map(unlink(...), glob(pattern: $this->uploadDir . '/*'));
        rmdir(directory: $this->uploadDir);
        parent::teardown();
    }

    public function testRemoveLogoKeepsTheNewLogoWhenItsPathIsSpelledDifferently(): void
    {
        touch(filename: $this->uploadDir . '/custom-logo.svg');
        touch(filename: $this->uploadDir . '/custom-logo.png');

        $this->presenter->RemoveLogo(keep: $this->uploadDir . '/./custom-logo.svg');

        $this->assertFileExists($this->uploadDir . '/custom-logo.svg');
        $this->assertFileDoesNotExist($this->uploadDir . '/custom-logo.png');
    }

    public function testRemoveFaviconKeepsTheNewFaviconWhenItsPathIsSpelledDifferently(): void
    {
        touch(filename: $this->uploadDir . '/custom-favicon.svg');
        touch(filename: $this->uploadDir . '/custom-favicon.ico');

        $this->presenter->RemoveFavicon(keep: $this->uploadDir . '/./custom-favicon.svg');

        $this->assertFileExists($this->uploadDir . '/custom-favicon.svg');
        $this->assertFileDoesNotExist($this->uploadDir . '/custom-favicon.ico');
    }
}
