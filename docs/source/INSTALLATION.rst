LibreBooking Installation
=========================

.. note::
   For users without web hosting service or existing environment, packages like
   `XAMMP <https://www.apachefriends.org/>`__ or `WampServer
   <http://www.wampserver.com/en/>`__ can help you get set up quickly.

Fresh Installation
------------------

Server Configuration
~~~~~~~~~~~~~~~~~~~~

LibreBooking requires PHP 8.4 or newer. The project only aims to support the
current PHP release and the release before it (PHP 8.5 and 8.4 as of
2026-11-16), so the minimum PHP version rises as new PHP versions are
released. Each increase is announced as a breaking change in the release
notes of a major release.

In an **Apache** or similar server environment, some required modules
for LibreBooking may not be enabled by default. The following modules
(or their equivalents) are often not enabled as part of a standard
installation but should be enabled for the proper operation of the
LibreBooking application:

-  headers
-  rewrite

The enabled modules in an **Apache2** environment can be verified as
follows:

.. code:: bash

   apachectl -M

If required modules are not present in the enabled list, modules can be
enabled in an **Apache2** environment as follows:

.. code:: bash

   sudo a2enmod headers
   sudo a2enmod rewrite
   sudo service apache2 restart

Application Deployment to Server
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

Move the contents of the directory to your webserver’s document root (or
subsite). If you don’t have direct access to your document root or use a
hosting service, then transfer the directory to your web server’s
document root using FTP or `WinSCP <https://winscp.net/>`__.
Alternatively, you can clone the application directly from the official GitHub repository:

.. code-block:: bash

    git clone https://github.com/LibreBooking/librebooking.git

