<?php

use LibreBooking\Common\Templating\TemplateRenderer;
use LibreBooking\Common\Templating\TwigEnvironmentFactory;

/**
 * Renders templates with Twig.
 *
 * Templates are looked up in tpl/ and in the directory of the language that
 * was current when the renderer was created.
 */
class TwigRenderer implements TemplateRenderer
{
    private \Twig\Environment $twig;

    /**
     * @var array<string, mixed>
     */
    private array $vars = [];

    private Resources $resources;

    /**
     * Path from the requested page back to Web/, used to build links.
     */
    private string $rootPath;

    /**
     * The language that was current when the renderer was created, which is
     * the one it serves.
     */
    private string $language;

    /**
     * Renders the templates that have no .twig counterpart yet. Created on
     * first use, so pages rendered entirely with Twig never set up Smarty.
     */
    private ?SmartyRenderer $smartyFallback = null;

    private PageValidators $validators;

    /**
     * @param string|null $rootPath path from the requested page back to Web/, used to build links
     */
    public function __construct(?Resources $resources = null, ?string $rootPath = null)
    {
        $resources ??= Resources::GetInstance();
        $this->resources = $resources;
        $this->rootPath = $rootPath ?? '';
        // No language is loaded when the configured one is not supported
        $language = $resources->CurrentLanguage;
        $this->language = is_string(value: $language) ? $language : '';
        $config = Configuration::Instance();

        // ?debug only counts in debug mode, otherwise any visitor could switch off the template cache
        $debugRequested = isset($_GET['debug']) &&
            $config->GetKey(configDef: ConfigKeys::APP_DEBUG, converter: new BooleanConverter());
        $cacheTemplates = $config->GetKey(configDef: ConfigKeys::CACHE_TEMPLATES, converter: new BooleanConverter());

        $this->twig = TwigEnvironmentFactory::create(
            templateDirs: [
                ROOT_DIR . 'tpl',
                ROOT_DIR . 'lang/' . $resources->CurrentLanguage,
            ],
            cacheDir: ROOT_DIR . 'tpl_c/twig',
            debug: $debugRequested || !$cacheTemplates
        );

        $this->twig->addExtension(extension: new LibreBookingExtension(resources: $resources, rootPath: $this->rootPath, renderer: $this));

        $this->validators = new PageValidators();
    }

    /**
     * Returns the Twig environment, for callers that need to configure it.
     */
    public function environment(): \Twig\Environment
    {
        return $this->twig;
    }

    public function assign(string $name, mixed $value): void
    {
        $this->vars[$name] = $value;
        // Keep the Smarty fallback in sync so that when fetch()/fetchLocalized()
        // delegate to it, the assigned variables are available in the template.
        $this->smartyFallback?->assign($name, $value);
    }

    /**
     * Twig is the primary engine; Smarty is only built the first time a template
     * has no .twig counterpart. The variables assigned so far are replayed into it.
     */
    private function smartyFallback(): SmartyRenderer
    {
        if ($this->smartyFallback === null) {
            $this->smartyFallback = new SmartyRenderer(resources: $this->resources, rootPath: $this->rootPath);
            foreach ($this->vars as $name => $value) {
                $this->smartyFallback->assign(name: $name, value: $value);
            }
        }

        return $this->smartyFallback;
    }

    public function render(string $templateName, array $vars = []): string
    {
        return $this->twig->render(name: $templateName, context: array_merge($this->vars, $vars));
    }

    public function display(string $templateName): void
    {
        echo $this->render(templateName: $templateName);
    }

    public function fetch(string $templateName): string
    {
        if (TemplateEngineOverride::SmartyRequested()) {
            return $this->smartyFallback()->fetch(templateName: $templateName);
        }

        $twigCandidate = self::twigNameFor(templateName: $templateName);
        if ($this->twig->getLoader()->exists(name: $twigCandidate)) {
            return $this->twig->render(name: $twigCandidate, context: $this->vars);
        }

        // No .twig counterpart yet: let Smarty render the original .tpl
        return $this->smartyFallback()->fetch(templateName: $templateName);
    }

    public function getTemplateVars(?string $name = null): mixed
    {
        if ($name === null) {
            return $this->vars;
        }
        return $this->vars[$name] ?? null;
    }

