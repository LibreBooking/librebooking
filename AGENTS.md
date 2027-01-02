# LibreBooking - Copilot Agent Instructions

This file contains essential information for AI coding agents working on the LibreBooking repository. Following these guidelines will help you work efficiently and maintain code quality.

## Project Overview

**LibreBooking** is an open-source resource scheduling and booking system written in PHP. It's a fork of Booked Scheduler that has evolved significantly since 2020.

- **Primary Language**: PHP (>=8.4). The project only aims to support the
  current PHP release and the release before it (PHP 8.5 and 8.4 as of
  2026-11-16); see "Supported PHP Versions" in `CONTRIBUTING.md`
- **Database**: MySQL >= 8.0 (2018) or MariaDB >= 10.6 (2021)
- **Architecture**: Model-View-Presenter (MVP) pattern
- **Template Engine**: Smarty (version 5.8+)
- **Frontend**: Bootstrap 5, jQuery
- **Main Branch**: `main`
- **License**: GPL-3.0

## Checks by Task

Run `./ci/check` after making changes. It runs every linter, the static
analysis and the unit tests, whatever has changed, and takes about a minute.
A passing check prints one line; a failing check prints its output and the
command to run it again on its own.

While working on one area, the narrower commands below give faster feedback.

| Change | Start with |
| --- | --- |
| PHP domain, page, or presenter logic | `composer phpunit -- --filter TestClassName` and `composer phpstan`. |
| New or moved PSR-4 class | `composer dump-autoload --optimize --strict-psr` and `composer phpunit -- --testsuite src`. |
| Smarty template | Run the feature's render or page tests. See [the availability results template test](tests/Pages/SearchAvailabilityResultsTemplateTest.php) for a render test example. |
| JavaScript or CSS | `npm run lint:frontend`. For JavaScript behavior, also run `npm run test:js`. |
| Configuration definitions | Regenerate the artifacts listed under [Configuration Changes](#configuration-changes), then run `composer config-dist:check` and `composer env-example:check`. |
| Theme color in `Web/css/librebooking.css`, or `Web/favicon.svg` | `composer favicons:generate` to rewrite `Web/img/favicons/`, then `composer favicons:check`. |
| Database queries or schema | `composer test:integration:db` against a [configured test database](#test-database-setup). The HTTP smoke suite is CI-only because it overwrites `config/config.php`. |

Use `./ci/ci-phplint` for PHP syntax and `git diff --check` for whitespace.
See [Local CI Validation](#local-ci-validation) for the broader checks before pushing.

## Repository Structure

```text
/config                  Application configuration files
/Controls                Reusable page control objects
/database_schema         SQL scripts for database setup and upgrades
/Domain                  Domain entities, repositories, services
  /Access                  Database abstraction layer
  /Events                  Domain events
  /Values                  Value objects
/Jobs                    Scheduled tasks (cron jobs)
/lang                    Translation files (30+ languages)
/lib                     Application supporting objects
  /Application             Application logic (admin, auth, reservations, etc.)
  /Common                  Shared utilities (dates, localization, etc.)
  /Database                Database access and abstractions
  /Email                   Email services
  /external                Third-party libraries (DO NOT MODIFY)
/Pages                   Page binding and workflow logic
/Presenters              Application logic and page population
/plugins                 Plugin architecture (various types)
/src                     PSR-4 autoloaded code, namespace LibreBooking\ (migration in progress)
/tests                   PHPUnit test suite
/tpl                     Smarty templates
/tpl_c                   Template cache (auto-generated, not tracked)
/Web                     User-facing pages and assets
  /scripts                 JavaScript files
  /css                     Stylesheets
/WebServices             REST API implementation
```

## Development Environment Setup

### Prerequisites

- PHP >= 8.4 with extensions: ctype, curl, fileinfo, intl, json, ldap, mbstring, mysqli, openssl, pdo, pdo_mysql, tokenizer, xml
- Optional PHP extensions: bcmath, gd
- Composer for dependency management
- MySQL >= 8.0 (2018) or MariaDB >= 10.6 (2021) for database
- Git for version control

### Initial Setup

1. **Clone the repository**:

   ```bash
   git clone https://github.com/LibreBooking/librebooking.git
   cd librebooking
   ```

2. **Install dependencies**:

   ```bash
   composer install
   ```

   **⚠️ Known Issue - Composer Authentication Error**:
   If you encounter `Could not authenticate against github.com` during
   `composer install`, this is a known issue in certain CI/sandboxed
   environments.

   **Workarounds**:
   - The error typically occurs when Composer tries to download packages from GitHub without proper authentication
   - If in a CI environment, ensure GitHub tokens are properly configured
   - In some cases, packages may already be cached and installation can proceed despite the error
   - If the error persists and blocks progress, note this limitation and proceed with tasks that don't require vendor dependencies

3. **Configure the application**:

   ```bash
   cp config/config.dist.php config/config.php
   # Edit config.php with your database settings
   ```

4. **Set up the database** (if needed):
   - Fresh database: run `database_schema/setup-database.sh`, or use the web
     installer at `Web/install/`
   - Or manually run SQL scripts in `/database_schema/`

### Preflight Check

Run the preflight checker to validate your environment:

```bash
composer preflight
# Or: php lib/preflight.php
```

This script checks PHP version, required extensions, permissions, and optional database connectivity.

## Code Quality Tools

### Linting

**PHP Syntax Check**:

```bash
./ci/ci-phplint
```

This command requires a Git checkout. It lints tracked PHP files and unignored
new PHP files outside `tmp/` and `.tox/`. Set `PHP_LINT_JOBS` to override the
number of parallel processes.

**PHP-CS-Fixer** (PSR-12 compliance):

```bash
# Check code style (dry-run, no changes)
composer phpcsfixer:lint

# Fix code style issues automatically
composer phpcsfixer:fix
```

Configuration: `.php-cs-fixer.dist.php`

- Follows PSR-12 standards
- Uses short array syntax
- Enforces single quotes
- Cache: `var/cache/.php-cs-fixer.cache`

### Static Analysis

**PHPStan** (level 5):

```bash
# Run base analysis
composer phpstan

# Run with stricter rules
composer phpstan_next
```

Configuration files:

- `phpstan.neon` - Base configuration (level 5)
- `phpstan_next.neon` - Stricter analysis for progressive improvements

Output format: `prettyJson`
Cache directory: `var/cache/phpstan/`

### Testing

**PHPUnit** (version 12.5+):

```bash
# Run all tests (excludes integration tests)
composer phpunit
# Or: ./vendor/bin/phpunit

# Run specific test suite
composer phpunit -- --testsuite domain
composer phpunit -- --testsuite application

# Run integration tests (CI-only: the smoke test overwrites config/config.php)
composer test:integration

# Run only the database integration tests (safe locally; see "Test Database Setup")
composer test:integration:db
```

Configuration: `phpunit.xml.dist`

A PHP warning, notice or deprecation raised during a test fails the run, even
when every assertion passes. The output names the file and line. Fix the cause
rather than suppressing it; a clean run ends with `OK (N tests, N assertions)`.

A PHPUnit notice fails the run in the same way. PHPUnit reports one for each
mock object that a test sets no expectation on. Create a double with
`createStub()` unless the test verifies the calls made to it, and use
`createMock()` only in the tests that do.

Test suites available:

- `all` - All tests except integration (default)
- `application` - Application layer tests
- `domain` - Domain layer tests
- `golden` - Twig template output compared with the Smarty output (see
  `tests/src/Golden/README.md`)
- `plugins` - Plugin tests
- `presenters` - Presenter tests
- `src` - Tests for PSR-4 code under `src/`
- `webservice` / `webservices` - API tests
- `integration` - Integration tests (requires database setup)

**Important**: Integration tests require a database. The HTTP smoke test is
CI-only; the database tests in `tests/Integration/Database/` can run locally
(see "Test Database Setup").

### Combined Testing

Run both tests and linting:

```bash
composer test
```

### Frontend Linting

Frontend JavaScript and CSS linting uses npm tooling. Node.js >=20.19.0 is
required.

```bash
# Install frontend dev dependencies
npm ci

# Check frontend JavaScript, CSS, and formatting
npm run lint:frontend

# Auto-fix frontend formatting/lint issues
npm run fix:frontend
```

Individual commands are also available: `npm run lint:js`, `npm run lint:css`,
`npm run lint:format`, `npm run fix:js`, `npm run fix:css`, and
`npm run fix:format`.

Frontend JavaScript unit tests use the built-in `node:test` runner and live in
`tests/Web/*.cjs`. Run them with `npm run test:js`; they need no npm
dependencies.

## Coding Standards and Conventions

### PHP Code Style

1. **Follow PSR-12** - The codebase strictly follows PSR-12 standards
2. **Use PHP 8.4+ features** where appropriate (enums, readonly properties, constructor property promotion, etc.)
3. **Type hints** - Use strict typing where possible
4. **Documentation** - Add PHPDoc blocks for classes and complex methods
5. **No trailing whitespace** - EditorConfig enforces this
6. **LF line endings** - Unix-style line endings (see `.editorconfig`)
7. **4-space indentation** for PHP, 2-space for YAML files
8. **Single quotes** for strings (unless interpolation is needed)
9. **Short array syntax** - Use `[]` not `array()`
10. **No magic numbers** - Use named constants, enums, or class constants instead of raw numeric literals. For example, use `CustomAttributeTypes::CHECKBOX` instead of `4`. Code reviews should flag any unexplained numeric literals as magic numbers
11. **Named arguments** - Use named arguments for every function or method call with two or more arguments that you write or modify (e.g. `ReservationSeries::Create(userId: $userId, resource: $resource, ...)`)
    - This covers new calls in new or existing code, and existing calls whose arguments you change
    - A call with a single argument may stay positional (e.g. `$this->Get('FieldId')`); naming it is allowed but not required
    - Put one argument per line when the call no longer fits on one line
    - Leave existing calls you do not otherwise touch as they are; do not mass-convert unrelated calls
    - Keep a call positional when the callee requires it:
        - the variadic arguments of `array_merge()` and `sprintf()`
        - PHPUnit assertions such as `assertSame()` and `assertStringContainsString()` (PHPUnit marks them `@no-named-arguments`, so PHPStan rejects named arguments there)
    - Do not use named arguments where the parameter name is not stable (e.g. interface implementations with differing parameter names)

### Design Patterns

**Model-View-Presenter (MVP)**:

- **Pages** (`/Pages/*.php`) - Thin abstraction to template engine, minimal logic
- **Presenters** (`/Presenters/*.php`) - Orchestrate interactions, fetch/transform data
- **Domain** (`/Domain/`) - Business logic, entities, repositories

**File Organization**:

- Each page should have a corresponding template in `/tpl`
- Each page should have a class in `/Pages`
- Each page class should have a presenter in `/Presenters`
- Related code grouped in directories with `namespace.php` for easy inclusion
  (legacy pattern; new self-contained code uses PSR-4 in `/src` — see
  "PSR-4 Migration" below)

### PSR-4 Migration (`src/` directory)

The project is gradually migrating from `require_once` include chains to
Composer PSR-4 autoloading. `composer.json` maps the `LibreBooking\` namespace
to `src/`, and CI runs `composer dump-autoload --optimize --strict-psr`, so
everything under `src/` must be strictly PSR-4 compliant.

**Where new code goes**:

- **New self-contained classes** (value objects, helpers, services that do not
  extend or implement anything from the legacy include system) go in `src/`
  under the `LibreBooking\` namespace.
- **Code extending an existing legacy subsystem** (a new Presenter, Page, or a
  class implementing a legacy global interface) stays in the existing
  directory layout for now. The legacy `namespace.php` include chains
  reference global class names and cannot see namespaced classes.

**Rules for code in `src/`**:

- Exactly one class, enum, interface, or trait per file; the filename must
  match the type name.
- The namespace mirrors the path: `src/Application/Authentication/Foo.php`
  declares `LibreBooking\Application\Authentication\Foo`.
- Start every file with `declare(strict_types=1);`.
- Never add the legacy trees (`lib/`, `Domain/`, `Pages/`, etc.) to the PSR-4
  autoload mapping in `composer.json` — they are not PSR-4 compliant and the
  strict CI check will fail.
- Run `composer dump-autoload` after adding or moving files (never commit
  anything under `vendor/`).
- Tests live in `tests/src/`, mirroring the source path, and are namespaced
  `LibreBooking\Tests\...` (mapped via `autoload-dev`). The strict CI autoload
  check enforces that test namespaces and class names match their paths. Run
  them alone with `composer phpunit -- --testsuite src`.
- The golden template tests and their harness also live there, in
  `tests/src/Golden/`. They check templates and mirror no path under `src/`.

**Migrating a legacy file to `src/`**:

1. Split multi-type files so each class/enum gets its own file.
2. Add the namespace and update every call site with `use` imports.
3. Delete the old file from the legacy tree.
4. Move the class's tests to `tests/src/` and namespace them
   `LibreBooking\Tests\...` (see Testing Strategy).
5. Web entry points (`Web/*.php`) must keep
   `require_once ROOT_DIR . 'lib/Common/namespace.php';` in addition to
   `require_once ROOT_DIR . 'vendor/autoload.php';`. The Composer autoloader
   cannot load legacy global classes such as `Configuration` and `Log`, and
   the legacy bootstrap also registers the global exception handler. Dropping
   it causes fatals that only appear at runtime (see the OAuth regression in
   PR #1552).
6. When changing an entry point's bootstrap, add an entry-point-level
   regression test that executes the script in a subprocess (see
   `tests/Web/MicrosoftAuthEntryPointTest.php` for the pattern).

`src/` is already covered by php-cs-fixer, PHPStan (`phpstan.neon` and
`phpstan_next.neon` list it in `paths`) and phplint, so no per-PR tooling
changes are needed when adding files there.

### Naming Conventions

- **Classes**: PascalCase (e.g., `ReservationService`, `UserRepository`)
- **Methods**: camelCase (e.g., `getUserById`, `validateReservation`)
- **Variables**: camelCase
- **Constants**: UPPER_SNAKE_CASE
- **Files**: Match class names (e.g., `ReservationService.php`)

### Database

- Uses MySQL/MariaDB
- Entity Relationship Diagram: `docs/source/ERD.svg`
- Schema management via the web installer (`Web/install/`) or manual SQL
  scripts
- Migration scripts in `/database_schema/upgrades/`

## Git Workflow

### Branch Strategy

**Important**: The main development branch is `main`.

- **main** - Active development, latest code
- Feature branches: `feature/description-of-feature`
- Bugfix branches: `bugfix/issue-number-description`

### Commit Message Format

Follow conventional commits format:

```text
<type>(<scope>): <subject>

<body>

<footer>
```

**Types**:

- `feat` - New feature
- `fix` - Bug fix
- `docs` - Documentation changes
- `style` - Code style changes (formatting, no logic change)
- `refactor` - Code refactoring
- `perf` - Performance improvements
- `test` - Test additions/corrections
- `build` - Build system/CI changes
- `ci` - CI configuration changes
- `chore` - Other changes

**Scopes** (optional but recommended):

- `API` - API changes
- Or describe the affected module/area

**Rules**:

- Header, body and footer lines max 72 characters (enforced by commitlint)
- Use imperative, present tense ("change" not "changed")
- Put back-ticks around literal code text, in the subject and the body:
  identifiers (classes, methods, functions, variables, constants), config
  keys, CSS classes, HTML attributes, literal values, file paths and shell
  commands. For example, write `ShowOpenings()`, `role="status"` and
  `tpl/globalheader.tpl`, not ShowOpenings(), role="status" or
  tpl/globalheader.tpl. Do not put back-ticks around ordinary words or
  around text quoted from the user interface; use double quotes for that
- Reference GitHub issues in footer (e.g., `Closes: #123`)
- Breaking changes: Start footer with `BREAKING CHANGE:`

**Example**:

```text
feat(API): Add new schedules endpoint

Add a new schedules endpoint which allows getting the resources of a schedule.

Closes: #2222
```

### Automated AI Contributions

The project does not accept automated AI contributions: pull requests, issues
or comments that are generated and submitted by AI tools or agents without
meaningful human involvement. Such contributions can be closed without
comment, and accounts that violate this policy may be banned from interacting
with the repository. See
[Automated AI Contributions](CONTRIBUTING.md#automated-ai-contributions).

Using AI tools to assist a contribution is welcome. As an agent:

- Do not open a pull request or an issue, or post a comment, unless the person
  you are working for asked you to
- Before anything is submitted, make sure that person has read and understood
  every change, and that the change has been tested and confirmed to work
- Leave that person able to explain the change and to respond to review
  feedback themselves; they are responsible for everything submitted
- The same applies to code reviews: the reviewer remains responsible for the
  feedback an AI tool helped to write

### AI Attribution

When an AI coding assistant contributed meaningfully to a commit (writing or
significantly modifying code, suggesting the fix, generating tests, etc.),
add an `Assisted-by` trailer to the commit message footer:

```text
Assisted-by: <AgentName>:<ModelVersion>
```

**Rules**:

- Place `Assisted-by` in the commit footer, alongside any `Closes:` or
  `BREAKING CHANGE:` lines
- Use the agent name and model version that did the work (e.g.
  `Claude:claude-sonnet-4-6`)
- `Assisted-by` is the only AI attribution trailer. Do **not** add
  `Co-Authored-By` or any other AI attribution line, even if your tool
  adds one by default
- Omit the tag when the AI contribution was trivial (e.g. a one-word
  suggestion accepted unchanged, or only autocomplete)
- Do **not** add `Assisted-by` for purely mechanical operations (running
  linters, reformatting, applying `composer fix`)

**Example**:

```text
fix(reservations): correct overlap check for multi-day bookings

The start-of-day boundary was calculated in UTC rather than the
schedule's local timezone, causing false conflicts.

Closes: #1234
Assisted-by: Claude:claude-sonnet-4-6
```

### Pull Request Guidelines

1. **Target branch**: PRs should target `main`
2. **PR commit history**. Keep the branch linear with one commit per logical
   change. Keep regression tests with the behavior they cover and use separate
   commits for concerns that can be reviewed independently. Before pushing a
   correction or addressing review feedback, amend the commit that introduced
   the change. Use an interactive rebase to amend an earlier commit.
   When reviewing a pull request, inspect the individual commits. If a commit
   only corrects a change introduced earlier in the same PR, identify both
   commits and ask the author to fold the correction into the earlier commit.
3. **Merge method**. Use "Rebase and merge" to preserve distinct commits or
   "Squash and merge" when the PR represents a single logical change. See
   [Pull request commit history](CONTRIBUTING.md#pull-request-commit-history).
4. **PR title**: Follow commit message header format
   - The back-tick rule for literal code text in commit messages also applies
     to the PR title and description
5. **Update docs**: If changing interfaces, update README.md and relevant docs
6. **Tests required**: Add tests for new features/bug fixes when applicable
7. **CI must pass**: All lint, analysis, and test checks must pass

## Continuous Integration

### GitHub Actions Workflows

The repository uses several CI workflows:

1. **Linters** (`lint-and-analyse-php.yml`) - Runs on PRs to `main`:
   - Commitizen (commit message validation)
   - Config checks
   - doc8 (RST documentation)
   - Markdown linting
   - PHP lint (syntax check) on PHP 8.4, 8.5, 8.6
   - php-cs-fixer (code style) on PHP 8.4
   - PHPStan analysis on PHP 8.5 (both base and next configs)
   - Validates no merge commits in PR

2. **PHPUnit** (`phpunit.yml`) - Runs on PRs to `main`:
   - Unit tests on PHP 8.4, 8.5, 8.6
   - Creates config.php from config.dist.php
   - Validates test summary output

3. **Integration Tests** (`integration-tests.yml`) - Database integration tests

4. **Documentation** (`docs.yml`) - Builds Sphinx documentation

5. **Release** (`release.yml`, `release-dry-run.yml`) - Automated releases with semantic-release

### Local CI Validation

Before pushing, validate your changes locally:

```bash
./ci/check
```

`ci/check` runs a whitespace check, PHP lint, php-cs-fixer, PHPStan (both configurations),
PHPUnit, the autoload and generated-config checks, twig-cs-fixer, the
frontend linters and tests, markdownlint, shellcheck and shfmt. It does not
run the integration tests, Psalm, doc8 or the commit message check.

## Common Tasks and Patterns

### Adding a New Feature

1. Create feature branch from `main`:

   ```bash
   git checkout main
   git pull
   git checkout -b feature/your-feature-name
   ```

2. Implement following MVP pattern:

   - Create/update page in `/Web/`
   - Create page class in `/Pages/`
   - Create presenter in `/Presenters/`
   - Create template in `/tpl/`
   - Add domain logic in `/Domain/` or `/lib/Application/`; prefer `/src/`
     for new self-contained classes (see "PSR-4 Migration" above)

3. Add tests in `/tests/` matching the directory structure

4. Update documentation if needed

5. Validate locally:

   ```bash
   composer phpcsfixer:fix  # Fix style issues
   composer phpstan         # Check static analysis
   composer phpunit         # Run tests
   ```

6. Commit with conventional commit message

7. Push and create PR to `main`

### Adding a Plugin

Plugins are located in `/plugins/` with subdirectories by type:

- `Authentication/` - Authentication providers
- `Authorization/` - Authorization handlers
- `PreReservation/` - Pre-reservation logic
- `PostReservation/` - Post-reservation logic

Each plugin typically has a `*.config.dist.php` file for configuration.

### Working with Templates

Templates use Smarty syntax:

- Variables: `{$variableName}`
- Conditionals: `{if $condition}...{/if}`
- Loops: `{foreach $items as $item}...{/foreach}`
- Functions: `{translate key="FirstName"}`

Templates are cached in `/tpl_c/` - this directory is auto-generated.

Use `{vendor_js ...}` and `{vendor_css ...}` for bundled frontend assets under
`Web/assets/vendor/`. Prefer local bundled assets over adding CDN references
unless a feature explicitly requires remote loading.

Use `DatePickerSetupControl` for date/date-time inputs. Client-side date and
time helpers live in `Web/scripts/date-helper.js`; prefer those helpers over
adding new Moment.js usage or ad hoc date parsing.

### Rich Text Rendering

- For stored rich-text HTML such as announcements and resource
  descriptions/notes, use the Smarty modifier `sanitize_rich_text` before
  rendering live HTML. The modifier is backed by `RichTextHtmlSanitizer` in
  `lib/Common/Security/`.
- Do not use `html_entity_decode` directly for rich-text display paths. The
  rich-text sanitizer already decodes legacy entity-encoded HTML before applying
  the allowlist.
- Existing rich-text paths that auto-link plain URLs use
  `sanitize_rich_text|url2link|nl2br`.
- Keep sanitization display-only unless requirements explicitly say otherwise.
  Do not sanitize on write or migrate stored rich-text content without
  discussion.
- Preserve editor round-trips: when adding or changing rich-text render paths,
  keep raw stored values available to editors, and ensure any values placed in
  HTML attributes or JavaScript are escaped for that context. Do not assume
  `sanitize_rich_text` makes non-HTML contexts safe.
- `url2link` only auto-links safe `http`/`https` URLs and valid email
  addresses. Avoid broadening schemes without updating tests and the sanitizer
  policy.

### Database Changes

1. The baseline is frozen at schema version 2.8. Never modify
   `/database_schema/create-schema.sql` or `/database_schema/create-data.sql`;
   every change is a new upgrade version
2. Create upgrade scripts in `/database_schema/upgrades/`
3. Follow naming convention: one directory per schema version, `X.Y/`,
   containing `schema.sql` and `data.sql`
4. Apply upgrades to an existing database with the web installer
   (`Web/install/`). There is no command-line upgrade
5. Put statements that change the schema in `schema.sql` only. The installer
   runs `data.sql` in a transaction, and a statement such as `ALTER TABLE`
   commits it. Record the version as the last statement of `data.sql`
6. Write every statement of a new upgrade so that it is safe to run again.
   After a failure the installer stops, and the whole version is applied
   again by the next upgrade
7. Number a new schema version `X.Y` with one digit after the point, and set
   `SchemaVersion::REQUIRED` in `src/Database/SchemaVersion.php` to it. The
   version is stored as a `DOUBLE`, so `4.10` would be the same version as
   `4.1`. Schema versions are independent of the application version

### Configuration Changes

- Add and update application config definitions in `lib/Config/ConfigKeys.php`
  and related metadata in `lib/Config/ConfigKeysMeta.php`.
- Keep generated config artifacts in sync by running
  `composer config-dist:generate` and `composer env-example:generate` after
  changing config definitions.
- Use `composer config-dist:check` and `composer env-example:check` to verify
  generated files before committing.
- For renamed or removed settings, update the legacy/deprecated key handling
  instead of silently dropping existing user configuration.

### Localization

- UI strings live in `lang/{language_code}.php` (for example
  `lang/en_us.php`), one `$strings['Key'] = '...';` line per entry in
  `_LoadStrings()`
- Keys are flat PascalCase names, such as `FirstNameRequired`
- Email templates live in `lang/{language_code}/*.tpl`
- Use the `translate` function in templates: `{translate key="FirstName"}`
- Every other language extends `en_us`, most of them through `en_gb`, so a
  key missing from a translation falls back to English
- When adding or changing a translation entry or email template, `en_us` is
  required. Also add it in French (`fr_fr`), German (`de_de`) and Spanish
  (`es`) as a minimum. Other languages are optional.
- Deployment-specific wording goes in `config/lang-overrides.php` (copy
  `config/lang-overrides.example.php`) instead of the tracked language files.

## Known Issues and Workarounds

### 1. Composer Authentication Error in CI/Sandboxed Environments

**Issue**: When running `composer install`, you may encounter:

```text
Could not authenticate against github.com
```

**Cause**: Composer tries to download packages from GitHub without proper
authentication tokens in certain environments.

**Workarounds**:

- Ensure `COMPOSER_AUTH` or GitHub tokens are configured in CI
- Try `composer install --prefer-dist` to use cached packages
- Check if `composer.lock` is up to date and committed
- In some cases, the error is intermittent; retry may succeed
- If working on tasks that don't require vendor dependencies, note this limitation and proceed

**Prevention**: Always commit both `composer.json` and `composer.lock` together.

### 2. Template Cache Issues

**Issue**: Template changes not appearing.

**Workaround**: Clear template cache:

```bash
rm -rf tpl_c/*
```

**Prevention**: In development, ensure proper permissions on `tpl_c/` directory.

### 3. PHPStan Memory Issues

**Issue**: PHPStan may run out of memory on large codebases.

**Workaround**: Increase memory limit:

```bash
composer phpstan -- --memory-limit=2G
```

The CI workflow already uses `--memory-limit 2G` and has debug fallback.

### 4. Permission Issues

**Issue**: Application errors related to file permissions.

**Required Permissions**:

- `/tpl_c/` - Must be writable by web server
- `/tpl/` - Must be writable by web server
- `/uploads/` - Must be writable by web server
- Configured log directory - Must be writable

**Fix**:

```bash
chmod 755 tpl_c tpl uploads
# Ensure web server user owns these directories
```

### 5. PHP Session Auto-start

**Issue**: Application won't work if PHP `session.auto_start` is enabled.

**Fix**: Ensure `session.auto_start = 0` in php.ini.

### 6. Third-Party Code

**Important**: Never modify code in `/lib/external/` - these are third-party libraries maintained separately.

## Testing Strategy

### Unit Tests

- Focus on domain logic and business rules
- Mock dependencies using PHPUnit mocks
- Keep tests fast and isolated
- Test file location should mirror source file structure
- Name test files and test classes after the class under test with a `Test` suffix (for example, `Pages/Admin/ManageUsersPage.php` -> `tests/Pages/Admin/ManageUsersPageTest.php`)
- Tests for PSR-4 code under `src/` go in `tests/src/` mirroring the source path, and are namespaced `LibreBooking\Tests\...` via the `autoload-dev` mapping (for example, `src/Application/Authentication/MicrosoftOAuthCallback.php` -> `tests/src/Application/Authentication/MicrosoftOAuthCallbackTest.php` declaring `LibreBooking\Tests\Application\Authentication\MicrosoftOAuthCallbackTest`)
- Prefer one primary test file per source class; add extra files only when a clear separation is needed

### Integration Tests

- Require database setup
- Test actual database interactions
- Located in `/tests/Integration/`
- Run separately with `composer test:integration` (CI) or
  `composer test:integration:db` (database tests only, safe locally)
- Database tests extend `tests/Integration/Database/DatabaseTestCase.php`,
  connect using the `LB_TEST_DB_*` environment variables, never touch
  `config/config.php`, and are skipped when `LB_TEST_DB_USER` is not set

### Test Database Setup

`tests/Integration/setup-test-database.sh` drops and recreates the test
database (schema, base data, upgrades and sample data). CI uses the same
script. It only accepts database names ending in `_test`.

To run the database tests locally:

1. Create a test database user (as a MariaDB/MySQL admin):

   ```sql
   CREATE USER 'lbtest'@'localhost' IDENTIFIED BY 'lbtest';
   CREATE USER 'lbtest'@'127.0.0.1' IDENTIFIED BY 'lbtest';
   GRANT ALL ON librebooking_test.* TO 'lbtest'@'localhost', 'lbtest'@'127.0.0.1';
   GRANT ALL ON librebooking_install_test.* TO 'lbtest'@'localhost', 'lbtest'@'127.0.0.1';
   ```

   The second database is used by the web installer tests
   (`tests/Integration/Database/InstallerDatabaseTest.php`), which drop and
   recreate it for every fresh install they run. Those tests are skipped
   when the user has no rights on it.

2. Set up the database and run the tests:

   ```bash
   export LB_TEST_DB_USER=lbtest LB_TEST_DB_PASSWORD=lbtest
   tests/Integration/setup-test-database.sh
   composer test:integration:db
   ```

Optional variables: `LB_TEST_DB_HOST` (default `127.0.0.1`),
`LB_TEST_DB_NAME` (default `librebooking_test`), `LB_TEST_DB_PORT`
(default `3306`) and `LB_TEST_INSTALL_DB_NAME`
(default `librebooking_install_test`; must also end in `_test`).

### Coverage

Generate coverage reports:

```bash
./vendor/bin/phpunit --coverage-html ./var/
```

Output goes to `./var/` directory.

## Documentation

### Developer Documentation

- Main docs: `/docs/source/` (reStructuredText format)
- **DEVELOPER-README.rst** - Developer guide
- **API.rst** - REST API documentation
- **INSTALLATION.rst** - Installation instructions
- **CONFIGURATION.rst** - Configuration guide
- **CONTRIBUTING.md** - Contributing guidelines

### Building Documentation

Documentation uses Sphinx and is hosted on ReadTheDocs.

Build locally:

```bash
pip install -r requirements-docs.txt
cd docs
sphinx-build -n -W --keep-going -b html source build/html
```

Or use tox:

```bash
pip install tox
tox -e docs
```

Output: `docs/build/html/`

### Markdown vs RST

- **Markdown** (`.md`) - Used for: README, CHANGELOG, CONTRIBUTING
- **reStructuredText** (`.rst`) - Used for: Technical documentation in `/docs/source/`

## Security Considerations

1. **Never commit secrets** - Use config files (ignored in git) for credentials
2. **SQL injection** - Use prepared statements (PDO/mysqli)
3. **XSS prevention** - Escape output in templates
4. **CSRF protection** - Use built-in token system
5. **Input validation** - Validate all user input
6. **File uploads** - Validate file types and sizes
7. **Admin-authored content** - Treat administrator-authored content according
   to the trust model in `SECURITY.md`, but still harden rich-text/template
   output as defense in depth where practical
8. **Email template files** - Validate template filenames before using them in
   filesystem paths; follow the existing `ManageEmailTemplatesPresenter`
   validation pattern
9. **External links opening in a new tab** - Any `target="_blank"` link to an
   external, third-party-controlled origin must include
   `rel="noopener noreferrer"` to prevent tabnabbing (the opened page gaining
   access to `window.opener`). Internal/same-origin links (downloads,
   exports, self-hosted URLs) don't need it.

## Performance Considerations

1. **Template caching** - Smarty templates are compiled and cached in `/tpl_c/`
2. **Database queries** - Use proper indexing, avoid N+1 queries
3. **Session management** - Configured in `config.php`
4. **Asset optimization** - Minify CSS/JS for production

## API Development

The REST API is in `/WebServices/`:

- RESTful design principles
- Authentication via API keys or tokens
- Version-aware endpoints
- JSON responses
- See `docs/source/API.rst` for detailed API documentation

## Plugin Development

Plugins extend LibreBooking functionality:

1. Create plugin directory in `/plugins/{PluginType}/`
2. Implement required interface for plugin type
3. Add configuration file: `{PluginName}.config.dist.php`
4. Document plugin usage
5. Register plugin in application configuration

## Additional Resources

- **Main Repository**: <https://github.com/LibreBooking/librebooking>
- **Live Demo**: <https://librebooking-demo.fly.dev/>
- **Discord Community**: <https://discord.gg/4TGThPtmX8>
- **Documentation**: <https://librebooking.readthedocs.io/en/latest/>
- **Docker Image**: <https://github.com/LibreBooking/docker>
- **Issue Tracker**: <https://github.com/LibreBooking/librebooking/issues>

## Quick Reference Commands

```bash
# Setup
composer install                    # Install dependencies
cp config/config.dist.php config/config.php  # Create config
composer preflight                  # Validate environment

# Development
composer phpcsfixer:fix             # Auto-fix code style
composer phpstan                    # Static analysis
composer phpunit                    # Run tests
composer test                       # Run tests + lint
./ci/ci-phplint                     # PHP syntax check

# Documentation
tox -e docs                         # Build Sphinx docs

# Database
./database_schema/setup-database.sh # Create a fresh database (erases existing)
```

## When to Ask for Help

- **Unclear requirements** - Ask user for clarification
- **Breaking existing tests** - Investigate why before modifying tests
- **Security concerns** - Consult before implementing security-sensitive features
- **Large architectural changes** - Discuss design before implementing
- **Database schema changes** - Review upgrade process requirements
- **Third-party dependencies** - Check if really needed before adding

## Final Notes

- **Read CONTRIBUTING.md** before submitting PRs
- **Check existing issues** before reporting new ones
- **Test thoroughly** - Both unit and integration tests
- **Document changes** - Update relevant documentation
- **Follow conventions** - Consistency is key for maintainability
- **Ask questions** - Community is helpful on Discord

---

**Version**: 1.0
**Last Updated**: 2026-12-12
**Maintainers**: LibreBooking Community
