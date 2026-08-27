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
    }

    /**
     * Twig is the primary engine; Smarty is only built the first time a template
     * has no .twig counterpart.
     */
    private function smartyFallback(): SmartyRenderer
    {
        return $this->smartyFallback ??= new SmartyRenderer(resources: $this->resources, rootPath: $this->rootPath);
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
        return $this->render(templateName: $templateName);
    }

    public function getTemplateVars(?string $name = null): mixed
    {
        if ($name === null) {
            return $this->vars;
        }
        return $this->vars[$name] ?? null;
    }

    /**
     * Not implemented yet. The localized lookup is added together with the
     * first email templates.
     */
    public function fetchLocalized(string $templateName, bool $enforceCustomTemplate): string
    {
        throw new LogicException('TwigRenderer does not render localized templates yet');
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
        $twigCandidate = str_ends_with(haystack: $templateName, needle: '.tpl')
            ? substr(string: $templateName, offset: 0, length: -4) . '.twig'
            : $templateName;

        if ($this->twig->getLoader()->exists(name: $twigCandidate)) {
            return $this->twig->render(name: $twigCandidate, context: $vars);
        }

        // No .twig template yet: let Smarty render the original .tpl
        return $this->smartyFallback()->renderControlTemplate(templateName: $templateName, vars: $vars);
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
}
