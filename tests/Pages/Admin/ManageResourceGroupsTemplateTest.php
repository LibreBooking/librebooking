<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Admin/ManageResourceGroupsPage.php');
// The template reads the action names from ManageResourceGroupsActions.
require_once(ROOT_DIR . 'Presenters/Admin/ManageResourceGroupsPresenter.php');

class ManageResourceGroupsTemplateTest extends TestBase
{
    public function testResourceNameIsEscapedWithoutDoubleEncodingStoredEntities(): void
    {
        // Names saved from the admin pages are stored entity-encoded; names saved through the API
        // are stored as typed.
        $resources = [
            new FakeBookableResource(
                resourceId: 1,
                name: 'Children&#039;s Library &quot;Reading Room&quot; &amp; Annex'
            ),
            new FakeBookableResource(resourceId: 2, name: 'Lab <B> & "Clean Room" (Bldg. 3/4)'),
            new FakeBookableResource(resourceId: 3, name: 'Projector <img src=x onerror=alert(1)>'),
        ];

        $xpath = $this->render(resources: $resources);

        $names = $xpath->query(expression: '//li[@resource-id]/span[contains(concat(" ", @class, " "), " resource-name ")]');
        $this->assertNotFalse($names);
        $this->assertCount(3, $names);
        $this->assertSame('Children\'s Library "Reading Room" & Annex', $names->item(index: 0)->textContent);
        $this->assertSame('Lab <B> & "Clean Room" (Bldg. 3/4)', $names->item(index: 1)->textContent);
        $this->assertSame('Projector <img src=x onerror=alert(1)>', $names->item(index: 2)->textContent);

        // Each name is a single text node: nothing in it was parsed as markup.
        $markup = $xpath->query(expression: '//ul[@id="resource-list-items"]//span[contains(concat(" ", @class, " "), " resource-name ")]/*');
        $this->assertNotFalse($markup);
        $this->assertCount(0, $markup);
    }

    public function testSearchResultsAreAnnouncedToScreenReaders(): void
    {
        $xpath = $this->render(resources: [new FakeBookableResource(resourceId: 1, name: 'Room')]);

        // The resource list's counter changes as the search is typed.
        $this->assertSame(1, $xpath->query(expression: '//*[@id="resource-list-count"][@role="status"]')->length);

        // The dialog's "no results" message is shown and hidden inside a region that stays in
        // place: a status region that is itself hidden and shown is not reliably announced.
        $this->assertSame(
            1,
            $xpath->query(expression: '//*[@role="status"]/*[@id="groupResourcesEmpty"]')->length
        );
    }

    public function testHelpExplainsWhatGroupsAreForAndNamesTheUngroupedLabel(): void
    {
        $xpath = $this->render(resources: []);

        $purpose = $xpath->query(expression: '//*[@id="help"]//p')->item(index: 0);
        $this->assertNotNull($purpose);
        // The test translations print the key followed by its arguments. This page does not show
        // the root "All" group: resources outside every group are only marked in the resource list.
        $this->assertSame('ResourceGroupPurposeNotInAnyGroup', $purpose->textContent);

        $steps = $xpath->query(expression: '//*[@id="help"]//ul/li');
        $this->assertSame(['ResourceGroupHelp1', 'ResourceGroupHelp2', 'ResourceGroupHelp3'], array_map(
            static fn (DOMNode $step): string => $step->textContent,
            iterator_to_array($steps)
        ));
    }

    public function testHelpIsNotAnnouncedAsAnAlert(): void
    {
        $xpath = $this->render(resources: []);

        // The help is static text: an alert role would make screen readers read it out on load.
        $this->assertSame(0, $xpath->query(expression: '//*[@id="help"][@role]')->length);
    }

    public function testSaveErrorsAreAnnouncedToScreenReaders(): void
    {
        $xpath = $this->render(resources: []);

        // The script fills this in when a request fails; it starts hidden and empty.
        $this->assertSame(1, $xpath->query(expression: '//*[@id="globalError"][@role="alert"]')->length);
    }

    public function testResourcesDialogKeepsTheSearchAndFilterOutOfTheScrollingBody(): void
    {
        $xpath = $this->render(resources: []);
        $dialog = '//*[@id="groupResourcesDialog"]//*[contains(@class, "modal-content")]';

        // A direct child of the dialog's content, beside the body rather than inside it.
        $this->assertSame(
            1,
            $xpath->query(
                expression: $dialog . '/*[contains(@class, "group-resources-toolbar")]//*[@id="groupResourcesSearch"]'
            )->length
        );
        $this->assertSame(
            0,
            $xpath->query(expression: $dialog . '/*[contains(@class, "modal-body")]//*[@id="groupResourcesSearch"]')->length
        );

        // The filter is a named group of radio buttons, each with its own label.
        $this->assertSame(
            1,
            $xpath->query(expression: '//*[@role="group"][@aria-label][.//input[@name="groupResourcesFilter"]]')->length
        );
        $filters = $xpath->query(expression: '//input[@name="groupResourcesFilter"]');
        $this->assertNotFalse($filters);
        $this->assertCount(3, $filters);
        foreach ($filters as $filter) {
            $this->assertInstanceOf(DOMElement::class, $filter);
            $id = $filter->getAttribute(qualifiedName: 'id');
            $this->assertSame(1, $xpath->query(expression: '//label[@for="' . $id . '"]')->length, $id);
        }
    }

    public function testIconsAreHiddenFromScreenReaders(): void
    {
        $xpath = $this->render(resources: []);

        $icons = $xpath->query(expression: '//*[@id="manage-resource-groups-container"]//i[contains(@class, "bi-")]');
        $this->assertNotFalse($icons);
        $this->assertGreaterThan(0, $icons->length);
        foreach ($icons as $icon) {
            $this->assertInstanceOf(DOMElement::class, $icon);
            $this->assertSame('true', $icon->getAttribute(qualifiedName: 'aria-hidden'), $icon->getAttribute(qualifiedName: 'class'));
        }
    }

    /**
     * @param BookableResource[] $resources
     */
    private function render(array $resources): DOMXPath
    {
        $page = new SmartyPage();
        $page->assign(tpl_var: 'Resources', value: $resources);
        $page->assign(tpl_var: 'ResourceGroups', value: '[]');

        $document = new DOMDocument();
        // FakeResources has no charset, so the page declares an empty one, and newer libxml
        // versions then drop plain text nodes.
        $document->loadHTML(
            source: '<meta charset="utf-8">'
                . $page->fetch(template: 'Admin/Resources/manage_resource_groups.tpl'),
            options: LIBXML_NOERROR
        );

        return new DOMXPath(document: $document);
    }
}
