<?php

require_once(ROOT_DIR . 'Controls/Dashboard/DashboardItem.php');
require_once(ROOT_DIR . 'Presenters/Dashboard/AnnouncementPresenter.php');

use LibreBooking\Common\Templating\TemplateRenderer;

class AnnouncementsControl extends DashboardItem implements IAnnouncementsControl
{
    private $presenter;

    public function __construct(TemplateRenderer $renderer)
    {
        parent::__construct($renderer);
        $this->presenter = new AnnouncementPresenter($this, new AnnouncementRepository(), PluginManager::Instance()->LoadPermission());
    }

    public function PageLoad()
    {
        $this->presenter->PageLoad();
        $this->Display('announcements.tpl');
    }

    public function SetAnnouncements($announcements)
    {
        $this->Assign('Announcements', $announcements);
    }
}

interface IAnnouncementsControl
{
    public function SetAnnouncements($announcements);
}
