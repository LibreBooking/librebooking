<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Controls/Control.php');

use LibreBooking\Common\Templating\TemplateRenderer;

class ControlTest extends TestBase
{
    /**
     * Random bytes in the name of a fixture directory, enough to keep the
     * names of concurrent test runs apart.
     */
    private const UNIQUE_NAME_BYTES = 8;

    private ?string $compileDir = null;

    public function tearDown(): void
    {
        if ($this->compileDir !== null) {
            array_map(callback: unlink(...), array: glob($this->compileDir . '/*') ?: []);
            rmdir($this->compileDir);
            $this->compileDir = null;
        }

        parent::tearDown();
    }

    public function testGetReturnsWhatWasSet(): void
    {
        $control = new ControlTestControl(new SmartyRenderer());
        $items = ['first', 'second'];

        $control->Set(var: 'text', value: 'value');
        $control->Set(var: 'items', value: $items);
        $control->Set(var: 'nothing', value: null);

        $this->assertSame('value', $control->Read(var: 'text'));
        $this->assertSame($items, $control->Read(var: 'items'));
        $this->assertNull($control->Read(var: 'nothing'));
    }

    public function testGetReturnsNullForAVariableThatWasNotSet(): void
    {
        $control = new ControlTestControl(new SmartyRenderer());

        $this->assertNull($control->Read(var: 'NeverSet'));
    }

    public function testSetReplacesAnEarlierValue(): void
    {
        $control = new ControlTestControl(new SmartyRenderer());

        $control->Set(var: 'text', value: 'first');
        $control->Set(var: 'text', value: 'second');

        $this->assertSame('second', $control->Read(var: 'text'));
    }

    public function testGetFallsBackToAVariableOfTheRenderer(): void
    {
        $renderer = new SmartyRenderer();
        $renderer->assign(name: 'PageVariable', value: 'page');
        $renderer->assign(name: 'Shadowed', value: 'page');
        $control = new ControlTestControl($renderer);
        $control->Set(var: 'Shadowed', value: 'control');

        $this->assertSame('page', $control->Read(var: 'PageVariable'));
        $this->assertSame('control', $control->Read(var: 'Shadowed'));
    }

    public function testUseRendererSwitchesTheRenderer(): void
    {
        $control = new ControlTestControl(new SmartyRenderer());
        $renderer = $this->createMock(TemplateRenderer::class);
        $renderer->expects($this->once())
            ->method('renderControlTemplate')
            ->with('Controls/Some.tpl', [])
            ->willReturn('other');

        $control->UseRenderer($renderer);

        $this->expectOutputString('other');

        $control->Show(templateName: 'Controls/Some.tpl');
    }

    public function testDisplayPrintsWhatTheRendererReturnsForTheControlsVariables(): void
    {
        $renderer = $this->createMock(TemplateRenderer::class);
        $renderer->expects($this->once())
            ->method('renderControlTemplate')
            ->with('Controls/Some.tpl', ['first' => 1, 'second' => 'two'])
            ->willReturn('rendered');
        $control = new ControlTestControl($renderer);
        $control->Set(var: 'first', value: 1);
        $control->Set(var: 'second', value: 'two');

        $this->expectOutputString('rendered');

        $control->Show(templateName: 'Controls/Some.tpl');
    }

    public function testDisplayWithoutVariablesPassesNoneToTheRenderer(): void
    {
        $renderer = $this->createMock(TemplateRenderer::class);
        $renderer->expects($this->once())
            ->method('renderControlTemplate')
            ->with('Controls/Some.tpl', [])
            ->willReturn('');
        $control = new ControlTestControl($renderer);

        $this->expectOutputString('');

        $control->Show(templateName: 'Controls/Some.tpl');
    }

    public function testTheTemplateSeesTheControlsVariablesButNotThoseOfThePage(): void
    {
        $renderer = $this->smartyRenderer();
        $renderer->assign(name: 'PageVariable', value: 'page');
        $control = new ControlTestControl($renderer);
        $control->Set(var: 'Own', value: 'own');

        $this->expectOutputString('[][own]');

        $control->Show(templateName: 'string:[{$PageVariable}][{$Own}]');
    }

    public function testAVariableSetBetweenTwoDisplaysIsInTheSecondOne(): void
    {
        $control = new ControlTestControl($this->smartyRenderer());
        $control->Set(var: 'Text', value: 'first');

        $this->expectOutputString('[first][second]');

        $control->Show(templateName: 'string:[{$Text}]');
        $control->Set(var: 'Text', value: 'second');
        $control->Show(templateName: 'string:[{$Text}]');
    }

    /**
     * The compiled template of the control is written to the compile
     * directory of the page, which only that page was given.
     */
    public function testAControlTagRendersTheControlWithThePageItIsOn(): void
    {
        $page = $this->smartyRenderer()->smarty();

        $output = $page->fetch(
            template: 'string:{control type="PopoverEditControl" FieldId="f" PrimaryKey=1'
            . ' ParameterName="name" SubmitUrl="r.php"}'
        );

        $this->assertStringContainsString('data-popover-edit=', $output);
        $this->assertNotEmpty(glob($this->compileDir . '/*PopoverEdit.tpl.php'));
    }

    /**
     * Creates a renderer that compiles into a directory of its own, so the
     * tests leave nothing in the compile directory of the application.
     */
    private function smartyRenderer(): SmartyRenderer
    {
        if ($this->compileDir === null) {
            $compileDir = sys_get_temp_dir() . '/control-test-compile-' . bin2hex(random_bytes(self::UNIQUE_NAME_BYTES));
            mkdir($compileDir);
            $this->compileDir = $compileDir;
        }

        $renderer = new SmartyRenderer();
        $renderer->smarty()->setCompileDir(compile_dir: $this->compileDir);

        return $renderer;
    }
}

class ControlTestControl extends Control
{
    public function PageLoad(): void
    {
    }

    public function Read(string $var): mixed
    {
        return $this->Get($var);
    }

    public function Show(string $templateName): void
    {
        $this->Display($templateName);
    }
}
