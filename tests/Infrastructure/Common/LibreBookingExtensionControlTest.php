<?php

declare(strict_types=1);

require_once(__DIR__ . '/../../../lib/Common/namespace.php');
require_once(__DIR__ . '/../../../Domain/namespace.php');
require_once(__DIR__ . '/../../../Controls/Dashboard/DashboardItem.php');

use LibreBooking\Common\Templating\TemplateRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;

/**
 * The control and dashboard_item functions of LibreBookingExtension.
 * TwigRendererTest has the tests of render_partial. The controls are those of
 * Controls/, which read the configuration and render their templates with
 * the renderer of the extension.
 *
 * The translations are the translation keys, and the names of form fields
 * are the names of their form keys.
 */
class LibreBookingExtensionControlTest extends TestBase
{
    private const TEMPLATE = 'template.twig';

    private TwigRenderer $renderer;

    private SmartyPage $page;

    public function setUp(): void
    {
        parent::setUp();

        // Without the template cache nothing is written to tpl_c/twig
        $this->fakeConfig->SetKey(configDef: ConfigKeys::CACHE_TEMPLATES, value: false);

        $this->renderer = new TwigRenderer();
        $this->page = new SmartyPage();
    }

    /**
     * @param array<string, mixed> $smartyParams
     * @param list<array{array<string, mixed>, mixed}> $config the settings the control reads, as ConfigKeys definition and value
     */
    #[DataProvider('controls')]
    public function testControlHasTheOutputOfTheSmartyPlugin(
        string $source,
        array $smartyParams,
        string $expectedPart,
        array $config = []
    ): void {
        foreach ($config as [$definition, $value]) {
            $this->fakeConfig->SetKey(configDef: $definition, value: $value);
        }

        $html = $this->render(source: $source);

        $this->assertStringContainsString($expectedPart, $html);
        $this->assertSame($this->smartyPluginOutput(params: $smartyParams), $html);
    }

    /**
     * @return array<string, array{string, array<string, mixed>, string, 3?: list<array{array<string, mixed>, mixed}>}>
     */
    public static function controls(): array
    {
        return [
            'a control that writes its HTML directly' => [
                "{{ control('CaptchaControl') }}",
                ['type' => 'CaptchaControl'],
                'https://www.google.com/recaptcha/api.js',
                [[ConfigKeys::RECAPTCHA_ENABLED, true]],
            ],
            'a control that displays a Smarty template' => [
                "{{ control('CaptchaControl', {inputGroup: true}) }}",
                ['type' => 'CaptchaControl', 'inputGroup' => true],
                '<altcha-widget id="altcha"',
            ],
            'a control with a template' => [
                "{{ control('CheckboxControl', {'name-key': 'ALLOW_PARTICIPATION', 'label-key': 'Yes'}) }}",
                ['type' => 'CheckboxControl', 'name-key' => 'ALLOW_PARTICIPATION', 'label-key' => 'Yes'],
                '<button name="ALLOW_PARTICIPATION" type="button" class="btn btn-sm btn-default" value="">',
            ],
            'a control with named arguments and several variables' => [
                "{{ control(type: 'PopoverEditControl', params: {FieldId: 'scheduleName', "
                    . "FieldValue: 'Rooms & <Halls>', PrimaryKey: 7, ParameterName: 'SCHEDULE_NAME', "
                    . "SubmitUrl: 'schedules.php?action=updateSchedule', Required: true}) }}",
                [
                    'type' => 'PopoverEditControl',
                    'FieldId' => 'scheduleName',
                    'FieldValue' => 'Rooms & <Halls>',
                    'PrimaryKey' => 7,
                    'ParameterName' => 'SCHEDULE_NAME',
                    'SubmitUrl' => 'schedules.php?action=updateSchedule',
                    'Required' => true,
                ],
                'Rooms &amp; &lt;Halls&gt;',
            ],
        ];
    }

