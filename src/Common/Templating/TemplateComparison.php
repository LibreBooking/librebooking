<?php

declare(strict_types=1);

namespace LibreBooking\Common\Templating;

/**
 * Renders a page with Smarty and with Twig and reports whether the results
 * are the same. The visitor always gets the Smarty page. It only works in
 * debug mode (app.debug), for one browser, and is removed together with
 * Smarty.
 *
 * ?template_compare=1 starts the comparison and ?template_compare=0 ends it.
 * The choice is kept in a cookie.
 *
 * The result is in a response header and in a badge that is added to a
 * complete page, and the log has a line for each mismatch and error. None of
 * them has any content of the page, which can be personal data or a token.
 */
final class TemplateComparison
{
    private const RESPONSE_HEADER = 'X-Template-Comparison';

    private const ON = '1';

    private const OFF = '0';

    private const MATCH = 'match';

    private const MISMATCH = 'mismatch';

    private const ERROR = 'error';

    private const NO_TWIG_TEMPLATE = 'skipped; no-twig-template';

    private const NOT_A_PAGE = 'skipped; not-a-page';

    /**
     * Complete pages start with this. Fragments, CSV files and popups do not.
     */
    private const START_OF_A_PAGE = '<!DOCTYPE';

    private const END_OF_THE_BODY = '</body>';

    /**
     * It does not take clicks, so that the menu under it can be used.
     * sticky-top is only for its z-index, the one of the menu bar: the badge
     * comes later in the page and is shown above it.
     */
    private const BADGE = '<div id="template-comparison"'
        . ' class="badge %s sticky-top position-fixed top-0 end-0 m-2 pe-none d-print-none">Smarty/Twig: %s</div>';

    private const QUOTED_OR_OTHER = '(?:"[^"]*"|\'[^\']*\'|[^"\'>])*+';

    /**
     * The tags of a page. A comment, and an element whose content is not
     * HTML, is one match, so that no text in it is taken for a tag.
     */
    private const TAGS = '/<!--.*?-->'
        . '|<(?<whole>script|style|textarea|title)\b' . self::QUOTED_OR_OTHER . '>.*?<\/\k<whole>\s*>'
        . '|<\/?(?<name>[a-z][a-z0-9-]*)\b' . self::QUOTED_OR_OTHER . '>/is';

    /**
     * The only names that are logged. A value that a template does not escape
     * can look like a tag, and its name would be content of the page.
     */
    private const ELEMENTS = [
        'a', 'abbr', 'address', 'article', 'aside', 'audio', 'b', 'base', 'blockquote', 'body', 'br', 'button',
        'canvas', 'caption', 'circle', 'cite', 'code', 'col', 'colgroup', 'datalist', 'dd', 'del', 'details',
        'dialog', 'div', 'dl', 'dt', 'em', 'embed', 'fieldset', 'figcaption', 'figure', 'footer', 'form', 'g',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'head', 'header', 'hr', 'html', 'i', 'iframe', 'img', 'input', 'ins',
        'kbd', 'label', 'legend', 'li', 'link', 'main', 'mark', 'meta', 'nav', 'noscript', 'object', 'ol',
        'optgroup', 'option', 'output', 'p', 'path', 'picture', 'pre', 'progress', 'rect', 's', 'samp', 'script',
        'section', 'select', 'small', 'source', 'span', 'strong', 'style', 'sub', 'summary', 'sup', 'svg', 'table',
        'tbody', 'td', 'template', 'textarea', 'tfoot', 'th', 'thead', 'time', 'title', 'tr', 'u', 'ul', 'video',
    ];

    private const UNKNOWN_ELEMENT = 'unknown';

    public static function isEnabled(): bool
    {
        if (!TemplateEngineOverride::isEnabled()) {
            return false;
        }

        $cookie = \ServiceLocator::GetServer()->GetCookie(\CookieKeys::TEMPLATE_COMPARE);

        return (self::requestedState() ?? $cookie) === self::ON;
    }

    /**
     * Keeps the choice of the query string in the cookie. It has to be
     * called before any output.
     */
    public static function persistRequest(): void
    {
        $state = TemplateEngineOverride::isEnabled() ? self::requestedState() : null;
        if ($state === null) {
            return;
        }

        // Not only for HTTPS, so that it works on a development server
        $cookie = new \Cookie(name: \CookieKeys::TEMPLATE_COMPARE, value: $state, secure: false);
        if ($state === self::ON) {
            \ServiceLocator::GetServer()->SetCookie($cookie);
        } else {
            \ServiceLocator::GetServer()->DeleteCookie($cookie);
        }
    }

