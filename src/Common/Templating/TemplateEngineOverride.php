<?php

declare(strict_types=1);

namespace LibreBooking\Common\Templating;

/**
 * A switch between Smarty and Twig for one browser, to compare a page in both
 * engines. It only works in debug mode (app.debug).
 *
 * ?template_engine=smarty or ?template_engine=twig selects the engine in place
 * of the template.engine setting. The choice is kept in a cookie, so that the
 * AJAX requests of the page and the following pages use the same engine.
 */
final class TemplateEngineOverride
{
    private const RESPONSE_HEADER = 'X-Template-Engine';

    /**
     * Whether the switch works and pages name the engine that rendered them.
     */
    public static function isEnabled(): bool
    {
        return \Configuration::Instance()->GetKey(
            configDef: \ConfigKeys::APP_DEBUG,
            converter: new \BooleanConverter()
        ) === true;
    }

    /**
     * Keeps the engine of the query string in the cookie. It has to be called
     * before any output.
     */
    public static function persistRequestedEngine(): void
    {
        $engine = self::isEnabled() ? self::engineOfTheQueryString() : null;
        if ($engine === null) {
            return;
        }

        // Not only for HTTPS, so that it works on a development server
        \ServiceLocator::GetServer()->SetCookie(
            new \Cookie(name: \CookieKeys::TEMPLATE_ENGINE, value: $engine->value, secure: false)
        );
    }

    /**
     * The engine to render with: the requested one in debug mode, otherwise
     * the one of the template.engine setting.
     */
    public static function selectedEngine(): TemplateEngine
    {
        $requested = self::isEnabled()
            ? self::engineOfTheQueryString() ?? self::engineOfTheCookie()
            : null;

        return $requested ?? TemplateEngine::configured();
    }

    /**
     * Names the engine of the response in a header, in debug mode.
     */
    public static function sendEngineHeader(TemplateEngine $engine): void
    {
        if (self::isEnabled() && !headers_sent()) {
            header(self::RESPONSE_HEADER . ': ' . $engine->value);
        }
    }

    private static function engineOfTheQueryString(): ?TemplateEngine
    {
        return self::engineNamed(\ServiceLocator::GetServer()->GetQuerystring(\QueryStringKeys::TEMPLATE_ENGINE));
    }

    private static function engineOfTheCookie(): ?TemplateEngine
    {
        return self::engineNamed(\ServiceLocator::GetServer()->GetCookie(\CookieKeys::TEMPLATE_ENGINE));
    }

    /**
     * @param mixed $name a value of the request, which can also be an array
     */
    private static function engineNamed(mixed $name): ?TemplateEngine
    {
        return is_string($name) ? TemplateEngine::tryFrom($name) : null;
    }
}
