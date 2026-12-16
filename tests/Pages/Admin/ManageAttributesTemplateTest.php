<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Domain/namespace.php');
require_once(ROOT_DIR . 'Presenters/Admin/ManageAttributesPresenter.php');

/**
 * The whole page needs too much set up to render here, so this renders the
 * edit dialog of the template on its own.
 */
class ManageAttributesTemplateTest extends TestBase
{
    private const TEMPLATE = 'tpl/Admin/Attributes/manage_attributes.tpl';
    private const EDIT_FORM = '/<form id="editAttributeForm".*?<\/form>/s';

    public function testEditDialogNamesEveryType(): void
    {
        $template = file_get_contents(filename: ROOT_DIR . self::TEMPLATE);
        $this->assertSame(
            1,
            preg_match(pattern: self::EDIT_FORM, subject: $template, matches: $matches),
            'edit form not found in ' . self::TEMPLATE
        );

        // A label per type, so that a type added without a label in the dialog is missed
        $types = [];
        foreach ((new ReflectionClass(objectOrClass: CustomAttributeTypes::class))->getConstants() as $name => $type) {
            $types[$type] = $name;
        }
        $page = new SmartyPage();
        $page->assign(tpl_var: 'Types', value: $types);

        $document = new DOMDocument();
        $document->loadHTML(source: $page->fetch(template: 'string:' . $matches[0]), options: LIBXML_NOERROR);
        $xpath = new DOMXPath(document: $document);

        $labels = [];
        foreach ($xpath->query(expression: '//span[@class="editAttributeType"]') ?: [] as $span) {
            $this->assertInstanceOf(DOMElement::class, $span);
            $labels[$span->getAttribute(qualifiedName: 'id')] = $span->textContent;
        }

        // The tests do not load the language files, so each label is its key.
        $expected = [];
        foreach ($types as $type => $name) {
            $expected['editType' . $type] = $name;
        }
        ksort($expected);
        ksort($labels);
        $this->assertSame($expected, $labels);
    }
}
