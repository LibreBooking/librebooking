<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Common\Text;

use LibreBooking\Common\Text\LinkifyText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LinkifyTextTest extends TestCase
{
    #[DataProvider('linkedTexts')]
    public function testLinksUrlsAndEmailAddresses(string $text, string $expected): void
    {
        $this->assertSame($expected, LinkifyText::linkify(text: $text));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function linkedTexts(): array
    {
        return [
            'an http URL' => [
                'visit http://example.com today',
                'visit <a href="http://example.com" target="_blank" rel="noopener noreferrer nofollow">'
                    . 'http://example.com</a> today',
            ],
            'an https URL with a path' => [
                'visit https://example.com/path today',
                'visit <a href="https://example.com/path" target="_blank" rel="noopener noreferrer nofollow">'
                    . 'https://example.com/path</a> today',
            ],
            'a URL that is the whole text' => [
                'http://example.com',
                '<a href="http://example.com" target="_blank" rel="noopener noreferrer nofollow">'
                    . 'http://example.com</a>',
            ],
            'the period that ends a sentence is not part of the URL' => [
                'see https://example.com. Then',
                'see <a href="https://example.com" target="_blank" rel="noopener noreferrer nofollow">'
                    . 'https://example.com</a>. Then',
            ],
            'a long URL is shown cut off and linked whole' => [
                'see https://example.com/some/very/long/path/here now',
                'see <a href="https://example.com/some/very/long/path/here" target="_blank"'
                    . ' rel="noopener noreferrer nofollow">https://example.com/some/very/...</a> now',
            ],
            'a host name without a scheme' => [
                'go to www.example.com now',
                'go to <a href="http://www.example.com" rel="noopener noreferrer nofollow">'
                    . 'http://www.example.com</a> now',
            ],
            'an email address' => [
                'mail user@example.com please',
                'mail <a href="mailto:user@example.com">user@example.com</a> please',
            ],
            'a URL that is a link already' => [
                'see <a href="http://example.com">http://example.com</a> now',
                'see <a href="http://example.com">http://example.com</a> now',
            ],
        ];
    }

    #[DataProvider('unlinkedTexts')]
    public function testLeavesOtherTextAsItIs(string $text): void
    {
        $this->assertSame($text, LinkifyText::linkify(text: $text));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unlinkedTexts(): array
    {
        return [
            'text without a URL' => ['no links here at all'],
            'HTML' => ['<b>bold</b> & more'],
            'a javascript URL' => ['click javascript://%0Aalert%281%29 now'],
            'an ftp URL' => ['get ftp://host/file now'],
            'a data URL' => ['open data://text/html,x now'],
            'an invalid email address' => ['mail user..name@example.com please'],
        ];
    }
}
