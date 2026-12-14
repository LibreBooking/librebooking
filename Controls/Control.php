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

    protected function Get($var)
    {
        return $this->data[$var] ?? null;
    }

    protected function Display($templateName)
    {
        echo $this->renderer->renderControlTemplate(templateName: $templateName, vars: $this->data);
    }

    abstract public function PageLoad();
}
