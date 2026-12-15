<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Ajax/ResourceDetailsPage.php');

class ResourceDetailsPageTest extends TestBase
{
    public function testPopupIsDisplayedLikeOtherPages(): void
    {
        // The fake database has no rows, so the resource is an empty one
        $page = new class () extends ResourceDetailsPage {
            public ?string $DisplayedTemplate = null;

            protected function Display($templateName)
            {
                $this->DisplayedTemplate = $templateName;
            }
        };

        ob_start();
        try {
            $page->PageLoad();
            $direct = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $this->assertSame('Ajax/resource_popup.tpl', $page->DisplayedTemplate);
        $this->assertSame('', $direct, 'nothing is displayed without Display()');
    }
}
