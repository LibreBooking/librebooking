<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Admin/ManageAttributesPage.php');

use LibreBooking\Tests\Application\Attribute\AttributeScopeSummaryTest;
use LibreBooking\Domain\Attribute\AttributeCategory;

class AttributeListTemplateTest extends TestBase
{
    public function setUp(): void
    {
        parent::setUp();
        Resources::SetInstance(null);
        Resources::GetInstance()->SetLanguage('en_us');
    }

    public function tearDown(): void
    {
        Resources::SetInstance(null);
        parent::tearDown();
    }

    /**
     * The sentence itself is pinned by AttributeScopeSummaryTest and the dialog's
     * tests/Web/AttributeScopeSummaryTest.cjs; names are admin text and are escaped.
     */
    public function testListShowsTheSummary(): void
    {
        $output = $this->render(attributes: [AttributeScopeSummaryTest::Attribute(
            category: AttributeCategory::Reservation->value,
            scope: '0:resource:1!sep!0:schedule:3!sep!1:group:4',
            descriptions: 'Room A!sep!Main!sep!<b>External</b>',
            viewLevel: 'owner',
            editLevel: 'admin'
        )]);

        $this->assertStringContainsString('<th>Collected</th>', $output);
        $this->assertStringContainsString('in group &lt;b&gt;External&lt;/b&gt;.', $output);
        $this->assertStringNotContainsString('<b>External', $output);
    }

    public function testDataBlobIsValidJson(): void
    {
        $output = $this->render(attributes: [
            AttributeScopeSummaryTest::Attribute(
                category: AttributeCategory::Reservation->value,
                scope: '0:resource:1!sep!0:resource:7!sep!1:group:4',
                descriptions: 'Room "A"</script>!sep!!sep!External',
                viewLevel: 'owner',
                editLevel: 'admin'
            ),
            AttributeScopeSummaryTest::Attribute(category: AttributeCategory::Reservation->value, scope: '', descriptions: '', id: 6),
        ]);

        $this->assertSame(1, preg_match(pattern: '/var attributeList = (.*);$/m', subject: $output, matches: $blob));
        $this->assertStringNotContainsString('</script>', $blob[1]);
        $list = json_decode(json: $blob[1], associative: true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(
            [
                ['resource' => ['ids' => [1, 7], 'names' => ['Room "A"</script>', '#7']]],
                ['group' => ['ids' => [4], 'names' => ['External']]],
            ],
            $list['5']['scope']
        );
        $this->assertSame('owner', $list['5']['viewLevel']);
        $this->assertSame('admin', $list['5']['editLevel']);
        $this->assertSame(false, $list['5']['required']);
        $this->assertSame('Badge', $list['5']['label']);
        $this->assertSame([], $list['6']['scope']);
    }

    /**
     * @param CustomAttribute[] $attributes
     */
    private function render(array $attributes): string
    {
        $page = new ManageAttributesPage();
        $page->SetCategory(AttributeCategory::Reservation->value);
        ob_start();
        try {
            $page->BindAttributes($attributes);
        } finally {
            $output = (string)ob_get_clean();
        }

        return $output;
    }
}
