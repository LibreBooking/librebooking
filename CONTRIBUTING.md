# Contributing to LibreBooking

First off, thank you for considering contributing to LibreBooking. We
appreciate your interest and effort. This project is open-source and needs
community contributions.

We welcome many forms of contributions, including but not limited to:

* Reporting bugs
* Suggesting new features or enhancements
* Improving documentation
* Writing tutorials or blog posts
* Submitting pull requests for bug fixes or new features

## Join Us on Discord

When you open an issue or pull request, we highly recommend joining the
[LibreBooking Discord](https://discord.gg/4TGThPtmX8) to discuss it. Joining is
not required, but you will likely get a faster and better response there.

Discord conversations are not visible from GitHub, so if a decision is reached
on Discord, please post a short summary on the related issue or pull request so
it is not lost.

## Automated AI Contributions

We do not accept automated AI contributions. This includes pull requests,
issues, and comments that are generated and submitted by AI tools or agents
without meaningful human involvement.

Reviewing a contribution takes real time and effort from a small group of
volunteer maintainers. We are glad to spend that time on work a person has
invested in, but we cannot justify spending it on submissions that nobody took
the time to write, understand, or verify.

**Such contributions can, and likely will, be closed without comment.**
Accounts that violate this policy may be banned from interacting with the
repository.

This policy is not a ban on using AI tools. If you use them to assist your
work, you are welcome to contribute, provided that you:

* Have read and understood every change you are submitting.
* Have tested the change and confirmed that it works.
* Are able to explain the change and respond to review feedback yourself.

You are responsible for everything you submit, regardless of how it was
produced.

Likewise, reviewers may use AI tools to help with code reviews. The same
principle applies: the reviewer remains responsible for the feedback they
provide.

## Issue Management and Our Approach to Contributions

We value every contribution and bug report. However, as an open-source project
with limited maintainer resources, we rely heavily on the community to help us
move forward.

**Our Policy on Inactive Issues:**

To keep our issue tracker manageable and focused on actionable items, we have
the following approach:

* **We encourage reporters to propose solutions:** If you report an issue, we
strongly encourage you to also think about how it might be fixed and try to
implement that fix.
* **Community interest is key:** Issues that garner interest from the community
(e.g., multiple users confirming, discussions on solutions, offers to help) are
more likely to be addressed.
* **Closing inactive issues:** If an issue report doesn't receive a proposed
fix from the original reporter or anyone else in the community, and there's no
active discussion or indication that someone is willing to work on it after a
reasonable period, it may be closed.

  * When closing such an issue, we will typically leave a comment explaining
  that it's being closed due to inactivity and a lack of a proposed fix.

* **Reopening issues:** This doesn't mean the issue isn't valid. If you (or
someone else) are interested in working on a fix for a closed issue, please
comment on the issue. We are more than happy to reopen it and discuss your
proposed pull request or solution. We greatly appreciate it when community
members take ownership of fixing issues they care about.

We believe this approach helps us focus our efforts effectively and empowers
the community to contribute directly to the areas they are most passionate
about.

## Getting Started

* **Ensure you have an up-to-date `main` branch:** Fork the repository and make
sure your `main` branch is synced with the upstream project before creating
your feature branch.
* **Create a new branch** for your changes: `git checkout -b feature/your-feature-name` or `git checkout -b bugfix/issue-number-and-fix`.
* **Make your changes** and **add tests** if applicable.
* **Keep Composer files in sync:** If you change `composer.json`, regenerate and commit `composer.lock` in the same PR.
* **Ensure your code lints**
* **Commit your changes** with a clear and descriptive commit message.
* **Push your branch** to your fork: `git push origin feature/your-feature-name`.
* **Open a Pull Request** against our `main` branch.

## Reporting Bugs

Before submitting a new bug report, please:

* **Check existing issues:** Search the issue tracker to see if the bug has already been reported.
* **Provide a clear title and description:** Explain the issue and include as much relevant information as possible.
* **Describe how to reproduce the bug:** Include steps, code snippets, or a minimal reproducible example.
* **Explain the expected behavior vs. actual behavior.**
* **Include details about your environment:** Operating system, project version, browser version, etc.

## Suggesting Enhancements

We'd love to hear your ideas for improving LibreBooking.

* **Check existing issues and discussions:** Your idea might have already been discussed.
* **Provide a clear title and description:** Explain the enhancement and why it would be beneficial.
* **Outline your proposed solution if you have one.**
* **Be open to discussion:** We may have questions or alternative suggestions.

## Pull Request Process

1. Update the documentation (`README.md` and the relevant files in
   `docs/source/`) when your change affects behavior, configuration, or the API.
2. Do not change version numbers or `CHANGELOG.md` in your PR. Both are
   generated automatically at release time (see
   [Versioning and Releases](#versioning-and-releases)).
3. Your PR will be reviewed by maintainers. We aim to review PRs in a timely manner, but please be patient.
4. Address any feedback or requested changes.
5. Once your PR is approved and CI checks pass, it will be merged. Thank you for your contribution.

## Versioning and Releases

LibreBooking follows [Semantic Versioning](https://semver.org/)
(`MAJOR.MINOR.PATCH`). Version numbers are never chosen or edited by hand:
[python-semantic-release](https://python-semantic-release.readthedocs.io/)
derives the next version from the commit messages merged into `main` since
the previous release.

| Commit                                    | Version bump |
| ----------------------------------------- | ------------ |
| `fix` or `perf`                           | Patch        |
| `feat`                                    | Minor        |
| `!` in the header, or `BREAKING CHANGE:`  | Major        |
| Any other type (`docs`, `chore`, ...)     | No release   |

The largest bump among the commits wins. If no commit since the previous
release warrants a bump, no release is made.

Releases are created from the `main` branch by the `Release` GitHub Actions
workflow, which runs monthly and can also be started manually by a maintainer.
It updates the version in `lib/Config/Configuration.php`, `docs/source/conf.py`
and `SECURITY.md`, updates `CHANGELOG.md`, commits the result as
`chore: release vX.Y.Z`, tags it `vX.Y.Z`, and publishes a GitHub release. The
configuration lives in `releaserc.toml`.

Because the commit type decides the version number, choosing the correct type
(and marking breaking changes) matters. See the guidelines below. When merging
a PR with `Squash and merge`, verify both the header and body of the final
commit message. The release tool also parses embedded commit messages and
`BREAKING CHANGE:` footers, so the PR title alone does not determine the bump.
For example, a `fix:` header with an embedded `feat:` commit produces a minor
release, while a `BREAKING CHANGE:` footer produces a major release.

## Supported PHP Versions

LibreBooking only aims to support the current PHP release and the release
before it (PHP 8.5 and 8.4 as of 2026-11-16). "Release" here means a PHP
minor version line such as 8.4, not a patch release such as 8.4.1. Older PHP
versions are not tested and may stop working at any time.

After a new PHP version is released, the project adds it to the CI test
matrices and raises the minimum version to the previous release. There is no
fixed schedule for this; it happens once the new version works with
LibreBooking and its dependencies.

Raising the minimum PHP version is a breaking change. The commit must be
marked as one (see [Footer](#footer)), so it is only shipped in a major
release. The commit updates all of these together:

* `require.php` and `config.platform.php` in `composer.json`, and
  `composer.lock`
* `REQUIRED_PHP_VERSION` in `lib/preflight.php`
* the PHP version matrices in `.github/workflows/`
* the PHP versions stated in `README.md`, `AGENTS.md` and `docs/source/`

## Commit Message Guidelines

We have precise rules over how our git commit messages should be formatted.
This leads to more readable messages that are easy to follow when looking
through the project history. This also enables us to automate our Changelog
generation and version numbering at release time (see
[Versioning and Releases](#versioning-and-releases)).

### Commit Message Format

Each commit message consists of a **header**, a **body** and a **footer**. The
header has a special format that includes a **type**, a **scope** and a
**subject**:

```text
<type>(<scope>): <subject>
<BLANK LINE>
<body>
<BLANK LINE>
<footer>
```

The **header** with **type** is mandatory. The **scope** of the header is
optional as far as the automated PR checks are concerned, but be advised that
PR reviewers **may request** you provide an applicable scope.

Any line of the commit message should not be longer than 72 characters. This allows
the message to be easier to read on GitHub as well as in various git tools.

The footer should contain a reference to a GitHub Issue (e.g. #[number]).

Example 1:

```text
feat(API): Add new schedules endpoint

Add a new schedules endpoint which allows getting the resources of a schedule.

Closes: #2222
```

### AI Attribution

When an AI coding assistant contributed meaningfully to a commit (writing or
significantly modifying code, suggesting the fix, generating tests, etc.),
add an `Assisted-by` trailer to the commit footer:

```text
Assisted-by: <AgentName>:<ModelVersion>
```

Place it alongside any `Closes:` or `BREAKING CHANGE:` lines. Omit it when
the AI contribution was trivial (e.g. a one-word suggestion or only
autocomplete) or purely mechanical (running linters, reformatting).

Example:

```text
fix(reservations): correct overlap check for multi-day bookings

The start-of-day boundary was calculated in UTC rather than the
schedule's local timezone, causing false conflicts.

Closes: #1234
Assisted-by: Claude:claude-sonnet-4-6
```

### Revert

If the commit reverts a previous commit, it should begin with `revert:`,
followed by the header of the reverted commit. In the body it should say: `This
reverts commit <hash>.`, where the hash is the SHA of the commit being
reverted.

### Type

Must be one of the following:

* **feat**: A new feature
* **fix**: A bug fix
* **docs**: Documentation only changes
* **style**: Changes that do not affect the meaning of the code (white-space,
  formatting, etc)
* **refactor**: A code change that neither fixes a bug nor adds a feature
* **perf**: A code change that improves performance
* **test**: Adding missing tests or correcting existing tests
* **build**: Changes that affect the CI/CD pipeline or build system or external
  dependencies (example scopes: travis, jenkins, makefile)
* **ci**: Changes provided by DevOps for CI purposes.
* **revert**: Reverts a previous commit.
* **chore**: Other changes

### Scope

Should be one of the following:
Modules:

* **API**: A change or addition to the API
* *no scope*: If no scope is provided, it is assumed the PR does not apply to
  the above scopes
* Open to suggestions for other scopes. Use your judgement on what should be used.

### Body

Just as in the **subject**, use the imperative, present tense: "change" not "changed" nor "changes".
Here is detailed guideline on how to write the body of the commit message ([Reference](https://chris.beams.io/posts/git-commit/)):

```text
More detailed explanatory text, if necessary. Wrap it to about 72
characters or so. In some contexts, the first line is treated as the
subject of the commit and the rest of the text as the body. The
blank line separating the summary from the body is critical (unless
you omit the body entirely); various tools like `log`, `shortlog`
and `rebase` can get confused if you run the two together.

Explain the problem that this commit is solving. Focus on why you
are making this change as opposed to how (the code explains that).
Are there side effects or other unintuitive consequences of this
change? Here's the place to explain them.

Further paragraphs come after blank lines.

 - Bullet points are okay, too

 - Typically a hyphen or asterisk is used for the bullet, preceded
   by a single space, with blank lines in between, but conventions
   vary here
```

### Footer

The footer should contain a reference to a GitHub issue that this commit
**Closes** or **Resolves**.

A **breaking change** must be marked in at least one of two ways, and either
one results in a new major version:

* A footer line that starts with `BREAKING CHANGE:` followed by a description
  of what changed and what users need to do.
* A `!` before the colon in the header (e.g.
  `fix(install)!: remove the web-based migration`).

Prefer the footer, with or without the `!`: its description becomes the entry
under "Breaking Changes" in `CHANGELOG.md`. A commit marked only with `!` still
produces a major version, but is not listed there.

Example using both:

```text
fix(install)!: remove the web-based migration

Remove the legacy migration script, which is no longer supported.

BREAKING CHANGE: Direct web migration from phpScheduleIt 1.2 is no
longer supported.
```

### Pull request commit history

Keep the commit history of each pull request linear and use one commit per
logical change. Use separate commits for concerns that can be reviewed
independently. Keep a behavior change and its regression tests together. Each
commit should leave the project in a working state and follow the
[commit message guidelines](#commit-message-guidelines). The PR title should
follow the same guidelines as a commit message header.

Before pushing a correction or a change made in response to review, fold it
into the commit that introduced the change. Use `git commit --amend` to update
the latest commit. To update an earlier commit, use `git rebase -i`, mark the
commit as `edit`, amend it, and resume with `git rebase --continue`. After
rewriting a published PR branch, push with `git push --force-with-lease`.

Use **Rebase and merge** to preserve distinct commits. Use **Squash and merge**
when the PR represents a single logical change.
