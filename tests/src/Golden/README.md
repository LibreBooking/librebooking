# Golden template tests

The tests in this directory support the migration from Smarty to Twig. A
golden test checks that a Twig template renders the same page as the Smarty
template it replaces.

`assertEnginesMatch()` renders both templates with the same variables and
compares the results. A change to only one of the two templates fails the
test when it changes the output of a tested case.

Both templates have to exist. Delete a golden test together with the Smarty
template it renders.

## Files

| Path | Content |
| --- | --- |
| `GoldenTemplateTestCase.php` | Base class of the golden tests |
| `<Name>GoldenTest.php` | A golden test |
| `fixtures/<name>.php` | Returns the template variables of a test |

Every class here is in the `LibreBooking\Tests\Golden` namespace and is
autoloaded.

## What is compared

Both sides are passed through `HtmlNormalizer::normalize()` first. The class
is in `src/Common/Templating/` and removes differences that a browser does
not show:

- The numeric entities of the quotes are written by name: `&#039;` and
  `&#39;` become `&apos;`, and `&#34;` becomes `&quot;`. Other numeric
  entities lose their leading zeros
- Single quotes around an attribute value become double quotes, unless the
  value contains a double quote
- Whitespace between two attributes becomes one space
- A run of whitespace in text, between two tags or in a comment becomes
  one space. It is not removed: a browser shows the space between two
  links or buttons
- The result is trimmed

The content of a `<script>` or a `<style>` is not changed at all. It is not
HTML, and whitespace can change what a script does: a line break ends a
`//` comment, and a string may contain spaces.

Whitespace is kept as it is inside an attribute value, a `<textarea>` and
a `<pre>`. Only the newline right after the start tag of a `<textarea>` or
`<pre>` is removed, as a browser does.

A difference in tags, their order, attributes or text fails the test.

Limitations:

- A change in the amount of whitespace in text is not detected
- Some differences fail the test although a browser does not show them:
  whitespace that is added or removed between two block elements, and
  indentation or blank lines in a `<script>` or a `<style>`. Keep the line
  breaks and the indentation of the Smarty template in the Twig template

## Adding a golden test

1. Add a fixture in `fixtures/` that returns the template variables:

   ```php
   <?php

   // tests/src/Golden/fixtures/wait-box.php
   return [
       'translateKey' => 'Working',
   ];
   ```

2. Add the test. The name of the template has no extension:

   ```php
   <?php

   // tests/src/Golden/WaitBoxGoldenTest.php
   declare(strict_types=1);

   namespace LibreBooking\Tests\Golden;

   class WaitBoxGoldenTest extends GoldenTemplateTestCase
   {
       public function testWaitBox(): void
       {
           $vars = require __DIR__ . '/fixtures/wait-box.php';

           $this->assertEnginesMatch(templateName: 'wait-box', vars: $vars);
       }
   }
   ```

   A class of the legacy tree, such as `TwigRenderer` or `Resources`, is not
   in a namespace. Import each one that the test names with `use`.

A template that is a complete page also needs the variables of the header and
the footer: add `self::pageVariables()` to the ones of the test, as
`RootPagesGoldenTest.php` does. The base class restores `$_SERVER`, `$_COOKIE`
and `Resources` after each test. A test that has its own `setUp()` or
`tearDown()` has to call the one of the base class.

See `GlobalIncludesGoldenTest.php` for a test that renders a template with
many sets of variables.

## Running the tests

```bash
# Only the golden tests
composer phpunit -- --testsuite golden

# The default suite includes them
composer phpunit
```
