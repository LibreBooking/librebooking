<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Common\Templating;

use LibreBooking\Common\Templating\HtmlNormalizer;
use PHPUnit\Framework\TestCase;

class HtmlNormalizerTest extends TestCase
{
    public function testCollapsesWhitespaceBetweenTagsToOneSpace(): void
    {
        $this->assertSame(
            '<ul> <li>x</li> </ul>',
            HtmlNormalizer::normalize("<ul>\n   <li>x</li>\n</ul>")
        );
    }

    /**
     * A browser shows the space between two inline elements.
     */
    public function testKeepsTheDifferenceBetweenWhitespaceAndNoneBetweenTags(): void
    {
        $this->assertNotSame(
            HtmlNormalizer::normalize('<span>a</span> <span>b</span>'),
            HtmlNormalizer::normalize('<span>a</span><span>b</span>')
        );
    }

    public function testCollapsesWhitespaceAroundAndInACommentOrDeclaration(): void
    {
        $this->assertSame(
            '<!DOCTYPE html> <html> <!-- a comment --> <body>',
            HtmlNormalizer::normalize("<!DOCTYPE html>\n<html>\n<!-- a\n  comment -->\n\n<body>")
        );
    }

    public function testCollapsesWhitespaceInTextToOneSpace(): void
    {
        $this->assertSame(
            '<p> one two </p>',
            HtmlNormalizer::normalize("<p>\n  one \t two\n</p>")
        );
    }

    public function testKeepsALessThanSignInText(): void
    {
        $this->assertSame('<p>1 < 2</p>', HtmlNormalizer::normalize('<p>1  <  2</p>'));
    }

    public function testTrimsTheResult(): void
    {
        $this->assertSame('<p>x</p>', HtmlNormalizer::normalize("\n  <p>x</p>\n"));
    }

    public function testWritesQuoteEntitiesByName(): void
    {
        $this->assertSame('O&apos;Brien', HtmlNormalizer::normalize('O&#039;Brien'));
        $this->assertSame('O&apos;Brien', HtmlNormalizer::normalize('O&#39;Brien'));
        $this->assertSame('&quot;x&quot;', HtmlNormalizer::normalize('&#34;x&#034;'));
        $this->assertSame('<a title="O&apos;Brien">', HtmlNormalizer::normalize('<a title="O&#039;Brien">'));
    }

    public function testRemovesLeadingZerosFromOtherNumericEntities(): void
    {
        $this->assertSame('a&#160;b', HtmlNormalizer::normalize('a&#0160;b'));
    }

    /**
     * A script is not HTML: `&#39;` there is five characters, not a quote.
     */
    public function testKeepsEntitiesInAScriptOrStyleSheet(): void
    {
        $this->assertSame(
            '<script>let a="&#39;";</script>',
            HtmlNormalizer::normalize('<script>let a="&#39;";</script>')
        );
        $this->assertSame(
            '<style>a::after { content: "&#039;"; }</style>',
            HtmlNormalizer::normalize('<style>a::after { content: "&#039;"; }</style>')
        );
    }

    public function testKeepsAScriptAsItIsButNotItsStartTag(): void
    {
        $this->assertSame(
            "<script type=\"text/javascript\">\n  var a  =  1;\n\n\tif (a < 2) { a = '<b>'; }\n</script> <p>x</p>",
            HtmlNormalizer::normalize(
                "<script  type='text/javascript'>\n  var a  =  1;\n\n\tif (a < 2) { a = '<b>'; }\n</script>\n<p>x</p>"
            )
        );
    }

    /**
     * Without the line break the comment would include the call.
     */
    public function testKeepsTheLineBreakAfterALineCommentInAScript(): void
    {
        $this->assertNotSame(
            HtmlNormalizer::normalize("<script>// init\nstart();</script>"),
            HtmlNormalizer::normalize('<script>// init start();</script>')
        );
    }

