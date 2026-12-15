<?php

declare(strict_types=1);

namespace LibreBooking\Common\Url;

use League\Uri\QueryString;
use League\Uri\Uri;

/**
 * Sets one field in the query string of a URL.
 */
final class QueryStringReplacer
{
    private const SEPARATOR = '&';

    /**
     * Form-style encoding, where a space is a plus sign, as in
     * Server::GetUrl().
     */
    private const ENCODING = PHP_QUERY_RFC1738;

    /**
     * Sets $key to $value in the query string of a raw (not HTML-escaped)
     * URL. The field keeps its place, and is added at the end when the URL
     * does not have it. A field that the URL has more than once is left
     * once.
     *
     * The query is parsed and rebuilt form-style. The result is a raw URL
     * and must be escaped before being placed in HTML.
     */
    public static function replace(string $url, string $key, string|int $value): string
    {
        $uri = Uri::new($url);
        $pairs = [];
        $replaced = false;
        $parsed = QueryString::parse(
            query: $uri->getQuery(),
            separator: self::SEPARATOR,
            encType: self::ENCODING
        );
        foreach ($parsed as [$name, $pairValue]) {
            if ($name === '' && $pairValue === null) {
                // Skip empty segments such as a bare "?" or "&&".
                continue;
            }

            if ($name !== $key) {
                $pairs[] = [$name, $pairValue];
            } elseif (!$replaced) {
                $pairs[] = [$key, (string) $value];
                $replaced = true;
            }
        }

        if (!$replaced) {
            $pairs[] = [$key, (string) $value];
        }

        $query = QueryString::build(pairs: $pairs, separator: self::SEPARATOR, encType: self::ENCODING);

        return $uri->withQuery($query)->toString();
    }
}
