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

    public function testASuggestedUserIsOnlyRequiredWhenAsked(): void
    {
        $base = '{control type="PopoverEditControl" FieldId="f" PrimaryKey=1 ParameterName="name"'
            . ' SubmitUrl="r.php" AutocompleteUrl="autocomplete.php?type=user"';

        $suggested = $this->renderConfig(template: $base . '}');
        $required = $this->renderConfig(template: $base . ' RequireSuggestion=true}');

        $this->assertSame('autocomplete.php?type=user', $suggested['autocompleteUrl']);
        $this->assertFalse($suggested['requireSuggestion']);
        $this->assertTrue($required['requireSuggestion']);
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
        $page->assign(tpl_var: 'value', value: '<img src=x onerror=alert(1)> R&amp;D');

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

    public function testAnEmptyValueShowsTheEmptyText(): void
    {
        $page = new SmartyPage();
        $base = '{control type="PopoverEditControl" FieldId="f" PrimaryKey=1 ParameterName="name"'
            . ' SubmitUrl="r.php" EmptyText="<none>"';

        $empty = $page->fetch(template: 'string:' . $base . ' FieldValue=""}');
        $emptyHtml = $page->fetch(template: 'string:' . $base . ' FieldValue="" DisplayHtml=true}');
        $filled = $page->fetch(template: 'string:' . $base . ' FieldValue="Torno"}');

        $this->assertStringContainsString('<span id="f" class="editable-value">&lt;none&gt;</span>', $empty);
        $this->assertStringContainsString('<div id="f" class="editable-value ">&lt;none&gt;</div>', $emptyHtml);
        $this->assertStringContainsString('<span id="f" class="editable-value">Torno</span>', $filled);
    }

    public function testSelectsAndCheckboxesShowTheTextOfTheStoredChoice(): void
    {
        $page = new SmartyPage();
        $page->assign(tpl_var: 'options', value: ['0' => 'No', '1' => 'Yes']);
        $page->assign(tpl_var: 'checkboxOptions', value: ['1' => 'Enabled']);
        $base = '{control type="PopoverEditControl" FieldId="f" PrimaryKey=1 ParameterName="name"'
            . ' SubmitUrl="r.php" EmptyText="-"';

        $select = $page->fetch(
            template: 'string:' . $base . ' FieldType="select" Options=$options FieldValue="1"}'
        );
        $unknownChoice = $page->fetch(
            template: 'string:' . $base . ' FieldType="select" Options=$options FieldValue="7"}'
        );
        $explicit = $page->fetch(
            template: 'string:' . $base . ' FieldType="select" Options=$options FieldValue="1" DisplayValue="Sí"}'
        );
        $checked = $page->fetch(
            template: 'string:' . $base . ' FieldType="checkbox" Options=$checkboxOptions FieldValue="1"}'
        );
        $unchecked = $page->fetch(
            template: 'string:' . $base . ' FieldType="checkbox" Options=$checkboxOptions FieldValue="0"}'
        );

        $this->assertStringContainsString('class="editable-value">Yes</span>', $select);
        $this->assertStringContainsString('class="editable-value">7</span>', $unknownChoice);
        $this->assertStringContainsString('class="editable-value">Sí</span>', $explicit);
        $this->assertStringContainsString('class="editable-value">Enabled</span>', $checked);
        $this->assertStringContainsString('class="editable-value">-</span>', $unchecked);
    }

    public function testTheTriggerIsANativeButton(): void
    {
        $page = new SmartyPage();

        $output = $page->fetch(
            template: 'string:{control type="PopoverEditControl" FieldId="f" PrimaryKey=1'
            . ' ParameterName="name" SubmitUrl="r.php"}'
        );

        // Links are not activated by Space, and the editor only listens for clicks
        $this->assertStringContainsString('<button type="button" id="f_edit_btn" ', $output);
        $this->assertStringNotContainsString('role="button"', $output);
    }

    public function testTheTriggerIsNamedAfterItsField(): void
    {
        $page = new SmartyPage();
        $base = ' PrimaryKey=1 ParameterName="name" SubmitUrl="r.php"}';
        // Custom attribute labels are stored entity-encoded
        $page->assign(tpl_var: 'label', value: 'R&amp;D <b>');

        $named = $page->fetch(template: 'string:{control type="PopoverEditControl" FieldId="f" Label=$label' . $base);
        $unnamed = $page->fetch(template: 'string:{control type="PopoverEditControl" FieldId="g"' . $base);

        $this->assertStringContainsString('aria-label="Edit R&amp;D &lt;b&gt;"', $named);
        $this->assertStringContainsString('aria-label="Edit"', $unnamed);
    }

    /**
     * @return array<string, mixed> the editor configuration from data-popover-edit
     */
    private function renderConfig(string $template): array
    {
        $page = new SmartyPage();
        $output = $page->fetch('string:' . $template);

        $this->assertSame(
            1,
            preg_match(pattern: '/data-popover-edit="([^"]*)"/', subject: $output, matches: $matches)
        );

        return json_decode(
            json: html_entity_decode(string: $matches[1], flags: ENT_QUOTES),
            associative: true,
            flags: JSON_THROW_ON_ERROR
        );
    }
}
