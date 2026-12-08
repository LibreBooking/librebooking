<?php

require_once(ROOT_DIR . 'Presenters/Install/Installer.php');

interface IInstallerFactory
{
    /**
     * @param string $user the database user entered on the install page
     * @param string $password the password entered for that user
     */
    public function Create(string $user, string $password): Installer;
}

class InstallerFactory implements IInstallerFactory
{
    public function Create(string $user, string $password): Installer
    {
        return new Installer(user: $user, password: $password);
    }
}