    public function testControlIsRenderedFromItsTwigTemplateWhenThereIsOne(): void
    {
        $source = "{{ control('CheckboxControl', {'name-key': 'ALLOW_PARTICIPATION', 'label-key': 'Yes'}) }}";
        $environment = $this->renderer->environment();
        $environment->setLoader(
            loader: new ChainLoader(loaders: [
                new ArrayLoader(templates: [
                    self::TEMPLATE => '[' . $source . ']',
                    'Controls/Checkbox.twig' => '<b>{{ name }}</b> {{ label }}',
                ]),
                $environment->getLoader(),
            ])
        );

        $this->assertSame(
            '[<b>ALLOW_PARTICIPATION</b> Yes]',
            $this->renderer->render(templateName: self::TEMPLATE)
        );
    }

    /**
     * The function is called directly. In a template Twig would close the
     * output buffers that a failed function leaves open.
     */
    public function testControlThatFailsLeavesNoOutputBufferOpen(): void
    {
        $environment = $this->renderer->environment();
        $environment->setLoader(
            loader: new ChainLoader(loaders: [
                new ArrayLoader(templates: ['Controls/Checkbox.twig' => '{{ name']),
                $environment->getLoader(),
            ])
        );
        $control = $environment->getFunction('control')?->getCallable();
        $this->assertIsCallable($control);
        $level = ob_get_level();

        try {
            $control('CheckboxControl', ['name-key' => 'ALLOW_PARTICIPATION', 'label-key' => 'Yes']);
            $this->fail('The control was rendered.');
        } catch (SyntaxError) {
            $this->assertSame($level, ob_get_level());
        }
    }

    #[DataProvider('namesThatAreNotControls')]
    public function testControlWithANameThatIsNotAControlIsAnError(string $name): void
    {
        try {
            $this->render(source: '{{ control(name) }}', context: ['name' => $name]);
            $this->fail('The template was rendered.');
        } catch (RuntimeError $error) {
            $cause = $error->getPrevious();

            $this->assertInstanceOf(InvalidArgumentException::class, $cause);
            $this->assertSame(sprintf('"%s" is not the name of a control.', $name), $cause->getMessage());
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function namesThatAreNotControls(): array
    {
        return [
            'an unknown name' => ['NoSuchControl'],
            'an empty name' => [''],
            'the base class of the controls' => ['Control'],
            'a file outside of Controls/' => ['../lib/Common/Date'],
            'a file in a directory of Controls/' => ['Dashboard/DashboardItem'],
            'a name with a line break after it' => ["CaptchaControl\n"],
        ];
    }

    /**
     * The renderer of the extension does not have the template of the item,
     * so the test fails when the item is given that renderer.
     */
    public function testDashboardItemIsRenderedWithItsOwnRendererLikeInSmarty(): void
    {
        $presenterRenderer = $this->createStub(TemplateRenderer::class);
        $presenterRenderer->method('renderControlTemplate')->willReturnMap([
            ['Dashboard/probe.tpl', ['title' => 'News'], '<b>Announcements & news</b>'],
        ]);
        $item = new class ($presenterRenderer) extends DashboardItem {
            public function PageLoad(): void
            {
                $this->Assign(name: 'title', value: 'News');
                $this->Display(templateName: 'probe.tpl');
            }
        };
        $this->page->assign(tpl_var: 'item', value: $item);

        $html = $this->render(source: '<div>{{ dashboard_item(item) }}</div>', context: ['item' => $item]);

        $this->assertSame('<div><b>Announcements & news</b></div>', $html);
        $this->assertSame($this->page->fetch(template: 'string:<div>{$item->PageLoad()}</div>'), $html);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $source, array $context = []): string
    {
        $environment = $this->renderer->environment();
        $environment->setLoader(
            loader: new ChainLoader(loaders: [
                new ArrayLoader(templates: [self::TEMPLATE => $source]),
                $environment->getLoader(),
            ])
        );

        return $this->renderer->render(templateName: self::TEMPLATE, vars: $context);
    }

    /**
     * The plugin prints the control.
     *
     * @param array<string, mixed> $params
     */
    private function smartyPluginOutput(array $params): string
    {
        ob_start();
        try {
            $this->page->DisplayControl(params: $params, template: $this->page->createTemplate('string:'));

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
