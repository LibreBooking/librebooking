<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Domain/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');

class AttributeControlTemplatesTest extends TestBase
{
    private const FIXTURES = __DIR__ . '/fixtures/attribute-control/';

    /**
     * Each type in each mode, with a value, required and with a description.
     *
     * @return array<string, array{int, string, string}>
     */
    public static function modes(): array
    {
        $types = [
            'checkbox' => [CustomAttributeTypes::CHECKBOX, '1'],
            'date' => [CustomAttributeTypes::DATETIME, '2026-12-17 10:30:00'],
            'multi-line' => [CustomAttributeTypes::MULTI_LINE_TEXTBOX, "first <line>\nsecond"],
            'select' => [CustomAttributeTypes::SELECT_LIST, 'green'],
            'single-line' => [CustomAttributeTypes::SINGLE_LINE_TEXTBOX, 'A "quoted" <value>'],
        ];
        $modes = [
            'edit' => '',
            'readonly' => 'readonly=true',
            'tooltip' => 'readonly=true tooltip=true',
            'search' => 'searchmode=true',
        ];

        $cases = [];
        foreach ($types as $typeName => [$type, $value]) {
            foreach ($modes as $modeName => $params) {
                $cases["$typeName-$modeName"] = [$type, $value, $params];
            }
        }

        return $cases;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('modes')]
    public function testTheControlRendersAsBefore(int $type, string $value, string $params): void
    {
        $name = $this->dataName();
        $output = $this->renderControl(type: $type, value: $value, params: $params);

        $this->assertSame(
            self::Normalized(html: (string) file_get_contents(self::FIXTURES . "$name.html")),
            self::Normalized(html: $output),
            "Markup changed: $name"
        );
    }

    /**
     * The markup with each line trimmed and runs of spaces and tabs
     * collapsed: indentation is not part of what the snapshots pin. An
     * inline script is kept, but not its code (the date picker setup).
     */
    private static function Normalized(string $html): string
    {
        $html = preg_replace(pattern: '#<script>.*?</script>#s', replacement: '<script></script>', subject: $html);
        $lines = array_map(
            callback: static fn (string $line): string => trim(preg_replace(pattern: '/[ \t]+/', replacement: ' ', subject: $line)),
            array: explode(separator: "\n", string: $html),
        );

        return rtrim(implode(separator: "\n", array: $lines), characters: "\n");
    }

    public function testWithoutAValueNothingIsSelected(): void
    {
        $checkbox = $this->renderControl(type: CustomAttributeTypes::CHECKBOX, value: null, params: 'searchmode=true');
        $select = $this->renderControl(type: CustomAttributeTypes::SELECT_LIST, value: null, params: '');

        $this->assertStringNotContainsString('selected', $checkbox);
        $this->assertStringNotContainsString('selected', $select);
    }

    public function testSelectOptionsAreShownAsText(): void
    {
        $output = $this->renderControl(type: CustomAttributeTypes::SELECT_LIST, value: '', params: '', label: 'Colour', options: '<i>red</i>,"green"');

        $this->assertStringNotContainsString('<i>red</i>', $output);
        $this->assertStringContainsString('<option value="&lt;i&gt;red&lt;/i&gt;"', $output);
        $this->assertStringContainsString('<option value="&quot;green&quot;"', $output);
    }

    public function testAnUntickedCheckboxSubmitsABlank(): void
    {
        $output = $this->renderControl(type: CustomAttributeTypes::CHECKBOX, value: null, params: '');

        // the browser sends the checkbox's value after the hidden blank, so a ticked box wins
        $this->assertMatchesRegularExpression(
            '/<input type="hidden" name="([^"]+)" value="" \/>\s*<input type="checkbox" value="1" id="[^"]+" name="\1"/',
            $output
        );
    }

    private function renderControl(
        int $type,
        ?string $value,
        string $params,
        string $label = 'Badge <b>',
        ?string $options = 'red,green,<blue>'
    ): string {
        $attribute = new CustomAttribute(
            id: 4,
            label: $label,
            type: $type,
            category: CustomAttributeCategory::USER,
            regex: null,
            required: true,
            possibleValues: $options,
            sortOrder: 1
        );
        $attribute->WithDescription(description: 'Help <text>');

        // FakeResources::GetMonths() returns a string; the date picker setup implodes an array.
        Resources::SetInstance(new class () extends FakeResources {
            public function GetMonths($key)
            {
                return ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
            }

            public function GetDateFormat($key)
            {
                return 'Y-m-d';
            }
        });

        $page = new SmartyPage();
        $page->assign(tpl_var: 'attribute', value: $attribute);
        $page->assign(tpl_var: 'value', value: $value);

        return $page->fetch(template: 'string:{control type="AttributeControl" attribute=$attribute value=$value namePrefix="p" idPrefix="i" class="extra" ' . $params . '}');
    }
}
