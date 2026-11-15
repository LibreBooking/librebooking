<?php

use LibreBooking\Common\Templating\TemplateRenderer;

abstract class Control
{
    /**
     * Renders the control's templates.
     */
    private TemplateRenderer $renderer;

    /**
     * @var string
     */
    protected $id = null;

    /**
     * The variables of the control. Its templates must use only these.
     *
     * @var array<string, mixed>
     */
    private array $data = [];

    public function __construct(TemplateRenderer $renderer)
    {
        $this->renderer = $renderer;
        $this->id = uniqid();
    }

    public function Set($var, $value)
    {
        $this->data[$var] = $value;
    }

    /**
     * Renders with the given renderer from now on, e.g. the page's Twig renderer for controls
     * that were created before the page chose its template engine.
     */
    public function UseRenderer(TemplateRenderer $renderer): void
    {
        $this->renderer = $renderer;
    }

    protected function Get($var)
    {
        // Like the Smarty data object this replaces, fall back to the page's variables
        if (array_key_exists($var, $this->data)) {
            return $this->data[$var];
        }
        return $this->renderer->getTemplateVars($var);
    }

    protected function Display($templateName)
    {
        echo $this->renderer->renderControlTemplate(templateName: $templateName, vars: $this->data);
    }

    abstract public function PageLoad();
}
