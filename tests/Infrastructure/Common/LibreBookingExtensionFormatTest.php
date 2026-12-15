<?php

declare(strict_types=1);

require_once(__DIR__ . '/../../../lib/Common/namespace.php');
require_once(__DIR__ . '/../../../Domain/namespace.php');

use PHPUnit\Framework\Attributes\DataProvider;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;

/**
 * The link and format functions of LibreBookingExtension. They read the
 * configuration, the session and the address of the requested page, which
 * LibreBookingExtensionTest does not set up.
 */
class LibreBookingExtensionFormatTest extends TestBase
{
    private const TEMPLATE = 'template.twig';

    private const ROOT_PATH = '../';

    private const SCRIPT_URL = 'http://localhost/Web';

    private const PAGE_URL = 'http://localhost/Web/schedule.php';

    private const DAY_NAME_FORMAT_KEY = 'with_day_name';

    /**
     * A Thursday, at 14:30 in UTC and at 09:30 in New York.
     */
    private const DATE = '2026-03-05 14:30:00';

    private const USER_ID = 42;

    private const TRANSLATED_DAYS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];

    private TwigRenderer $renderer;

    private SmartyPage $page;

    public function setUp(): void
    {
        parent::setUp();

        $resources = new class () extends FakeResources {
            public function GetDays($key)
            {
                return LibreBookingExtensionFormatTest::translatedDays(key: $key);
            }
        };
        $resources->SetDateFormat(key: self::DAY_NAME_FORMAT_KEY, value: 'l, m/d/Y');
        Resources::SetInstance($resources);

        $this->fakeConfig->_ScriptUrl = self::SCRIPT_URL;
        $this->fakeConfig->SetKey(configDef: ConfigKeys::UPLOAD_IMAGE_URL, value: 'uploads/images');
        $this->fakeServer->Url = self::PAGE_URL;

        $this->renderer = new TwigRenderer(rootPath: self::ROOT_PATH);
        $this->page = new SmartyPage(RootPath: self::ROOT_PATH);
    }

    /**
     * @return string[]
     */
    public static function translatedDays(string $key): array
    {
        return $key === 'full' ? self::TRANSLATED_DAYS : [];
    }

    /**
     * @param array<string, mixed> $smartyParams
     */
    #[DataProvider('functionsWithTheOutputOfSmarty')]
    public function testFunctionHasTheOutputOfTheSmartyPlugin(
        string $source,
        string $smartyMethod,
        array $smartyParams,
        string $expected
    ): void {
        $html = $this->render(source: $source, context: ['date' => self::date()]);

        $this->assertSame($expected, $html);
        $this->assertSame($this->smartyPluginOutput(method: $smartyMethod, params: $smartyParams), $html);
    }

    /**
     * @return array<string, array{string, string, array<string, mixed>, string}>
     */
    public static function functionsWithTheOutputOfSmarty(): array
    {
        return [
            'html_link with a relative address' => [
                "{{ html_link(key: 'AllUsers', href: 'admin/manage_users.php') }}",
                'PrintLink',
                ['key' => 'AllUsers', 'href' => 'admin/manage_users.php'],
                '<a href="../admin/manage_users.php" class="link-primary" title="AllUsers" >'
                    . '<i class="bi bi-people-fill me-1"></i>AllUsers</a>',
            ],
            'html_link with an address from the root of the site' => [
                "{{ html_link(key: 'AllGroups', href: '/Web/admin/manage_groups.php') }}",
                'PrintLink',
                ['key' => 'AllGroups', 'href' => '/Web/admin/manage_groups.php'],
                '<a href="/Web/admin/manage_groups.php" class="link-primary" title="AllGroups" >'
                    . '<i class="bi bi-people-fill me-1"></i>AllGroups</a>',
            ],
            'html_link with a title and an attribute' => [
                "{{ html_link(key: 'AllUsers', href: 'users.php', title: 'ShowAll', attributes: {id: 'allUsers'}) }}",
                'PrintLink',
                ['key' => 'AllUsers', 'href' => 'users.php', 'title' => 'ShowAll', 'id' => 'allUsers'],
                '<a href="../users.php" class="link-primary" title="ShowAll" id="allUsers" >'
                    . '<i class="bi bi-people-fill me-1"></i>AllUsers</a>',
            ],
            'html_link with an address that needs escaping' => [
                "{{ html_link(key: 'AllUsers', href: 'users.php?a=\"1\"&amp;b=<2>') }}",
                'PrintLink',
                ['key' => 'AllUsers', 'href' => 'users.php?a="1"&amp;b=<2>'],
                '<a href="../users.php?a=&quot;1&quot;&amp;b=&lt;2&gt;" class="link-primary" title="AllUsers" >'
                    . '<i class="bi bi-people-fill me-1"></i>AllUsers</a>',
            ],
            'add_querystring' => [
                "{{ add_querystring('SHOW_FULL_WEEK', '1') }}",
                'AddQueryString',
                ['key' => 'SHOW_FULL_WEEK', 'value' => '1'],
                'http://localhost/Web/schedule.php?sfw=1',
            ],
            'add_querystring with named arguments and a number' => [
                "{{ add_querystring(key: 'SHOW_FULL_WEEK', value: 1) }}",
                'AddQueryString',
                ['key' => 'SHOW_FULL_WEEK', 'value' => 1],
                'http://localhost/Web/schedule.php?sfw=1',
            ],
            'add_querystring with a null value' => [
                "{{ add_querystring(key: 'SHOW_FULL_WEEK', value: null) }}",
                'AddQueryString',
                ['key' => 'SHOW_FULL_WEEK', 'value' => null],
                'http://localhost/Web/schedule.php?sfw=',
            ],
            'resource_image' => [
                "{{ resource_image('room.jpg') }}",
                'GetResourceImage',
                ['image' => 'room.jpg'],
                'http://localhost/Web/uploads/images/room.jpg',
            ],
            'fullname' => [
                "{{ fullname(first: 'Ada', last: 'Lovelace') }}",
                'DisplayFullName',
                ['first' => 'Ada', 'last' => 'Lovelace'],
                'Ada Lovelace',
            ],
            'fullname with positional arguments' => [
                "{{ fullname('Ada', 'Lovelace') }}",
                'DisplayFullName',
                ['first' => 'Ada', 'last' => 'Lovelace'],
                'Ada Lovelace',
            ],
            'fullname that needs escaping, with an entity it already has' => [
                "{{ fullname(first: 'Tom &amp; <b>', last: 'O\\'Brien \"x\"') }}",
                'DisplayFullName',
                ['first' => 'Tom &amp; <b>', 'last' => 'O\'Brien "x"'],
                'Tom &amp; &lt;b&gt; O&#039;Brien &quot;x&quot;',
            ],
            'fullname without names' => [
                '{{ fullname(first: null, last: null) }}',
                'DisplayFullName',
                ['first' => null, 'last' => null],
                ' ',
            ],
            'fullname for a CSV file' => [
                "{% autoescape false %}{{ fullname(first: 'Tom &amp; <b>', last: 'O\\'Brien \"x\"', csv: true) }}"
                    . '{% endautoescape %}',
                'DisplayFullName',
                ['first' => 'Tom &amp; <b>', 'last' => 'O\'Brien "x"', 'csv' => true],
                'Tom &amp; <b> O\'Brien ""x""',
            ],
            'formatdate without a date' => [
                '{{ formatdate() }}',
                'FormatDate',
                [],
                '',
            ],
            'formatdate with a null date' => [
                "{{ formatdate(date: null, key: 'general_datetime') }}",
                'FormatDate',
                ['date' => null, 'key' => 'general_datetime'],
                '',
            ],
            'formatdate with an empty date' => [
                "{{ formatdate(date: '') }}",
                'FormatDate',
                ['date' => ''],
                '',
            ],
            'formatdate with the default key' => [
                '{{ formatdate(date: date) }}',
                'FormatDate',
                ['date' => 'the date'],
                '03/05/26',
            ],
            'formatdate with a key' => [
                "{{ formatdate(date: date, key: 'general_datetime') }}",
                'FormatDate',
                ['date' => 'the date', 'key' => 'general_datetime'],
                '03/05/26 02:30:00',
            ],
            'format_date with a positional date, a key and a timezone' => [
                "{{ format_date(date, key: 'general_datetime', timezone: 'America/New_York') }}",
                'FormatDate',
                ['date' => 'the date', 'key' => 'general_datetime', 'timezone' => 'America/New_York'],
                '03/05/26 09:30:00',
            ],
            'formatdate with a positional timezone and format' => [
                "{{ formatdate(date, 'America/New_York', 'H:i') }}",
                'FormatDate',
                ['date' => 'the date', 'timezone' => 'America/New_York', 'format' => 'H:i'],
                '09:30',
            ],
            'formatdate with a positional null timezone and a format' => [
                "{{ formatdate(date, null, 'Y-m-d H:i') }}",
                'FormatDate',
                ['date' => 'the date', 'format' => 'Y-m-d H:i'],
                '2026-03-05 14:30',
            ],
            'formatdate with a key whose format has the name of the day' => [
                "{{ formatdate(date: date, key: 'with_day_name') }}",
                'FormatDate',
                ['date' => 'the date', 'key' => 'with_day_name'],
                'jeudi, 03/05/2026',
            ],
            'formatdate with a format that has the name of the day' => [
                "{{ formatdate(date: date, format: 'l, m/d/Y') }}",
                'FormatDate',
                ['date' => 'the date', 'format' => 'l, m/d/Y'],
                'Thursday, 03/05/2026',
            ],
            'formatdate with a date as a string' => [
                "{{ formatdate(date: '2026-03-05 14:30:00', format: 'Y-m-d H:i') }}",
                'FormatDate',
                ['date' => '2026-03-05 14:30:00', 'format' => 'Y-m-d H:i'],
                '2026-03-05 14:30',
            ],
            'formatcurrency' => [
                "{{ formatcurrency(amount: 1234.5, currency: 'USD') }}",
                'FormatCurrency',
                ['amount' => 1234.5, 'currency' => 'USD'],
                '$1,234.50',
            ],
            'formatcurrency with an amount as a string and another currency' => [
                "{{ formatcurrency(amount: '1234.5', currency: 'EUR') }}",
                'FormatCurrency',
                ['amount' => '1234.5', 'currency' => 'EUR'],
                '€1,234.50',
            ],
            'formatcurrency without a currency' => [
                '{{ formatcurrency(amount: 5) }}',
                'FormatCurrency',
                ['amount' => 5],
                '$5.00',
            ],
            'formatcurrency with something that is not a number' => [
                "{{ formatcurrency(amount: 'free', currency: 'USD') }}",
                'FormatCurrency',
                ['amount' => 'free', 'currency' => 'USD'],
                '$0.00',
            ],
            'formatcurrency with a null currency' => [
                '{{ formatcurrency(amount: 5, currency: null) }}',
                'FormatCurrency',
                ['amount' => 5, 'currency' => null],
                '$5.00',
            ],
            'formatcurrency without an amount' => [
                '{{ formatcurrency() }}',
                'FormatCurrency',
                [],
                '$0.00',
            ],
            'js_array' => [
                "{{ js_array(array: ['Mon', 'O\\'Brien', '</script>', '\"&', 5]) }}",
                'CreateJavascriptArray',
                ['array' => ['Mon', 'O\'Brien', '</script>', '"&', 5]],
                '["Mon","O\\u0027Brien","\\u003C\\/script\\u003E","\\u0022\\u0026","5"]',
            ],
            'js_array with keys' => [
                "{{ js_array(array: {first: 'Mon', second: 'Tue'}) }}",
                'CreateJavascriptArray',
                ['array' => ['first' => 'Mon', 'second' => 'Tue']],
                '["Mon","Tue"]',
            ],
            'js_array without values' => [
                '{{ js_array(array: []) }}',
                'CreateJavascriptArray',
                ['array' => []],
                '[]',
            ],
            'linebreak' => [
                '{{ linebreak() }}',
                'LineBreak',
                [],
                "\n",
            ],
        ];
    }

    #[DataProvider('privacyCases')]
    public function testFullNameHidesTheNameLikeTheSmartyPlugin(
        bool $isAdmin,
        string $arguments,
        string $expected
    ): void {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PRIVACY_HIDE_USER_DETAILS, value: 'true');
        $this->fakeUser->IsAdmin = $isAdmin;

        $html = $this->render(
            source: "{% autoescape false %}{{ fullname(first: 'Ada', last: 'Lovelace'" . $arguments . ') }}'
                . '{% endautoescape %}',
            context: ['isOwner' => true]
        );

        $this->assertSame($expected, $html);
    }

    /**
     * @return array<string, array{bool, string, string}>
     */
    public static function privacyCases(): array
    {
        return [
            'someone who is not an administrator' => [false, '', 'Private'],
            'an administrator' => [true, '', 'Ada Lovelace'],
            'ignorePrivacy' => [false, ', ignorePrivacy: true', 'Ada Lovelace'],
            'ignorePrivacy from a variable' => [false, ', ignorePrivacy: isOwner', 'Ada Lovelace'],
            'ignorePrivacy false' => [false, ', ignorePrivacy: false', 'Private'],
            'a CSV file' => [false, ', csv: true', 'Private'],
            'a CSV file with ignorePrivacy' => [false, ', ignorePrivacy: true, csv: true', 'Ada Lovelace'],
        ];
    }

    /**
     * @param array<string, mixed> $smartyParams
     */
    #[DataProvider('privacyParameters')]
    public function testFullNameWithHiddenDetailsHasTheOutputOfTheSmartyPlugin(
        string $arguments,
        array $smartyParams
    ): void {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PRIVACY_HIDE_USER_DETAILS, value: 'true');
        $this->fakeUser->IsAdmin = false;

        $this->assertSame(
            $this->smartyPluginOutput(
                method: 'DisplayFullName',
                params: ['first' => 'Ada', 'last' => 'Lovelace'] + $smartyParams
            ),
            $this->render(source: "{{ fullname(first: 'Ada', last: 'Lovelace'" . $arguments . ') }}')
        );
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function privacyParameters(): array
    {
        return [
            'no parameter' => ['', []],
            'ignorePrivacy' => [', ignorePrivacy: true', ['ignorePrivacy' => true]],
            'csv' => [', csv: true', ['csv' => true]],
        ];
    }

    /**
     * Smarty reads the parameter with FILTER_VALIDATE_BOOLEAN. PHP itself
     * would take "false", "off" and "no" for true.
     */
    #[DataProvider('booleanValues')]
    public function testFullNameReadsIgnorePrivacyLikeTheSmartyPlugin(mixed $value, bool $isTrue): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PRIVACY_HIDE_USER_DETAILS, value: 'true');
        $this->fakeUser->IsAdmin = false;

        $html = $this->render(
            source: "{{ fullname(first: 'Ada', last: 'Lovelace', ignorePrivacy: value) }}",
            context: ['value' => $value]
        );

        $this->assertSame($isTrue ? 'Ada Lovelace' : 'Private', $html);
        $this->assertSame(
            $this->smartyPluginOutput(
                method: 'DisplayFullName',
                params: ['first' => 'Ada', 'last' => 'Lovelace', 'ignorePrivacy' => $value]
            ),
            $html
        );
    }

    /**
     * A name for a CSV file has its quotes doubled and is not escaped
     * for HTML.
     */
    #[DataProvider('booleanValues')]
    public function testFullNameReadsCsvLikeTheSmartyPlugin(mixed $value, bool $isTrue): void
    {
        $html = $this->render(
            source: "{{ fullname(first: '<Ada>', last: '\"Lovelace\"', csv: value) }}",
            context: ['value' => $value]
        );

        $this->assertSame($isTrue ? '<Ada> ""Lovelace""' : '&lt;Ada&gt; &quot;Lovelace&quot;', $html);
        $this->assertSame(
            $this->smartyPluginOutput(
                method: 'DisplayFullName',
                params: ['first' => '<Ada>', 'last' => '"Lovelace"', 'csv' => $value]
            ),
            $html
        );
    }

    /**
     * @return array<string, array{mixed, bool}>
     */
    public static function booleanValues(): array
    {
        return [
            'bool true' => [true, true],
            'string true' => ['true', true],
            'string on' => ['on', true],
            'string yes' => ['yes', true],
            'string 1' => ['1', true],
            'int 1' => [1, true],
            'bool false' => [false, false],
            'string false' => ['false', false],
            'string off' => ['off', false],
            'string no' => ['no', false],
            'string 0' => ['0', false],
            'int 0' => [0, false],
            'an empty string' => ['', false],
            'null' => [null, false],
            'a string that is no boolean' => ['maybe', false],
        ];
    }

    public function testFullNameUsesTheConfiguredFormat(): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::NAME_FORMAT, value: '{last}, {first}');

        $html = $this->render(source: "{{ fullname(first: 'Ada', last: 'Lovelace') }}");

        $this->assertSame('Lovelace, Ada', $html);
        $this->assertSame(
            $this->smartyPluginOutput(method: 'DisplayFullName', params: ['first' => 'Ada', 'last' => 'Lovelace']),
            $html
        );
    }

    /**
     * Smarty writes the address as it is. Twig escapes it for the HTML
     * attribute that it is written into.
     */
    public function testAddQueryStringIsEscapedByTwig(): void
    {
        $this->fakeServer->Url = self::PAGE_URL . '?sid=1&rid="2"';

        $html = $this->render(source: "{{ add_querystring('SHOW_FULL_WEEK', '1') }}");
        $smarty = $this->smartyPluginOutput(
            method: 'AddQueryString',
            params: ['key' => 'SHOW_FULL_WEEK', 'value' => '1']
        );

        $this->assertSame('http://localhost/Web/schedule.php?sid=1&amp;rid=&quot;2&quot;&amp;sfw=1', $html);
        $this->assertSame('http://localhost/Web/schedule.php?sid=1&rid="2"&sfw=1', $smarty);
    }

    #[DataProvider('namesThatAreNotQueryStringKeys')]
    public function testAddQueryStringWithANameThatIsNotAQueryStringKeyIsAnError(string $name): void
    {
        try {
            $this->render(source: "{{ add_querystring(name, '1') }}", context: ['name' => $name]);
            $this->fail('The template was rendered.');
        } catch (RuntimeError $error) {
            $cause = $error->getPrevious();

            $this->assertInstanceOf(InvalidArgumentException::class, $cause);
            $this->assertSame(sprintf('"%s" is not the name of a query string key.', $name), $cause->getMessage());
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function namesThatAreNotQueryStringKeys(): array
    {
        return [
            'an unknown name' => ['NO_SUCH_KEY'],
            'an empty name' => [''],
            'the value of a key' => ['sfw'],
            'class' => ['class'],
        ];
    }

    /**
     * The check for "http://" is that of the Smarty plugin.
     */
    public function testResourceImageWithAnImageAddressThatHasAHostIsNotRelativeToTheApplication(): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::UPLOAD_IMAGE_URL, value: 'http://cdn.example.com/images');

        $html = $this->render(source: "{{ resource_image('room.jpg') }}");

        $this->assertSame('http://cdn.example.com/images/room.jpg', $html);
        $this->assertSame(
            $this->smartyPluginOutput(method: 'GetResourceImage', params: ['image' => 'room.jpg']),
            $html
        );
    }

    /**
     * Smarty writes the address as it is.
     */
    public function testResourceImageIsEscapedByTwig(): void
    {
        $html = $this->render(source: '{{ resource_image(image) }}', context: ['image' => 'a&b"c.jpg']);

        $this->assertSame('http://localhost/Web/uploads/images/a&amp;b&quot;c.jpg', $html);
    }

    public function testFormatCurrencyIsEscapedByTwig(): void
    {
        $html = $this->render(
            source: '{{ formatcurrency(amount: 5, currency: currency) }}',
            context: ['currency' => '<b>']
        );

        $this->assertStringNotContainsString('<', $html);
    }

    public function testHtmlLinkEscapesItsTextAndItsTitle(): void
    {
        $resources = $this->createStub(Resources::class);
        $resources->method('GetString')->willReturn('"<');
        $resources->CurrentLanguage = 'en_us';

        $renderer = new TwigRenderer(resources: $resources, rootPath: self::ROOT_PATH);
        $renderer->environment()->setLoader(
            loader: new ArrayLoader(templates: [self::TEMPLATE => "{{ html_link(key: 'AllUsers', href: 'users.php') }}"])
        );

        $this->assertSame(
            '<a href="../users.php" class="link-primary" title="&quot;&lt;" >'
                . '<i class="bi bi-people-fill me-1"></i>&quot;&lt;</a>',
            $renderer->render(templateName: self::TEMPLATE)
        );
    }

    /**
     * The Smarty plugin also calls PHP's flush().
     */
    public function testFlushWritesTheCommentOfTheSmartyPlugin(): void
    {
        $this->assertSame('<!-- flushing -->', $this->render(source: '{{ flush() }}'));
    }

    /**
     * @param string $smartySource the expression of the Smarty templates
     */
    #[DataProvider('dateExpressions')]
    public function testDateFunctionHasTheOutputOfTheSmartyExpression(
        string $source,
        string $smartySource,
        string $expected
    ): void {
        Date::_SetNow(self::date());

        $html = $this->render(source: $source);

        $this->assertSame($expected, $html);
        $this->assertSame($this->page->fetch(template: 'string:' . $smartySource), $html);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function dateExpressions(): array
    {
        return [
            'now' => [
                "{{ now().Format('Y-m-d H:i:s') }}",
                "{Date::Now()->Format('Y-m-d H:i:s')}",
                self::DATE,
            ],
            'now with hours added' => [
                "{{ now().AddHours(1).Format('H:00') }}",
                "{Date::Now()->AddHours(1)->Format('H:00')}",
                '15:00',
            ],
            'now in another timezone' => [
                "{{ now().ToTimezone('America/New_York').Format('H:i') }}",
                "{Date::Now()->ToTimezone('America/New_York')->Format('H:i')}",
                '09:30',
            ],
            'now as the date of formatdate' => [
                "{{ formatdate(date: now(), key: 'general_datetime') }}",
                "{formatdate date=Date::Now() key='general_datetime'}",
                '03/05/26 02:30:00',
            ],
            'now in a comparison' => [
                '{% if now().DateEquals(now()) %}today{% endif %}',
                '{if Date::Now()->DateEquals(Date::Now())}today{/if}',
                'today',
            ],
            'date_min' => [
                "{% set lastDate = date_min() %}{{ lastDate.Format('Y-m-d') }}",
                "{assign var=lastDate value=Date::Min()}{\$lastDate->Format('Y-m-d')}",
                '0001-01-01',
            ],
            'date_pattern' => [
                "{{ date_pattern('with_day_name') }}",
                "{Resources::GetInstance()->GetDateFormat('with_day_name')}",
                'l, m/d/Y',
            ],
        ];
    }

    /**
     * A date format can have a backslash, in front of a letter that is not
     * part of the format.
     */
    public function testDatePatternIsTextThatATemplateEncodesForItsPlace(): void
    {
        $resources = new FakeResources();
        $resources->SetDateFormat(key: self::DAY_NAME_FORMAT_KEY, value: 'j \d\e "F" <b>');
        $this->renderer = new TwigRenderer(resources: $resources, rootPath: self::ROOT_PATH);

        $this->assertSame(
            'j \d\e &quot;F&quot; &lt;b&gt;',
            $this->render(source: "{{ date_pattern('with_day_name') }}")
        );
        $this->assertSame(
            'j \\\\d\\\\e \"F\" <b>',
            $this->render(source: "{{ date_pattern('with_day_name')|escape_js }}")
        );
    }

    #[DataProvider('userIds')]
    public function testCurrentUserIdHasTheOutputOfTheSmartyExpression(int|string $userId, string $expected): void
    {
        $this->fakeUser->UserId = $userId;

        $html = $this->render(source: '{{ current_user_id() }}');

        $this->assertSame($expected, $html);
        $this->assertSame(
            $this->page->fetch(template: 'string:{ServiceLocator::GetServer()->GetUserSession()->UserId}'),
            $html
        );
    }

    /**
     * @return array<string, array{int|string, string}>
     */
    public static function userIds(): array
    {
        return [
            'a number' => [self::USER_ID, '42'],
            'a string' => ['42', '42'],
            'someone who is not logged in' => [0, '0'],
            'a session without an id' => ['', ''],
        ];
    }

    private static function date(): Date
    {
        return Date::Parse(dateString: self::DATE, timezone: 'UTC');
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $source, array $context = []): string
    {
        $this->renderer->environment()->setLoader(
            loader: new ArrayLoader(templates: [self::TEMPLATE => $source])
        );

        return $this->renderer->render(templateName: self::TEMPLATE, vars: $context);
    }

    /**
     * A parameter with the value "the date" gets the date of the tests,
     * which a data provider cannot build before the timezone is set up.
     *
     * @param array<string, mixed> $params
     */
    private function smartyPluginOutput(string $method, array $params): string
    {
        if (($params['date'] ?? null) === 'the date') {
            $params['date'] = self::date();
        }

        return $this->page->{$method}(
            params: $params,
            template: $this->page->createTemplate('string:')
        );
    }
}