    /**
     * Displays a template with Smarty and compares it with Twig. Only an
     * exception of Smarty reaches the caller.
     *
     * @param \Closure(): void $displaySmarty
     * @param \Closure(): ((\Closure(): void)|null) $prepareTwig called before
     *                         Smarty renders, so that Twig gets the variables
     *                         as the page has set them. It returns what
     *                         displays the Twig template, or null when there
     *                         is none
     * @return string the result, as in the response header
     */
    public static function display(string $templateName, \Closure $displaySmarty, \Closure $prepareTwig): string
    {
        $displayTwig = null;
        $failure = null;
        try {
            $displayTwig = $prepareTwig();
        } catch (\Throwable $exception) {
            $failure = $exception;
        }

        $smartyOutput = self::outputOf($displaySmarty);

        $result = self::ERROR;
        $detail = '';
        try {
            if ($failure !== null) {
                throw $failure;
            }
            [$result, $detail] = self::compare(smartyOutput: $smartyOutput, displayTwig: $displayTwig);
        } catch (\Throwable $exception) {
            $detail = self::describe($exception);
        }

        try {
            self::report(templateName: $templateName, result: $result, detail: $detail);
        } catch (\Throwable) {
            // The page is shown also when its result cannot be reported
        }

        echo self::isPage($smartyOutput)
            ? self::withBadge(page: $smartyOutput, result: $result, detail: $detail)
            : $smartyOutput;

        return $result;
    }

    private static function isPage(string $output): bool
    {
        $start = substr(string: ltrim($output), offset: 0, length: strlen(self::START_OF_A_PAGE));

        return strcasecmp(string1: $start, string2: self::START_OF_A_PAGE) === 0;
    }

    /**
     * Adds a badge with the result at the end of the body.
     */
    private static function withBadge(string $page, string $result, string $detail): string
    {
        $color = match ($result) {
            self::MATCH => 'text-bg-success',
            self::MISMATCH, self::ERROR => 'text-bg-danger',
            default => 'text-bg-secondary',
        };
        $text = $detail === '' ? $result : $result . ', ' . $detail;
        $badge = sprintf(self::BADGE, $color, htmlspecialchars($text));
        $end = strripos(haystack: $page, needle: self::END_OF_THE_BODY);

        return substr_replace(string: $page, replace: $badge, offset: $end === false ? strlen($page) : $end, length: 0);
    }

    /**
     * @param (\Closure(): void)|null $displayTwig
     * @return array{string, string} the result, and for a mismatch where it is
     */
    private static function compare(string $smartyOutput, ?\Closure $displayTwig): array
    {
        if ($displayTwig === null) {
            return [self::NO_TWIG_TEMPLATE, ''];
        }
        if (!self::isPage($smartyOutput)) {
            return [self::NOT_A_PAGE, ''];
        }

        $smarty = HtmlNormalizer::normalize($smartyOutput);
        $twig = HtmlNormalizer::normalize(self::outputOf($displayTwig));
        if ($smarty === $twig) {
            return [self::MATCH, ''];
        }

        // The bytes that are the same in both are zero in the result of ^
        $offset = strspn(string: $smarty ^ $twig, characters: "\0");

        return [self::MISMATCH, 'offset ' . $offset . self::tagAt(html: $smarty, offset: $offset)];
    }

    /**
     * Runs $display and returns what it prints. No output buffer is left
     * open, also when it throws an exception.
     *
     * @param \Closure(): void $display
     */
    private static function outputOf(\Closure $display): string
    {
        $level = ob_get_level();
        ob_start();
        try {
            $display();

            return (string) ob_get_contents();
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }

    /**
     * The name of the last tag that starts at or before the offset, if it is
     * one of an HTML element.
     */
    private static function tagAt(string $html, int $offset): string
    {
        preg_match_all(
            pattern: self::TAGS,
            subject: $html,
            matches: $tags,
            flags: PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL
        );

        $name = null;
        foreach ($tags as $tag) {
            if ($tag[0][1] > $offset) {
                break;
            }
            $name = $tag['name'][0] ?? $tag['whole'][0] ?? $name;
        }

        if ($name === null) {
            return '';
        }

        $name = strtolower($name);
        $isKnown = in_array(needle: $name, haystack: self::ELEMENTS, strict: true);

        return ', tag ' . ($isKnown ? $name : self::UNKNOWN_ELEMENT);
    }

    /**
     * The class and the place of an exception. Its message is left out,
     * because it can quote a value of the page.
     */
    private static function describe(\Throwable $exception): string
    {
        if ($exception instanceof \Twig\Error\Error) {
            // Twig wraps the exceptions of the functions that a template calls
            $cause = $exception->getPrevious() ?? $exception;
            $file = $exception->getSourceContext()?->getName() ?? '';
            $line = $exception->getTemplateLine();
        } else {
            $cause = $exception;
            $file = basename($exception->getFile());
            $line = $exception->getLine();
        }

        return sprintf('%s at %s:%d', $cause::class, $file, $line);
    }

    /**
     * A result that cannot be sent in the header is always logged, so that
     * a page without a result can be told from a page that matches.
     */
    private static function report(string $templateName, string $result, string $detail): void
    {
        $headerIsSent = !headers_sent();
        if ($headerIsSent) {
            header(self::RESPONSE_HEADER . ': ' . $result);
        }

        if (!$headerIsSent || $result === self::MISMATCH || $result === self::ERROR) {
            \Log::Error(
                'Template comparison: %s, template %s%s',
                $result,
                $templateName,
                $detail === '' ? '' : ', ' . $detail
            );
        }
    }

    /**
     * The choice of the query string, or null when it has no valid one.
     */
    private static function requestedState(): ?string
    {
        $state = \ServiceLocator::GetServer()->GetQuerystring(\QueryStringKeys::TEMPLATE_COMPARE);

        return $state === self::ON || $state === self::OFF ? $state : null;
    }
}
