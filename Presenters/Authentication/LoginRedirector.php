<?php

require_once(ROOT_DIR . 'Pages/Page.php');
require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'lib/Config/namespace.php');

class LoginRedirector
{
    /**
     * Sends the logged-in user to the resume URL, or to their home page without one.
     *
     * @param string|null $resumeUrl HTML-escaped, as login pages return it
     */
    public static function Redirect(IPage $page, ?string $resumeUrl)
    {
        $defaultId = ServiceLocator::GetServer()->GetUserSession()->HomepageId;
        $fallback = Pages::UrlFromId($defaultId);
        if (empty($fallback)) {
            $fallback = Pages::UrlFromId(Pages::DEFAULT_HOMEPAGE_ID);
        }

        if (!empty($resumeUrl)) {
            $page->Redirect(RedirectUrlSanitizer::Sanitize(
                url: $resumeUrl,
                path: '',
                scriptUrl: Configuration::Instance()->GetScriptUrl(),
                fallback: $fallback
            ));
        } else {
            $page->Redirect($fallback);
        }
    }
}
