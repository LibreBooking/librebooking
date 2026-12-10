<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/Install/Installer.php');
require_once(ROOT_DIR . 'Presenters/Install/MySqlScript.php');
require_once(ROOT_DIR . 'Presenters/Install/InstallationResult.php');

/**
 * Runs one script the way the installer runs it, for scripts that the
 * installer itself would not run: those of a schema version that is no
 * longer supported, or of one that the database already records.
 */
class InstallerThatRunsSingleScripts extends Installer
{
    public function __construct(private readonly string $scriptUser, private readonly string $scriptPassword)
    {
        parent::__construct(user: $scriptUser, password: $scriptPassword);
    }

    public function RunScript(
        string $hostSpec,
        string $databaseName,
        string $path,
        bool $inTransaction = false,
    ): InstallationResult {
        return $this->ExecuteScript(
            hostname: $hostSpec,
            database_name: $databaseName,
            db_user: $this->scriptUser,
            db_password: $this->scriptPassword,
            script: new MySqlScript(path: $path),
            inTransaction: $inTransaction,
        );
    }
}
