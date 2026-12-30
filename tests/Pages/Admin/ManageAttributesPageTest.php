<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Admin/ManageAttributesPage.php');

class ManageAttributesPageTest extends TestBase
{
    public function testReadsTheForm(): void
    {
        $this->fakeServer->SetForm(FormKeys::ATTRIBUTE_SCOPE, [
            '0' => ['resource' => ['1', 'abc', '2'], 'schedule' => ['3']],
            '2' => ['user' => []],
            '3' => ['group' => ['', 'x']],
            '5' => ['group' => ['4'], 'user' => []],
        ]);
        $this->fakeServer->SetForm(FormKeys::ATTRIBUTE_ASK, 'when');
        $this->fakeServer->SetForm(FormKeys::ATTRIBUTE_VIEW_LEVEL, 'owner');
        $this->fakeServer->SetForm(FormKeys::ATTRIBUTE_EDIT_LEVEL, 'admin');
        $page = $this->CreatePage();

        // cases without a chosen entity are dropped
        $this->assertSame([[['dimension' => 'resource', 'ids' => [1, 2]], ['dimension' => 'schedule', 'ids' => [3]]], [['dimension' => 'group', 'ids' => [4]]]], $page->GetScopeCases());
        $this->assertSame('when', $page->GetAsk());
        $this->assertSame('owner', $page->GetViewLevel());
        $this->assertSame('admin', $page->GetEditLevel());
    }

    public function testNothingSubmittedIsNoCaseAndNoAnswer(): void
    {
        $page = $this->CreatePage();

        $this->assertSame([], $page->GetScopeCases());
        $this->assertSame('', $page->GetAsk());
        $this->assertNull($page->GetViewLevel());
        $this->assertNull($page->GetEditLevel());
    }

    public function testSortOrderAndAttributeIdAreParsedAsIntegers(): void
    {
        $this->fakeServer->SetForm(FormKeys::ATTRIBUTE_SORT_ORDER, '5');
        $this->fakeServer->SetQuerystring(QueryStringKeys::ATTRIBUTE_ID, '1091');
        $page = $this->CreatePage();

        $this->assertSame(5, $page->GetSortOrder());
        $this->assertSame(1091, $page->GetAttributeId());
    }

    public function testEmptySortOrderIsNull(): void
    {
        $this->fakeServer->SetForm(FormKeys::ATTRIBUTE_SORT_ORDER, '');

        $this->assertNull($this->CreatePage()->GetSortOrder());
    }

    private function CreatePage(): ManageAttributesPage
    {
        return new class () extends ManageAttributesPage {
            public function __construct()
            {
                $this->server = ServiceLocator::GetServer();
            }
        };
    }
}
