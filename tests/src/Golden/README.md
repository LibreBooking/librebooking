# Golden template tests

The tests in this directory support the migration from Smarty to Twig. A
golden test checks that a Twig template renders the same page as the Smarty
template it replaces.

There are two ways to compare:

- `assertEnginesMatch()` renders both templates with the same variables in
  the test. Use it while the Smarty template exists: it fails as soon as
  only one of the two templates is changed. See
  `GlobalIncludesGoldenTest.php`
- `assertMatchesBaseline()` compares the Twig output with a baseline file,
  which keeps the output of the Smarty template. It does not notice a
  change in the Smarty template, and a page that prints the version of the
  application needs a new baseline for every release

## Files

| Path | Content |
| --- | --- |
| `GoldenTemplateTestCase.php` | Base class of the golden tests |
| `HtmlNormalizer.php` | Removes differences that a browser does not show |
| `<Name>GoldenTest.php` | A golden test |
| `baselines/<name>.html` | Normalized output of a Smarty template |
| `fixtures/<name>.php` | Returns the template variables of a test |

Every class here is in the `LibreBooking\Tests\Golden` namespace and is
autoloaded. The `baselines/` directory is created with the first baseline.

## What is compared

Both sides are passed through `HtmlNormalizer::normalize()` first:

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
- A baseline is a copy. When the Smarty template changes, capture the
  baseline again and port the change to the Twig template
- A final newline in a baseline file is ignored, so a baseline can be
  saved with an editor

## Adding a golden test with a baseline

1. Add a fixture in `fixtures/` that returns the template variables:

   ```php
   <?php

   // tests/src/Golden/fixtures/wait-box.php
   return [
       'translateKey' => 'Working',
   ];
   ```

2. Add the test. It captures the baseline when `UPDATE_GOLDEN=1` is set,
   and compares otherwise:

   ```php
   <?php

   // tests/src/Golden/WaitBoxGoldenTest.php
   declare(strict_types=1);

   namespace LibreBooking\Tests\Golden;

   use TwigRenderer;

   class WaitBoxGoldenTest extends GoldenTemplateTestCase
   {
       public function testWaitBoxMatchesBaseline(): void
       {
           $vars = require __DIR__ . '/fixtures/wait-box.php';

           if (getenv('UPDATE_GOLDEN') === '1') {
               $this->captureSmartyBaseline(
                   templateName: 'wait-box.tpl',
                   vars: $vars,
                   baselineName: 'wait-box'
               );
               $this->markTestSkipped('Baseline captured from Smarty');
           }

           $renderer = new TwigRenderer();
           $html = $renderer->render(templateName: 'wait-box.twig', vars: $vars);

           $this->assertMatchesBaseline(baselineName: 'wait-box', renderedHtml: $html);
       }
   }
   ```

   A class of the legacy tree, such as `TwigRenderer` or `Resources`, is not
   in a namespace. Import each one with `use`, as the example does.

3. Capture the baseline. The test is reported as skipped:

   ```bash
   UPDATE_GOLDEN=1 composer phpunit -- tests/src/Golden/WaitBoxGoldenTest.php
   ```

4. Run the test without `UPDATE_GOLDEN`, then commit the fixture, the
   baseline and the test together.

`assertMatchesBaseline()` fails when the baseline file does not exist. It
never writes one, because the HTML it is given is not the output of Smarty.

## Running the tests

```bash
# Only the golden tests
composer phpunit -- --testsuite golden

# The default suite includes them
composer phpunit

# Capture every baseline again
UPDATE_GOLDEN=1 composer phpunit -- --testsuite golden
```
