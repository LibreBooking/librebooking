<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/CalendarPage.php');

class CommonCalendarPageTest extends TestBase
{
    public function testResourceGroupsJsonCannotEndTheInlineScript(): void
    {
        $name = 'Lab </script><!--<script> & "A" \'B\'';
        $tree = new ResourceGroupTree();
        // The page leaves out the first group, the default "all resources" root.
        $tree->AddGroup(new ResourceGroup(id: 0, name: 'All'));
        $tree->AddGroup(new ResourceGroup(id: 7, name: $name));
        $filters = new CalendarFilters(
            schedules: [],
            resources: [],
            selectedScheduleId: null,
            selectedResourceId: null,
            resourceGroupTree: $tree
        );

        $page = new class () extends CalendarPage {
            public function __construct()
            {
                $this->smarty = new SmartyPage();
            }

            public function Var(string $name): mixed
            {
                return $this->smarty->getTemplateVars($name);
            }
        };

        $page->BindFilters($filters);

        $json = $page->Var('ResourceGroupsAsJson');
        $this->assertIsString($json);
        foreach (['<', '>', '&', "'", '"A"'] as $unsafe) {
            $this->assertStringNotContainsString($unsafe, $json);
        }
        $this->assertSame($name, json_decode(json: $json, associative: true, flags: JSON_THROW_ON_ERROR)[0]['name']);
    }
}
