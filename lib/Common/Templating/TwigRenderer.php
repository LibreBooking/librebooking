<?php

use LibreBooking\Common\Templating\EngineSelector;
use LibreBooking\Common\Templating\TemplateRenderer;
use LibreBooking\Common\Templating\TwigEnvironmentFactory;

/**
 * Renders templates with Twig.
 *
 * Templates are looked up in tpl/ and in the directory of the language that
 * was current when the renderer was created, unless it is created with
 * other directories.
 *
 * While the templates are being migrated, the template of a control that
 * has no .twig file yet is rendered by Smarty: see renderControlTemplate().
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
     * The directories given to the constructor, if any.
     *
     * @var string[]|null
     */
    private ?array $givenTemplateDirectories;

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
     * @param string[]|null $templateDirectories the directories to look
     *                                           templates up in, in the
     *                                           order they are searched.
     *                                           Without them: tpl/ and the
     *                                           directory of the current
     *                                           language
     */
    public function __construct(
        ?Resources $resources = null,
        string $rootPath = '',
        ?array $templateDirectories = null
    ) {
        $resources ??= Resources::GetInstance();
        $this->resources = $resources;
        $this->rootPath = $rootPath;
        $this->givenTemplateDirectories = $templateDirectories;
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
        // Keep the Smarty fallback in sync so that when fetch()/fetchLocalized()
        // delegate to it, the assigned variables are available in the template.
        $this->smartyFallback?->assign($name, $value);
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
        $twigCandidate = EngineSelector::twigName(templateName: $templateName);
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
        $twigCandidate = EngineSelector::twigName(templateName: $resolvedName);

        $loader = $this->twig->getLoader();
        if ($loader instanceof \Twig\Loader\FilesystemLoader && file_exists(filename: $resolvedDir . '/' . $twigCandidate)) {
            // A namespace for exactly the resolved directory, so a template of the
            // same name in tpl/ or in another language cannot be picked instead
            $loader->setPaths(paths: [$resolvedDir], namespace: 'localized');
            return $this->twig->render(name: '@localized/' . $twigCandidate, context: $this->vars);
        }

        // Neither language directory has it: a regular template directory may
        if (!file_exists(filename: $resolvedDir . '/' . $resolvedName) && $loader->exists(name: EngineSelector::twigName(templateName: $templateName))) {
            return $this->twig->render(name: EngineSelector::twigName(templateName: $templateName), context: $this->vars);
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
        $twigName = EngineSelector::twigName(templateName: $templateName);

        if ($twigName === $templateName || $this->twig->getLoader()->exists(name: $twigName)) {
            // Page variables stay visible to control templates, as with Smarty's parent data
            return $this->twig->render(name: $twigName, context: array_merge($this->vars, $vars));
        }

        return $this->smartyFallback()->renderControlTemplate(templateName: $templateName, vars: $vars);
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
            foreach ($this->vars as $name => $value) {
                $this->smartyFallback->assign(name: $name, value: $value);
            }
        }

        return $this->smartyFallback;
    }

    /**
     * The directories that the renderer has from its creation, in the order
     * they are searched.
     *
     * @return string[]
     */
    private function templateDirectories(): array
    {
        return $this->givenTemplateDirectories ?? [
            ROOT_DIR . 'tpl',
            ROOT_DIR . 'lang/' . $this->language,
        ];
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
