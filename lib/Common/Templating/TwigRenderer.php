<?php

use LibreBooking\Common\Templating\TemplateRenderer;
use LibreBooking\Common\Templating\TwigEnvironmentFactory;

/**
 * Renders templates with Twig.
 *
 * Templates are looked up in tpl/ and in the directory of the language that
 * was current when the renderer was created.
 *
 * While the templates are being migrated, the template of a control that
 * has no .twig file yet is rendered by Smarty: see renderControlTemplate().
 */
class TwigRenderer implements TemplateRenderer
{
    private const SMARTY_EXTENSION = '.tpl';

    private const TWIG_EXTENSION = '.twig';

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
     * The directories given to addTemplateDirectory(), for the Smarty
     * fallback.
     *
     * @var string[]
     */
    private array $addedTemplateDirectories = [];

    /**
     * Renders the control templates that have no .twig file yet. Created on
     * first use, so a page that is rendered with Twig alone never sets up
     * Smarty.
     */
    private ?SmartyRenderer $smartyFallback = null;

    private PageValidators $validators;

    /**
     * @param string $rootPath the path from the requested page back to Web/, which links are built from
     */
    public function __construct(?Resources $resources = null, string $rootPath = '')
    {
        $resources ??= Resources::GetInstance();
        $this->resources = $resources;
        $this->rootPath = $rootPath;
        // No language is loaded when the configured one is not supported
        $language = $resources->CurrentLanguage;
        $this->language = is_string(value: $language) ? $language : '';
        $config = Configuration::Instance();

        // ?debug only counts in debug mode, otherwise any visitor could switch off the template cache
        $debugRequested = isset($_GET['debug']) &&
            $config->GetKey(configDef: ConfigKeys::APP_DEBUG, converter: new BooleanConverter());
        $cacheTemplates = $config->GetKey(configDef: ConfigKeys::CACHE_TEMPLATES, converter: new BooleanConverter());

        $this->twig = TwigEnvironmentFactory::create(
            templateDirs: $this->templateDirectories(),
            cacheDir: ROOT_DIR . 'tpl_c/twig',
            debug: $debugRequested || !$cacheTemplates
        );

        $this->twig->addExtension(
            extension: new LibreBookingExtension(resources: $resources, renderer: $this, rootPath: $this->rootPath)
        );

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

        $this->addedTemplateDirectories[] = $dir;
        $this->smartyFallback?->addTemplateDirectory(dir: $dir);
    }

    /**
     * The controls still name their templates with the .tpl extension. Such
     * a name is rendered from the .twig file of the same name. When there is
     * none yet, Smarty renders the .tpl file, also with only the variables
     * of the control.
     */
    public function renderControlTemplate(string $templateName, array $vars): string
    {
        $twigName = self::twigNameFor(templateName: $templateName);

        if ($twigName === $templateName || $this->twig->getLoader()->exists(name: $twigName)) {
            return $this->twig->render(name: $twigName, context: $vars);
        }

        return $this->smartyFallback()->renderControlTemplate(templateName: $templateName, vars: $vars);
    }

    /**
     * The name of the .twig template that replaces a .tpl one. Any other
     * name is returned as it is.
     */
    private static function twigNameFor(string $templateName): string
    {
        if (!str_ends_with(haystack: $templateName, needle: self::SMARTY_EXTENSION)) {
            return $templateName;
        }

        return substr(string: $templateName, offset: 0, length: -strlen(self::SMARTY_EXTENSION))
            . self::TWIG_EXTENSION;
    }

    /**
     * It looks up its templates in the directories of this renderer.
     *
     * A SmartyPage takes the directory of the language that is current when
     * it is created, which may no longer be the language of this renderer.
     * Its directories are therefore set again.
     */
    private function smartyFallback(): SmartyRenderer
    {
        if ($this->smartyFallback === null) {
            $this->smartyFallback = new SmartyRenderer(resources: $this->resources, rootPath: $this->rootPath);
            $this->smartyFallback->smarty()->setTemplateDir($this->templateDirectories());
            foreach ($this->addedTemplateDirectories as $dir) {
                $this->smartyFallback->addTemplateDirectory(dir: $dir);
            }
        }

        return $this->smartyFallback;
    }

    /**
     * The directories that every renderer has, in the order they are
     * searched.
     *
     * @return string[]
     */
    private function templateDirectories(): array
    {
        return [
            ROOT_DIR . 'tpl',
            ROOT_DIR . 'lang/' . $this->language,
        ];
    }

    public function validators(): PageValidators
    {
        return $this->validators;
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
