<?php

declare(strict_types=1);

namespace LibreBooking\Common\Text;

use Egulias\EmailValidator\EmailValidator;
use Egulias\EmailValidator\Validation\RFCValidation;
use League\Uri\Uri;

/**
 * Turns the URLs and email addresses in a text into links.
 *
 * Both template engines use it: the Smarty url2link modifier
 * (SmartyPage::CreateUrl()) and the Twig url2link filter.
 *
 * The text is not escaped. Whatever HTML it contains is kept, so it has to be
 * safe HTML already.
 */
final class LinkifyText
{
    /**
     * A longer URL is shown cut off. The link itself keeps the whole URL.
     */
    private const MAX_LINK_TEXT_LENGTH = 30;

    private const CUT_OFF_MARK = '...';

    /**
     * At the end of a URL these belong to the sentence, not to the URL.
     */
    private const TRAILING_PUNCTUATION = ['.', ',', ';', ':'];

    private const LINKED_SCHEMES = ['http', 'https'];

    // The patterns are those of make_clickable() in WordPress, wp-includes/formatting.php
    private const URL_PATTERN = '#([\s>])([\w]+?://[\w\\x80-\\xff\#$%&~/.\-;:=,?@\[\]+]*)#is';
    private const WWW_PATTERN = '#([\s>])((www|ftp)\.[\w\\x80-\\xff\#$%&~/.\-;:=,?@\[\]+]*)#is';
    private const EMAIL_PATTERN = '#([\s>])([.0-9a-z_+-]+)@(([0-9a-z-]+\.)+[0-9a-z]{2,})#i';
    private const NESTED_LINK_PATTERN = '#(<a( [^>]+?>|>))<a [^>]+?>([^>]+?)</a></a>#i';

    public static function linkify(string $text): string
    {
        // The patterns need a character before each URL
        $text = ' ' . $text;

        $text = (string) preg_replace_callback(
            pattern: self::URL_PATTERN,
            callback: self::linkUrl(...),
            subject: $text
        );
        $text = (string) preg_replace_callback(
            pattern: self::WWW_PATTERN,
            callback: self::linkHostName(...),
            subject: $text
        );
        $text = (string) preg_replace_callback(
            pattern: self::EMAIL_PATTERN,
            callback: self::linkEmailAddress(...),
            subject: $text
        );
        $text = (string) preg_replace(pattern: self::NESTED_LINK_PATTERN, replacement: '$1$3</a>', subject: $text);

        return trim($text);
    }

    /**
     * @param array<int, string> $matches
     */
    private static function linkUrl(array $matches): string
    {
        [$url, $punctuation] = self::splitTrailingPunctuation(url: $matches[2]);

        // Only http and https. Otherwise text such as javascript://%0Aalert%281%29
        // would become a live link, which no later sanitizer would remove.
        if (!self::hasLinkedScheme(url: $url)) {
            return $matches[0];
        }

        $text = self::linkText(url: $url);

        return $matches[1]
            . "<a href=\"$url\" target=\"_blank\" rel=\"noopener noreferrer nofollow\">$text</a>"
            . $punctuation;
    }

    /**
     * Links a host name written without a scheme, such as www.example.com.
     *
     * @param array<int, string> $matches
     */
    private static function linkHostName(array $matches): string
    {
        [$url, $punctuation] = self::splitTrailingPunctuation(url: 'http://' . $matches[2]);
        $text = self::linkText(url: $url);

        return $matches[1] . "<a href=\"$url\" rel=\"noopener noreferrer nofollow\">$text</a>" . $punctuation;
    }

    /**
     * @param array<int, string> $matches
     */
    private static function linkEmailAddress(array $matches): string
    {
        $email = $matches[2] . '@' . $matches[3];
        if (!self::isValidEmailAddress(email: $email)) {
            return $matches[0];
        }

        return $matches[1] . "<a href=\"mailto:$email\">$email</a>";
    }

    /**
     * @return array{string, string} the URL, and the punctuation character that followed it or ''
     */
    private static function splitTrailingPunctuation(string $url): array
    {
        $last = substr(string: $url, offset: -1);
        if (!in_array(needle: $last, haystack: self::TRAILING_PUNCTUATION, strict: true)) {
            return [$url, ''];
        }

        return [substr(string: $url, offset: 0, length: -1), $last];
    }

    private static function linkText(string $url): string
    {
        if (strlen($url) <= self::MAX_LINK_TEXT_LENGTH) {
            return $url;
        }

        return substr(string: $url, offset: 0, length: self::MAX_LINK_TEXT_LENGTH) . self::CUT_OFF_MARK;
    }

    private static function hasLinkedScheme(string $url): bool
    {
        try {
            $scheme = Uri::new($url)->getScheme();
        } catch (\Throwable) {
            return false;
        }

        return in_array(needle: strtolower((string) $scheme), haystack: self::LINKED_SCHEMES, strict: true);
    }

    private static function isValidEmailAddress(string $email): bool
    {
        return (new EmailValidator())->isValid(email: $email, emailValidation: new RFCValidation());
    }
}