.. important::
   The document root (or subsite) must point at the LibreBooking project
   directory itself, **not** at its ``Web`` subdirectory. LibreBooking can be
   installed directly at the document root or in a subdirectory/subsite
   underneath it (e.g. ``https://example.com/librebooking/``), but the public
   URL must always include ``/Web/`` (e.g. ``https://example.com/Web/`` or
   ``https://example.com/librebooking/Web/``). Pointing the document root
   directly at ``Web`` and omitting ``/Web/`` from the URL is not supported —
   it breaks navigation links and login/SSO redirects.

After copying or cloning the application to your web server:

Install PHP dependencies using Composer:

   .. code-block:: bash

       cd librebooking
       # Install without the developer dependencies
       composer install --no-dev
       # If you will be working on the code then use: `composer install`

Copy ``/config/config.dist.php`` to ``/config/config.php`` and adjust
the settings for your environment.

Important! The web server must have write access to the following directories:

-  ``/tpl_c`` - Template compilation cache
-  ``/tpl`` - Template files
-  ``/uploads`` - File uploads (if enabled)
-  Configured log directory (if logging is enabled)

Recommended permissions are 0755 for directories and 0644 for files, with the
web server user having write access.

`Want to know why? <http://www.smarty.net/docs/en/variable.compile.dir.tpl>`__

LibreBooking will not work if PHP
`session.autostart <http://www.php.net/manual/en/session.configuration.php#ini.session.auto-start>`__
is enabled. Ensure this setting is disabled.

Application Configuration
~~~~~~~~~~~~~~~~~~~~~~~~~

You can configure LibreBooking to fit your environment and needs or use the
minimal default settings which should be enough for the application to work.

Copy ``/config/config.dist.php`` to ``/config/config.php`` and adjust
the settings for your environment.

Set ``script.url`` to the public URL of LibreBooking's ``Web`` directory. For
example:

.. code-block:: php

    'script.url' => 'https://example.com/librebooking/Web',

If ``script.url`` is empty, LibreBooking displays a persistent configuration
warning to all users because some application features will not work
correctly. Docker and other environment-based deployments can set the same
value with ``LB_SCRIPT_URL``.

For detailed information on all configuration options, see :doc:`BASIC-CONFIGURATION`
for essential settings or :doc:`ADVANCED-CONFIGURATION` for comprehensive options.

The admin email address can be set in the ``config/config.php`` file in the
settings array as ``'admin.email' => 'admin@example.com'``

When you later register an account with the admin email address, the user will be given
admin privileges.

In addition, to allow resource image uploads, the web server must also have
read/write access to your configurable uploads directory specified by
``'uploads' => ['image.upload.directory' => 'path']`` in the ``config.php``.

By default, LibreBooking uses standard username/password for user
authentication.

Alternatively, you can use LDAP or Active Directory authentication. See
:doc:`LDAP-Authentication` or :doc:`ActiveDirectory-Authentication` for setup
instructions.

.. note::
   If you try to load the application at this time (eg.
   http://localhost/librebooking/Web/), you will probably get a white page.

This is because there is no backend database configured yet. So continue on …

If you want you could try running the :ref:`Preflight Check <preflight-check>` now to check your
work. But make sure to continue on to the next section to setup the database.

Database Setup
~~~~~~~~~~~~~~
Edit the configuration file to set up the database connection.

Open the configuration file (located at `config/config.php`) and ensure the
following database settings are properly filled out:

.. code-block:: php

    return [
        'settings' => [
            'database' => [
                'type' => 'mysql',
                'user' => 'lb_user',         // Database user with permission to access the LibreBooking database
                'password' => 'password',    // Database password
                'hostspec' => '127.0.0.1',   // IP address, DNS name, or named pipe
                'name' => 'librebooking',    // Name of the database used by LibreBooking
            ],
        ]
    ];

Ensure that the database user has the necessary privileges to create the
database (if it does not exist), and to create, read, insert, update, and
modify tables within it.

You have 2 ways to set up your database for the application to work.

Automatic Database Setup (Recommended)
^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^^

You must have the application configured correctly before running the
automated install.

| The automated database setup only supports MySQL at this time.
| To run the automated database setup, make sure to first set an installation
| password in the configuration file:

.. code-block:: php

    return [
        'settings' => [
            'install.password' => 'your_secure_password',
        ]
    ];

This password is required to access the installer.

Then, navigate to the ``/Web/install`` directory in a web browser and follow
the on-screen instructions.

The installer only installs into a database that does not exist yet or that
contains no tables. It never drops or empties an existing database: if the
database already has tables, the installation is refused and nothing is
changed.

The "Create the database user" option keeps an account that already exists,
including its password and the rights it already has, and grants it rights on
the LibreBooking database. If that existing password differs from the one
in ``config.php``, the installer stops before it creates any tables. Correct
one of the two and run the installation again.

The installer creates the tables, loads the initial data and then applies the
database upgrades. It stops at the first script that fails and runs nothing
after it. What to do next depends on where it stopped, and the installer says
which of the two it is:

-  **While creating the tables or loading the initial data.** No schema
   version is recorded, so the upgrade is not offered. Correct the problem,
   remove the tables that were created, and run the installation again.
-  **In an upgrade script.** The tables and the initial data are in place and
   the database records the schema version it reached. Either correct the
   problem and run the upgrade, which finishes the installation, or remove
   the tables and run the installation again.

If you leave the tables of the first case in place, the install page says
that the schema version cannot be determined and offers nothing, because it
cannot tell them from an installation that lost its version history (see
`Database`_ under "Upgrading").

The sample data is the exception: when only the sample data fails to load,
LibreBooking is installed and usable, and the installer says that the sample
data is incomplete.

.. note::
   Some may see directory permission issues displayed on the page.
   The web server must have write access to ``/librebooking/tpl_c`` and
   ``/librebooking/tpl``.
   If you cannot provide the required permission. Contact your web server
   administrator or hosting service to resolve or run the manual install

Manual Database Setup
^^^^^^^^^^^^^^^^^^^^^

| The packaged database scripts make assumptions about your desired
  database configuration and set default values.
| Please edit them to suit your environment before running. The files
  are located in ``librebooking/database_schema/``
|
| The following SQL files are available:
| - ``create-db.sql`` - Creates the database
| - ``create-user.sql`` - Creates the database user (optional)
| - ``create-schema.sql`` - Creates the base table structure
| - ``create-data.sql`` - Inserts the initial application data
| - ``database_schema/upgrades/*/schema.sql`` - Database schema upgrades
| - ``database_schema/upgrades/*/data.sql`` - Database data upgrades
| - ``sample-data-utf8.sql`` - Sample data for testing (optional)
| - ``sample-data-large-utf8.sql`` - Larger sample dataset with 150 resources,
|   20 users, 9 groups, etc. (optional, requires ``sample-data-utf8.sql`` first)
|

.. important::
   **Correct Import Order**

   The automated installer (Web/install) follows this sequence:

   1. ``create-schema.sql`` - Base table structure
   2. ``create-data.sql`` - Initial data
   3. All upgrade scripts in ``database_schema/upgrades/``, in version order;
      for each version ``schema.sql`` first and then ``data.sql``
   4. ``sample-data-utf8.sql`` (optional) - Sample data for testing
   5. ``sample-data-large-utf8.sql`` (optional) - Larger sample dataset;
      must be loaded after ``sample-data-utf8.sql``

.. _importing-sql-files:

.. warning::
   **Importing from the command line**

   Import a file like this, so that the import stops at the first error:

   .. code-block:: bash

      mysql -u USER -p DATABASE < database_schema/create-schema.sql

   -  Do not use ``--force``.
   -  Do not use ``source`` in an interactive session, unless the client was
      started with ``--abort-source-on-error``.
   -  Do not import the ``data.sql`` of an upgrade when its ``schema.sql``
      reported an error.

   The data script of an upgrade records its schema version. An import that
   carries on after an error records a version for changes that were not made.

| Import the SQL files in the following order (we recommend
  `phpMyAdmin <https://www.phpmyadmin.net/>`__):

| On a remote host with no database creation privileges
| If you are installing LibreBooking on a remote host, please follow
  these steps.
| These steps assume you are using cPanel and have the ability to create
  databases via the cPanel tool and phpMyAdmin.

Adding the database and user

Select the MySQL Databases tool

Add a new user with username and password of your choice. This will be
the database user and database password set in your LibreBooking config
file.

**Please be aware that some hosts will prefix your database user name.**

| Create a new database with whatever name you choose.
| This will be the name of the database in your LibreBooking config
  file. ‘librebooking’ is the recommended database name.

**Please be aware that some hosts will prefix your database name.**

| Associate the new user with the new database, giving the user
  permission to SELECT, CREATE, UPDATE, INSERT and DELETE.
| Click the ‘Add User to Db’ button. ‘Creating tables’
| Open phpMyAdmin.
| Click on the database name that you just created in the left panel.
| Click the SQL tab at the top of the page.
| Import ``/database_schema/create-schema.sql`` to librebooking (or
  whatever database name was used in the creation process)
| Import ``/database_schema/create-data.sql`` to librebooking (or
  whatever database name was used in the creation process)
| Import all upgrade scripts from ``/database_schema/upgrades/`` in version order.
  For each version directory (2.9, 3.0, 4.0, etc.), import first the ``schema.sql``
  then the ``data.sql`` file.

| If you have database creation privileges in MySQL
| Open ``/database_schema/create-db.sql`` to create the database
| Import ``/database_schema/create-schema.sql`` to create the table structure
| Import ``/database_schema/create-data.sql`` to populate initial data
| Import all upgrade scripts from ``/database_schema/upgrades/`` in version order.
  For each version directory, import ``schema.sql`` then ``data.sql``.
| Optionally - import ``/database_schema/sample-data-utf8.sql`` to add
  sample application data (this will create 2 test users: admin/password
  and user/password for testing your installation).
| Optionally - import ``/database_schema/sample-data-large-utf8.sql`` to add
  a larger sample dataset (150 resources, 20 users, 9 groups). This file
  must be loaded after ``sample-data-utf8.sql``.

A helper script ``database_schema/setup-database.sh`` is provided that
automates all of the above steps and optionally loads sample data. It erases
any existing database of the same name, and works with either the ``mariadb``
or the ``mysql`` client:

.. code-block:: bash

   ./database_schema/setup-database.sh

With no options the script connects as ``root`` through the local socket,
asks for confirmation and asks whether to load sample data. The connection is
set with environment variables:

``DB_NAME``
  Database name. Default: ``librebooking``.

``DB_HOST``
  Database host. Default: the local socket, or ``127.0.0.1`` when ``DB_PORT``
  is set.

``DB_PORT``
  Database port. When it is set the connection uses TCP, also for the host
  ``localhost``. Default: the default of the client.

``DB_USER``
  Database user, which needs the privileges to drop and create the database.
  Default: ``root``.

``DB_PASSWORD``
  Database password. An empty value means no password. Default: not set,
  which leaves a ``MYSQL_PWD`` of the caller in effect. A password in an
  option file of the client, such as ``~/.my.cnf``, takes precedence over
  ``DB_PASSWORD``.

To run the script unattended, for example from a CI job, pass ``--yes``. It
then asks nothing and loads no sample data, and exits with a non-zero status
when a step fails:

.. code-block:: bash

   DB_HOST=127.0.0.1 DB_PORT=3306 DB_USER=root DB_PASSWORD=secret \
       ./database_schema/setup-database.sh --yes

``--sample-data=none``, ``--sample-data=small`` or ``--sample-data=large``
selects the sample data without asking, and ``--sample-data-file=FILE`` loads
the SQL file ``FILE`` in its place. The script only needs the files of the
``database_schema`` directory. Run it with ``--help`` for a summary.

.. _background-jobs:

Scheduled Jobs (Cron)
~~~~~~~~~~~~~~~~~~~~~

LibreBooking requires background jobs for features like reminder emails.

For stand-alone (non-container) deployments, set up host cron entries to
execute the job scripts directly with PHP.
Example crontab (adjust PHP binary path and LibreBooking path):

.. code-block:: text

   * * * * * /usr/bin/env php -f /var/www/librebooking/Jobs/autorelease.php
   * * * * * /usr/bin/env php -f /var/www/librebooking/Jobs/sendreminders.php
   * * * * * /usr/bin/env php -f /var/www/librebooking/Jobs/sendmissedcheckin.php
   * * * * * /usr/bin/env php -f /var/www/librebooking/Jobs/sendwaitlist.php
   0 0 * * * /usr/bin/env php -f /var/www/librebooking/Jobs/sendseriesend.php
   0 0 * * * /usr/bin/env php -f /var/www/librebooking/Jobs/sessioncleanup.php
   0 1 * * * /usr/bin/env php -f /var/www/librebooking/Jobs/deleteolddata.php

What each job does, and the configuration settings that control it:

**Jobs/autorelease.php**
  Releases reservations on resources that require check-in when the owner
  has not checked in within the resource's configured auto-release time.
  Only affects resources with an auto-release value set in Manage
  Resources.

**Jobs/sendreminders.php**
  Sends the reservation start and end reminder emails that users request.
  Requires ``email.enabled``; users can only configure reminders when
  ``reservation.reminders.enabled`` is true.

**Jobs/sendmissedcheckin.php**
  Emails the reservation owner when they miss the check-in time for a
  reservation that requires check-in. Requires ``email.enabled``.

**Jobs/sendwaitlist.php**
  Notifies users on a waitlist when the resource and time they requested
  become available. Requires ``email.enabled``; the waitlist feature is
  enabled with ``reservation.allow.wait.list``.

**Jobs/sendseriesend.php**
  Emails owners of recurring reservation series one week before the last
  occurrence, for users who opted in to this notification. Requires
  ``email.enabled``.

**Jobs/sessioncleanup.php**
  Removes stale user session records from the database.

**Jobs/deleteolddata.php**
  Permanently deletes announcements, blackouts, and reservations older
  than ``cleanup.years.old.data`` years. Each data type is only deleted
  if its setting is enabled: ``cleanup.delete.old.announcements``,
  ``cleanup.delete.old.blackouts``, or
  ``cleanup.delete.old.reservations``.

.. _preflight-check:

Preflight Check
~~~~~~~~~~~~~~~

At any point during or after installation, you can run the preflight check to
verify that your server meets all the requirements for LibreBooking:

.. code-block:: bash

    composer preflight

This validates:

- PHP version and required/optional extensions
- Composer dependencies are installed
- Configuration file (``config/config.php``) exists and is valid
- Required directories are writable
- Database connection and schema

Missing or invalid configuration will be reported as a failure. Database issues
may also be reported as either failures or warnings, depending on the issue.

To pass options, use ``--`` so Composer forwards them to the script:

.. code-block:: bash

    composer preflight -- --skip-db
    composer preflight -- --help

You can also run the script directly with PHP:

.. code-block:: bash

    php lib/preflight.php --skip-db

Available options:

``--no-color``
  Disable colored output

``--skip-db``
  Skip the database connection check

``--help``
  Show help


You are done. Try to load the application at (eg.
http://yourhostname/librebooking/Web/).

Docker Installation (Recommended)
----------------------------------

LibreBooking can be easily deployed using Docker containers, which provides a
consistent environment and simplifies setup. This is the recommended method for
new installations.

Prerequisites
~~~~~~~~~~~~~

-  Docker and Docker Compose installed on your system
-  Basic understanding of Docker concepts

Quick Start with Docker Compose
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

1. **Create a docker-compose.yml file:**

   .. code-block:: yaml

      name: librebooking

      services:
        db:
          image: linuxserver/mariadb:10.6.13
          restart: always
          volumes:
            - db_data:/config
          environment:
            - PUID=1000
            - PGID=1000
            - TZ=America/New_York
            - MYSQL_ROOT_PASSWORD=your_secure_root_password

        app:
          image: librebooking/librebooking:develop # or use tagged version
          restart: always
          depends_on:
            - db
          ports:
            - "80:80"
          volumes:
            - app_config:/config
          environment:
            - LB_DB_NAME=librebooking
            - LB_DB_USER=lb_user
            - LB_DB_USER_PWD=your_secure_user_password
            - LB_DB_HOST=db
            - LB_INSTALL_PWD=your_installation_password
            - TZ=America/New_York

      volumes:
        db_data:
        app_config:

2. **Start the services:**

   .. code-block:: bash

      docker-compose up -d

3. **Complete the installation:**

   -  Open your browser to ``http://localhost/install``
   -  Enter the installation password (``LB_INSTALL_PWD`` from docker-compose.yml)
   -  Enter database root user: ``root``
   -  Enter database root password (``MYSQL_ROOT_PASSWORD`` from docker-compose.yml)
   -  Select "Create the database" and "Create the database user"
   -  Click the register link to create your admin account

Docker Environment Variables
~~~~~~~~~~~~~~~~~~~~~~~~~~~~

**Required Environment Variables (when config.php doesn't exist):**

``LB_DB_NAME``
  Database name for LibreBooking (e.g., ``librebooking``)

``LB_DB_USER``
  Database username (e.g., ``lb_user``)

``LB_DB_USER_PWD``
  Database user password

``LB_DB_HOST``
  Database hostname (e.g., ``db`` when using docker-compose)

``LB_INSTALL_PWD``
  Password for accessing the installation wizard

``TZ``
  Timezone (e.g., ``America/New_York``, ``Europe/London``)

**Optional Environment Variables:**

``LB_ENV``
  Environment mode: ``production`` (default) or ``dev``

``LB_LOGGING_FOLDER``
  Log directory (default: ``/var/log/librebooking``)

``LB_LOGGING_LEVEL``
  Logging level: ``none`` (default), ``debug``, ``error``

``LB_LOGGING_SQL``
  Enable SQL logging: ``false`` (default), ``true``

Docker Image Versions
~~~~~~~~~~~~~~~~~~~~~

**Stable Release:**

.. code-block:: bash

   docker pull librebooking/librebooking:v3.0.3

**Development Version:**

.. code-block:: bash

   docker pull librebooking/librebooking:develop

Persistent Data Storage
~~~~~~~~~~~~~~~~~~~~~~~

To persist data beyond container lifecycle, mount these directories:

**Configuration:**
  Mount ``/config`` volume to persist configuration files

**File Uploads:**
  Mount ``/var/www/html/Web/uploads/images`` for uploaded images
  Mount ``/var/www/html/uploads/reservation`` for reservation attachments

Background Jobs (Cron)
~~~~~~~~~~~~~~~~~~~~~~

LibreBooking requires background jobs for features like reminder emails.
See :ref:`background-jobs` for a description of each job and the
configuration settings that control it.

**Docker/Container deployments**

The recommended approach is to run cron in a dedicated container instance.
Run the main app container as non-root ``www-data``, and run a second
container from the same image with ``root`` and
``/usr/local/bin/cron.sh`` as the entrypoint.

Example docker-compose services:

.. code-block:: yaml

   services:
     app:
       image: librebooking/librebooking:develop # or use tagged version
       user: 'www-data'

     cron:
       image: librebooking/librebooking:develop # or use tagged version
       user: 'root'
       entrypoint: /usr/local/bin/cron.sh

Or run them manually:

.. code-block:: bash

   # For example run the sendreminders.php job
   docker exec <container_name> php -f /var/www/html/Jobs/sendreminders.php

Docker Troubleshooting
~~~~~~~~~~~~~~~~~~~~~~

**Container won't start:**
  -  Check Docker logs: ``docker-compose logs app``
  -  Verify environment variables are set correctly
  -  Ensure database container is running: ``docker-compose ps``

**Cannot access installation:**
  -  Verify port mapping: ``docker-compose ps``
  -  Check firewall settings
  -  Ensure ``LB_INSTALL_PWD`` is set

**Database connection failed:**
  -  Verify database container is healthy: ``docker-compose logs db``
  -  Check database environment variables match between services
  -  Ensure containers are on the same network

**Configuration not persisting:**
  -  Verify volume mounts are correct
  -  Check container has write permissions to volumes
  -  Use named volumes instead of bind mounts for easier management

For more detailed Docker configuration options and advanced setups, see the
`LibreBooking Docker repository <https://github.com/LibreBooking/docker>`__.

Registering the Administrator Account
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

After the database has been set up you will need to register the account
for your application administrator. Navigate to register.php register an
account with email address set as the ``'admin.email'`` value in your configuration.

Grant administrator permissions only to trusted users. Administrator accounts
can change configuration, users, groups, resources, schedules, announcements,
reservations, templates, and other content that may be shown to other users or
sent by email. Use the smallest administrator role needed for the user's
responsibilities, and remove administrator access when it is no longer needed.

Upgrading
---------

Upgrading from a previous version of LibreBooking (or Booked 2.x and phpScheduleIt 2.x)
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

The steps for upgrading from a previous version of LibreBooking are very
similar to the steps described above in Application Deployment to
Server.

Recommended
^^^^^^^^^^^

| The recommended approach is to backup your current LibreBooking files,
  then upload the new files to the that same location.
| This prevents any old files from interfering with new ones. After the
  new files are uploaded, copy your old ``config/config.php`` file to
  the config directory in the new version.
| Then run ``/Web/install/configure.php`` to bring your config file up
  to date.
| If you have any uploaded resource images you will need to copy them
  from their old location to the new one.

Alternative
^^^^^^^^^^^

| An alternative upgrade approach is to overwrite the current
  LibreBooking files with the new ones.
| If doing this, you must delete the contents of ``/tpl_c``. This
  approach will not allow you to roll back and will not clear out any
  obsolete files.

Database
^^^^^^^^

After the application files have been upgraded you will need to upgrade
the database.

This release upgrades a database from schema version 2.8 or later. That is
the schema of Booked Scheduler 2.8.2 (June 2020) and later, and every
LibreBooking release uses it or a later one. The schema version is separate
from the LibreBooking release number; `Manual Database Upgrade`_ shows how to
read it.

The install page (``/Web/install``) shows the schema version that this release
needs and the schema version of the database, and offers the upgrade when the
database is behind. The releases that need each schema version are:

============== =====================
Schema version LibreBooking releases
============== =====================
2.8            2.8.x
3.0            3.0.0 to 4.0.0
4.0            4.1.0 to 8.0.0
4.1            releases after 8.0.0
============== =====================

The automatic upgrade runs nothing when the schema version is older than
2.8, or when it cannot be read because the ``dbversion`` table is missing or
empty. What to do depends on which of the two it is:

-  **The schema version is older than 2.8.** First upgrade the database with
   LibreBooking 8.0 and then with this release. If an earlier upgrade of that
   database is known to have stopped part-way, restore it from a backup
   before you start: LibreBooking 8.0 can record a half-applied upgrade to
   schema 2.2 as complete.
-  **The** ``dbversion`` **table is missing or empty.** The installer cannot
   tell which of two cases this is, so it changes nothing and leaves the
   choice to you:

   -  *A new installation that failed* while it created the tables or loaded
      the initial data. Remove the tables and run the installation again.
   -  *An existing installation that lost its version history.* Keep the
      database. Do not run an upgrade with any release, including
      LibreBooking 8.0: without the table an older release treats the
      database as schema 2.0 and runs every upgrade script again, and some of
      those scripts drop and recreate tables. Restore the ``dbversion`` table
      from a backup. If there is no backup, work out the schema version by
      comparing the tables with the upgrade scripts before you enter it by
      hand. The rows only record which upgrades were run: entering them does
      not repair a database whose tables are incomplete.

The automatic upgrade stops at the first script that fails and runs nothing
after it. A schema version is recorded only when its scripts have completed.
Correct the problem and run the upgrade again: it continues from the schema
version that is recorded in the database.

If the 4.1 upgrade fails with a "Duplicate entry" error for
``payment_configuration``, that table was not changed. Back up the table,
remove the duplicate rows as follows, and run the upgrade again:

- If the table has a ``credit_count`` column, keep one row for each credit
  count. Leave a row alone when no other row has its credit count.
- If the table has no ``credit_count`` column, keep a single row. The upgrade
  gives every row a credit count of 1.

Automatical Database Upgrade
''''''''''''''''''''''''''''

| The automatic database upgrade is exactly the same as the automatic
  database install.
| Please follow the instructions in the Automatic Database Setup section
  above.

Manual Database Upgrade
'''''''''''''''''''''''

The upgrade scripts are located in ``librebooking/database_schema/upgrades/``,
with one subdirectory per database schema version (``2.9``, ``3.0``, and so
on). The schema version is separate from the LibreBooking release number.

To find the schema version of your database, run:

.. code-block:: sql

   SELECT MAX(version_number) FROM dbversion;

If the result is lower than 2.8, or the ``dbversion`` table is missing or
empty, do not import any script. The two cases need different handling, which
is described under `Database`_ above.

Import the scripts for every version higher than that one, in ascending
version order (we recommend `adminer <https://www.adminer.org/>`__ for this).
From each version subdirectory, import ``schema.sql`` first and then
``data.sql``.

For example, if your database is at version 2.8 and the scripts go up to 3.0,
import ``upgrades/2.9/schema.sql``, ``upgrades/2.9/data.sql``,
``upgrades/3.0/schema.sql`` and ``upgrades/3.0/data.sql``, in that order.

.. warning::
   Back up your database first, and only import versions that have not been
   applied yet. From the command line, import each file as described under
   :ref:`Importing from the command line <importing-sql-files>`.

Migrating from version 1.2
~~~~~~~~~~~~~~~~~~~~~~~~~~

| The web-based migration from phpScheduleIt 1.2 (``/Web/install/migrate.php``)
  has been removed for security reasons. The file remains only as a stub that
  answers with HTTP 410 so that overwriting an existing installation disables
  the old copy.
| There is no longer a supported way to migrate directly from 1.2 to the
  current version. If you still need to migrate a 1.2 database, first migrate
  it with an earlier release that still includes the migration tool, on a
  system that is not reachable from untrusted networks, and then follow the
  upgrade instructions above to get to the current version.

Getting Started
---------------

The First Login
~~~~~~~~~~~~~~~

There are 2 main types of accounts, they are admin and user account.

-  If you imported a sample application data, you now can use
   admin/password and user/password to login and make changes or
   addition via the application.
-  If not, **you will need to register an account with your configured
   admin email address**. The admin email address is set in the
   ``librebooking/config/config.php`` file as ``'admin.email' => 'admin@example.com'``
   within the settings array.

Other self registration accounts are defaulted to normal users.

After registration you will be logged in automatically.

At this time, it is recommended to change your password.

-  For LDAP or Active Directory authentication, login with your directory
   username/password. See :doc:`LDAP-Authentication` or
   :doc:`ActiveDirectory-Authentication` for configuration details.

Log Files
^^^^^^^^^

LibreBooking logs multiple levels of information categorized into either
application or database logs. To do this:

-  To allow application logging, the PHP account requires write access
   (0755) to your configured log directory.
-  Logging is configured in /config/config.php
-  Levels used by LibreBooking are OFF, DEBUG, ERROR. For normal
   operation, ERROR is appropriate. If trace logs are needed, DEBUG is
   appropriate.
-  To turn on application logging, change the logging level setting
   in your configuration file to an appropriate level. For example,
   set ``'logging' => ['level' => 'debug']`` within the settings array.

For detailed information on all logging and other configuration options,
see :doc:`BASIC-CONFIGURATION` for essential settings or :doc:`ADVANCED-CONFIGURATION`
for comprehensive options.


Enabling LibreBooking API
~~~~~~~~~~~~~~~~~~~~~~~~~

LibreBooking has the option to expose a RESTful JSON API. This API can
be leveraged for third party integration, automation or to develop
client applications.

Prerequisites
^^^^^^^^^^^^^

-  PHP 8.4 or greater
-  To use ‘friendly’ URLs, mod_rewrite or URL rewriting must be enabled
-  Your web server must accept all verbs: GET, POST, PUT, DELETE

Configuration
^^^^^^^^^^^^^

-  Set ``'api' => ['enabled' => true]`` in your config file's settings array.
-  If you want friendly URL paths, mod_rewrite or URL rewriting must be
   enabled. Note, this is not required in order to use the API.
-  If using mod_rewrite and an Apache alias, ensure RewriteBase in
   /Web/Services/.htaccess is set to that alias root.

API Documentation
^^^^^^^^^^^^^^^^^

Auto-generated documentation for API usage can be found by browsing
http://your_librebooking_url/Web/Services.

API documentation is also available at :doc:`API`

This documentation describes each available service, indicates whether or not
the service is available to unauthenticated users/administrators, and provides
example requests/responses.

Consuming the API
^^^^^^^^^^^^^^^^^

If URL rewriting is being used, all services will be available from
http://your_librebooking_url/Web/Services If not using URL rewriting,
all services will be available from
http://your_librebooking_url/Web/Services/index.php

Certain services are only available to authenticated users or
administrators. Secure services will require a session token and userid,
which can be obtained from the Authentication service.

Support
-------

Please post any questions or issues to the github repo or the gitter
chat room.
