<?php

require_once(ROOT_DIR . 'Controls/Control.php');

abstract class DashboardItem extends Control
{
    protected function Display($templateName)
    {
        parent::Display("Dashboard/$templateName");
    }

    protected function Assign($name, $value)
    {
        $this->Set($name, $value);
    }
}