    /**
     * Resolves the template like SmartyPage::FetchLocalized() does (see the
     * interface for the rules) and renders the .twig next to the resolved
     * template. Without one, Smarty renders the .tpl.
     */
    public function fetchLocalized(string $templateName, bool $enforceCustomTemplate): string
    {
        if (TemplateEngineOverride::SmartyRequested()) {
            return $this->smartyFallback()->fetchLocalized(templateName: $templateName, enforceCustomTemplate: $enforceCustomTemplate);
        }

        $langPath = ROOT_DIR . 'lang/';
        $localizedPath = $langPath . $this->language;
        $customTemplateName = str_ends_with(haystack: $templateName, needle: '.tpl')
            ? substr(string: $templateName, offset: 0, length: -4) . '-custom.tpl'
            : $templateName . '-custom';
        $hasCustomTemplate = file_exists(filename: $localizedPath . '/' . $customTemplateName);

        if ($enforceCustomTemplate && !$hasCustomTemplate) {
            $defaultLanguage = Configuration::Instance()->GetKey(configDef: ConfigKeys::DEFAULT_LANGUAGE);
            $defaultLocalizedPath = $langPath . $defaultLanguage;
            if ($this->language !== $defaultLanguage && file_exists(filename: $defaultLocalizedPath . '/' . $customTemplateName)) {
                $hasCustomTemplate = true;
                $localizedPath = $defaultLocalizedPath;
            }
        }

        $resolvedDir = file_exists(filename: $localizedPath . '/' . $templateName) || $hasCustomTemplate
            ? $localizedPath
            : $langPath . 'en_us';
        $resolvedName = file_exists(filename: $resolvedDir . '/' . $customTemplateName)
            ? $customTemplateName
            : $templateName;
        $twigCandidate = self::twigNameFor(templateName: $resolvedName);

        $loader = $this->twig->getLoader();
        if ($loader instanceof \Twig\Loader\FilesystemLoader && file_exists(filename: $resolvedDir . '/' . $twigCandidate)) {
            // A namespace for exactly the resolved directory, so a template of the
            // same name in tpl/ or in another language cannot be picked instead
            $loader->setPaths(paths: [$resolvedDir], namespace: 'localized');
            return $this->twig->render(name: '@localized/' . $twigCandidate, context: $this->vars);
        }

        // Neither language directory has it: a regular template directory may
        if (!file_exists(filename: $resolvedDir . '/' . $resolvedName) && $loader->exists(name: self::twigNameFor(templateName: $templateName))) {
            return $this->twig->render(name: self::twigNameFor(templateName: $templateName), context: $this->vars);
        }

        // No .twig counterpart yet: let Smarty render the .tpl
        return $this->smartyFallback()->fetchLocalized(
            templateName: $templateName,
            enforceCustomTemplate: $enforceCustomTemplate
        );
    }

    /**
     * The directory is searched after those already known, as with Smarty, so
     * it cannot replace a template that an earlier directory has.
     */
    public function addTemplateDirectory(string $dir): void
    {
        $loader = $this->twig->getLoader();
        if ($loader instanceof \Twig\Loader\FilesystemLoader && is_dir(filename: $dir)) {
            $loader->addPath(path: $dir);
        }
    }

    public function renderControlTemplate(string $templateName, array $vars): string
    {
        if (TemplateEngineOverride::SmartyRequested()) {
            return $this->smartyFallback()->renderControlTemplate(templateName: $templateName, vars: $vars);
        }

        $twigCandidate = str_ends_with(haystack: $templateName, needle: '.tpl')
            ? substr(string: $templateName, offset: 0, length: -4) . '.twig'
            : $templateName;

        if ($this->twig->getLoader()->exists(name: $twigCandidate)) {
            // Page variables stay visible to control templates, as with Smarty's parent data
            return $this->twig->render(name: $twigCandidate, context: array_merge($this->vars, $vars));
        }

        // No .twig template yet: let Smarty render the original .tpl
        return $this->smartyFallback()->renderControlTemplate(templateName: $templateName, vars: $vars);
    }

    /**
     * Renders a partial template by name using engine-selecting fallback,
     * with full-page Smarty context (equivalent to Smarty {include}).
     *
     * Used by render_partial() in LibreBookingExtension.  Unlike renderControlTemplate()
     * (which creates an isolated data scope for Controls), this method renders via the
     * shared Smarty page context so that {function} definitions compiled into the
     * Smarty page are available to the sub-template — matching the behaviour of
     * Smarty's {include file="..."} in the parent template.
     *
     * If a .twig counterpart exists, it is rendered via the Twig environment instead.
     */
    public function renderPartial(string $templateName, array $vars): string
    {
        if (TemplateEngineOverride::SmartyRequested()) {
            return $this->smartyFallback()->render(templateName: $templateName, vars: $vars);
        }

        // Compute the .twig candidate: replace trailing .tpl with .twig, or use as-is.
        $twigCandidate = str_ends_with($templateName, '.tpl')
            ? substr($templateName, 0, -4) . '.twig'
            : $templateName;

        /** @var \Twig\Loader\FilesystemLoader $loader */
        $loader = $this->twig->getLoader();
        if ($loader->exists($twigCandidate)) {
            return $this->twig->render($twigCandidate, $vars);
        }

        // No .twig counterpart yet — fall back to Smarty using full-page context.
        // SmartyRenderer::render() assigns vars to the main SmartyPage and calls
        // fetch(), which replicates Smarty {include} shared-context semantics.
        return $this->smartyFallback()->render($templateName, $vars);
    }

    public function validators(): PageValidators
    {
        return $this->validators;
    }

    /**
     * Uses the validators of the page being rendered, so the validator
     * functions in its templates see the ones the page registered.
     */
    public function shareValidators(PageValidators $validators): void
    {
        $this->validators = $validators;
    }

    public function isValid(): bool
    {
        try {
            $this->validators->Validate();
            return $this->validators->AreAllValid();
        } catch (\Exception $ex) {
            Log::Error(message: 'Error during page validation: %s', args: $ex);
            return false;
        }
    }

    /**
     * The name of the .twig template that replaces a .tpl one.
     */
    private static function twigNameFor(string $templateName): string
    {
        return str_ends_with(haystack: $templateName, needle: '.tpl')
            ? substr(string: $templateName, offset: 0, length: -4) . '.twig'
            : $templateName;
    }
}
