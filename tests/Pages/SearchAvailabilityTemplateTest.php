<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Common/namespace.php');

/**
 * The whole search form needs too much set up to render here, so this renders
 * the resource list of the template on its own.
 */
class SearchAvailabilityTemplateTest extends TestBase
{
    private const TEMPLATE = 'tpl/SearchAvailability/search-availability.tpl';
    private const RESOURCE_LIST = '/<select id="resourceGroups".*?<\/select>/s';

    public function testEscapesTheResourceNameInTheResourceList(): void
    {
        $template = file_get_contents(filename: ROOT_DIR . self::TEMPLATE);
        $this->assertSame(
            1,
            preg_match(pattern: self::RESOURCE_LIST, subject: $template, matches: $matches),
            'resource list not found in ' . self::TEMPLATE
        );

        $page = new SmartyPage();
        $page->assign(tpl_var: 'Resources', value: [new TestResourceDto(id: 7, name: '<b>Room</b> & Lab')]);

        $document = new DOMDocument();
        $document->loadHTML(source: $page->fetch(template: 'string:' . $matches[0]));
        $xpath = new DOMXPath(document: $document);

        $options = $xpath->query(expression: '//select[@id="resourceGroups"]/option');
        $this->assertNotFalse($options);
        $this->assertCount(1, $options);
        $option = $options->item(index: 0);
        $this->assertInstanceOf(DOMElement::class, $option);
        $this->assertSame('7', $option->getAttribute(qualifiedName: 'value'));
        $this->assertSame('<b>Room</b> & Lab', $option->textContent);
        $this->assertCount(0, $xpath->query(expression: '//b'));
    }
}
