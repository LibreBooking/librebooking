<?php

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Controls/PopoverEditControl.php');

class PopoverEditControlTest extends TestBase
{
    public function testTheLabelIsPassedToTheEditorAsItsAccessibleName(): void
    {
        $config = $this->renderConfig(
            template: '{control type="PopoverEditControl" FieldId="resourceName_1" FieldValue="Torno"'
            . ' Label={translate key=\'Name\'} PrimaryKey=1 ParameterName="name" SubmitUrl="r.php"}'
        );

        $this->assertSame('Name', $config['label']);
    }

    public function testTheLabelIsOptional(): void
    {
        $config = $this->renderConfig(
            template: '{control type="PopoverEditControl" FieldId="f" PrimaryKey=1'
            . ' ParameterName="name" SubmitUrl="r.php"}'
        );

        $this->assertSame('', $config['label']);
    }

    public function testOnlyTextareaValuesKeepTheirLineBreaks(): void
    {
        $page = new SmartyPage();
        $base = ' PrimaryKey=1 ParameterName="name" SubmitUrl="r.php" FieldValue="Line 1"}';

        $textarea = $page->fetch(
            template: 'string:{control type="PopoverEditControl" FieldId="notes" FieldType="textarea"' . $base
        );
        $text = $page->fetch(template: 'string:{control type="PopoverEditControl" FieldId="name"' . $base);

        $this->assertStringContainsString('class="editable-value editable-value-multiline"', $textarea);
        $this->assertStringNotContainsString('editable-value-multiline', $text);
    }

    public function testTheDisplayedValueIsEscapedWithoutDoubleEncoding(): void
    {
        $page = new SmartyPage();
        $page->assign('value', '<img src=x onerror=alert(1)> R&amp;D');

        $output = $page->fetch(
            template: 'string:{control type="PopoverEditControl" FieldId="f" PrimaryKey=1'
            . ' ParameterName="name" SubmitUrl="r.php" FieldValue=$value}'
        );

        $this->assertStringContainsString(
            '<span id="f" class="editable-value">&lt;img src=x onerror=alert(1)&gt; R&amp;D</span>',
            $output
        );
        $this->assertStringNotContainsString('<img', $output);
    }

    /**
     * @return array<string, mixed> the editor configuration from data-popover-edit
     */
    private function renderConfig(string $template): array
    {
        $page = new SmartyPage();
        $output = $page->fetch('string:' . $template);

        $this->assertSame(1, preg_match('/data-popover-edit="([^"]*)"/', $output, $matches));

        return json_decode(
            json: html_entity_decode(string: $matches[1], flags: ENT_QUOTES),
            associative: true,
            flags: JSON_THROW_ON_ERROR
        );
    }
}