    public function testKeepsWhitespaceInAStringOfAScriptOrStyleSheet(): void
    {
        $this->assertSame(
            '<script>let a = "one  two";</script>',
            HtmlNormalizer::normalize('<script>let a = "one  two";</script>')
        );
        $this->assertSame(
            "<style>a::after { content: 'one  two'; }</style>",
            HtmlNormalizer::normalize("<style>a::after { content: 'one  two'; }</style>")
        );
    }

    public function testKeepsLineBreaksAndIndentationInAStyleSheet(): void
    {
        $this->assertSame(
            "<style>\n  a { color: red; }\n\n  b { color: blue; }\n</style>",
            HtmlNormalizer::normalize("<style>\n  a { color: red; }\n\n  b { color: blue; }\n</style>")
        );
    }

    public function testPutsDoubleQuotesAroundAttributeValues(): void
    {
        $this->assertSame(
            '<input type="text" value="x" />',
            HtmlNormalizer::normalize('<input type=\'text\' value="x" />')
        );
    }

    public function testKeepsSingleQuotesAroundAValueWithADoubleQuote(): void
    {
        $this->assertSame(
            '<a data-x=\'{"k":1}\'>',
            HtmlNormalizer::normalize('<a data-x=\'{"k":1}\'>')
        );
    }

    public function testKeepsQuotesInsideAnAttributeValue(): void
    {
        $this->assertSame(
            '<div title="a b=\'c\'">',
            HtmlNormalizer::normalize('<div title="a b=\'c\'">')
        );
        $this->assertSame(
            '<a onclick="go(\'x > y\')">',
            HtmlNormalizer::normalize('<a onclick="go(\'x > y\')">')
        );
    }

    public function testKeepsSingleQuotesOutsideOfTags(): void
    {
        $this->assertSame("<p>it's a='b'</p>", HtmlNormalizer::normalize("<p>it's a='b'</p>"));
    }

    public function testCollapsesWhitespaceBetweenAttributes(): void
    {
        $this->assertSame(
            '<input type="text" value="x">',
            HtmlNormalizer::normalize("<input  type=\"text\"\n    value=\"x\">")
        );
    }

    public function testKeepsWhitespaceInAnAttributeValue(): void
    {
        $this->assertSame('<input value="a  b">', HtmlNormalizer::normalize('<input value="a  b">'));
        $this->assertSame("<input value=\"a\nb\">", HtmlNormalizer::normalize("<input value='a\nb'>"));
    }

    public function testKeepsWhitespaceInATextareaOrPre(): void
    {
        $this->assertSame(
            "<textarea name=\"t\">a\n  b</textarea>",
            HtmlNormalizer::normalize("<textarea  name='t'>a\n  b</textarea>")
        );
        $this->assertSame(
            "<pre>a\n\n  b </pre> <p>c</p>",
            HtmlNormalizer::normalize("<pre>a\n\n  b </pre>\n<p>c</p>")
        );
    }

    /**
     * A browser drops a newline right after the start tag.
     */
    public function testRemovesTheNewlineAfterTheStartTagOfATextareaOrPre(): void
    {
        $this->assertSame('<textarea>a</textarea>', HtmlNormalizer::normalize("<textarea>\na</textarea>"));
        $this->assertSame("<pre>\na</pre>", HtmlNormalizer::normalize("<pre>\n\na</pre>"));
    }

    public function testNormalizesEntitiesInATextarea(): void
    {
        $this->assertSame(
            '<textarea>O&apos;Brien</textarea>',
            HtmlNormalizer::normalize('<textarea>O&#039;Brien</textarea>')
        );
    }

    public function testKeepsDifferencesInTagsAttributesAndText(): void
    {
        $this->assertNotSame(
            HtmlNormalizer::normalize('<div><span>a</span></div>'),
            HtmlNormalizer::normalize('<div><b>a</b></div>')
        );
        $this->assertNotSame(
            HtmlNormalizer::normalize('<a class="x">a</a>'),
            HtmlNormalizer::normalize('<a class="y">a</a>')
        );
        $this->assertNotSame(
            HtmlNormalizer::normalize('<p>one</p>'),
            HtmlNormalizer::normalize('<p>two</p>')
        );
    }
}
