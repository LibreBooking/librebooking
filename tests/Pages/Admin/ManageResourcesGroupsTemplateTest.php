<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Domain/namespace.php');

class ManageResourcesGroupsTemplateTest extends TestBase
{
    public function testGroupNamesAreEscapedWithoutDoubleEncodingStoredEntities(): void
    {
        // Names saved from the admin pages are stored entity-encoded; anything stored another way
        // must still be shown as text.
        $groups = [
            7 => new ResourceGroup(id: 7, name: 'Children&#039;s Library &quot;Reading Room&quot; &amp; Annex'),
            8 => new ResourceGroup(id: 8, name: 'R&D Lab <Building 3/4>'),
            10 => new ResourceGroup(id: 10, name: 'Projector <img src=x onerror=alert(1)>'),
        ];

        $resource = new FakeBookableResource(resourceId: 1, name: 'Room');
        $resource->SetResourceGroupIds(array_keys($groups));

        $xpath = $this->render(resource: $resource, groups: $groups);

        $spans = $xpath->query(expression: '//span[@class="resourceGroupId"]');
        $this->assertNotFalse($spans);
        $names = [];
        foreach ($spans as $span) {
            $names[] = $span->textContent;
        }

        $this->assertSame(
            [
                'Children\'s Library "Reading Room" & Annex',
                'R&D Lab <Building 3/4>',
                'Projector <img src=x onerror=alert(1)>',
            ],
            $names
        );

        // Each name is a single text node: nothing in it was parsed as markup.
        $markup = $xpath->query(expression: '//span[@class="resourceGroupId"]/*');
        $this->assertNotFalse($markup);
        $this->assertCount(0, $markup);
    }

    /**
     * @param ResourceGroup[] $groups
     */
    private function render(BookableResource $resource, array $groups): DOMXPath
    {
        $page = new SmartyPage();
        $page->assign(tpl_var: 'resource', value: $resource);
        $page->assign(tpl_var: 'ResourceGroupList', value: $groups);

        $document = new DOMDocument();
        $document->loadHTML(
            source: '<meta charset="utf-8">'
                . $page->fetch(template: 'Admin/Resources/manage_resources_groups.tpl'),
            options: LIBXML_NOERROR
        );

        return new DOMXPath(document: $document);
    }
}
