<?php

declare(strict_types=1);

use LibreBooking\Application\SearchAvailability\AvailableOpeningsGrouper;

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Presenters/SearchAvailabilityPresenter.php');

class SearchAvailabilityResultsTemplateTest extends TestBase
{
    public function setUp(): void
    {
        parent::setUp();

        $this->fakeResources->SetDateFormat(key: 'schedule_daily', value: 'm-d');
        $this->fakeResources->SetDateFormat(key: 'period_time', value: 'H:i');
        $this->fakeResources->SetDateFormat(key: 'short_reservation_date', value: 'Y-m-d H:i');
    }

    public function testGroupsOpeningsByResourceAndDateWithLocalizedLabelsAndAttributes(): void
    {
        $first = new TestResourceDto(id: 1, name: 'Room');
        $second = new TestResourceDto(id: 2, name: 'Room');
        $openings = [
            $this->opening(resource: $first, start: '2025-01-15 09:00:00', end: '2025-01-15 10:00:00'),
            $this->opening(resource: $second, start: '2025-01-15 11:00:00', end: '2025-01-15 12:00:00'),
            $this->opening(resource: $first, start: '2026-01-15 14:00:00', end: '2026-01-15 15:00:00'),
            $this->opening(resource: $first, start: '2025-01-15 23:00:00', end: '2025-01-16 01:00:00'),
            $this->opening(resource: $second, start: '2025-01-16 13:00:00', end: '2025-01-16 14:00:00'),
        ];

        $xpath = $this->render(openings: $openings);
        $resources = $xpath->query(expression: '//li[contains(concat(" ", normalize-space(@class), " "), " list-group-item ")]');
        $this->assertNotFalse($resources);
        $this->assertCount(2, $resources);

        $actual = [];
        foreach ($resources as $resource) {
            $resourceNames = $xpath->query(
                expression: './/span[contains(concat(" ", normalize-space(@class), " "), " resourceName ")]',
                contextNode: $resource
            );
            $this->assertNotFalse($resourceNames);
            $this->assertCount(1, $resourceNames);
            $resourceName = $resourceNames->item(index: 0);
            $this->assertInstanceOf(DOMElement::class, $resourceName);
            $this->assertSame('h2', $resourceName->parentNode->nodeName);

            $days = $xpath->query(expression: './/dl/div', contextNode: $resource);
            $this->assertNotFalse($days);

            $renderedDays = [];
            foreach ($days as $day) {
                $labels = $xpath->query(expression: './dt', contextNode: $day);
                $this->assertNotFalse($labels);
                $this->assertCount(1, $labels);

                $slots = $xpath->query(
                    expression: './/button[contains(concat(" ", normalize-space(@class), " "), " opening ")]',
                    contextNode: $day
                );
                $this->assertNotFalse($slots);
                $renderedSlots = [];
                foreach ($slots as $slot) {
                    $this->assertInstanceOf(DOMElement::class, $slot);
                    $this->assertSame('button', $slot->getAttribute(qualifiedName: 'type'));
                    $renderedSlots[] = [
                        $slot->getAttribute(qualifiedName: 'data-resourceid'),
                        $slot->getAttribute(qualifiedName: 'data-startdate'),
                        $slot->getAttribute(qualifiedName: 'data-enddate'),
                        $xpath->evaluate(expression: 'normalize-space(.)', contextNode: $slot),
                    ];
                }

                $renderedDays[] = [trim(string: $labels->item(index: 0)->textContent), $renderedSlots];
            }

            $actual[] = [
                $resourceName->getAttribute(qualifiedName: 'data-resourceid'),
                trim(string: $resourceName->textContent),
                $renderedDays,
            ];
        }

        $this->assertSame([
            ['1', 'Room', [
                ['01-15', [
                    ['1', '2025-01-15 09:00:00', '2025-01-15 10:00:00', '09:00 - 10:00'],
                    ['1', '2025-01-15 23:00:00', '2025-01-16 01:00:00', '23:00 - 2025-01-16 01:00'],
                ]],
                ['01-15', [
                    ['1', '2026-01-15 14:00:00', '2026-01-15 15:00:00', '14:00 - 15:00'],
                ]],
            ]],
            ['2', 'Room', [
                ['01-15', [
                    ['2', '2025-01-15 11:00:00', '2025-01-15 12:00:00', '11:00 - 12:00'],
                ]],
                ['01-16', [
                    ['2', '2025-01-16 13:00:00', '2025-01-16 14:00:00', '13:00 - 14:00'],
                ]],
            ]],
        ], $actual);
    }

    public function testShowsEmptyStateWithoutResourceGroupsOrOpenings(): void
    {
        $xpath = $this->render(openings: []);
        $warnings = $xpath->query(expression: '//div[contains(concat(" ", normalize-space(@class), " "), " bg-warning-subtle ")]');
        $this->assertNotFalse($warnings);
        $this->assertCount(1, $warnings);
        $warning = $warnings->item(index: 0);
        $this->assertInstanceOf(DOMElement::class, $warning);
        $this->assertStringContainsString('NoAvailableMatchingTimes', $warning->textContent);
        // availability-search.js finds the message by this class and moves it into the page's status region
        $this->assertStringContainsString('availability-announcement', $warning->getAttribute(qualifiedName: 'class'));
        $this->assertFalse($warning->hasAttribute(qualifiedName: 'role'));

        $groups = $xpath->query(expression: '//li[contains(concat(" ", normalize-space(@class), " "), " list-group-item ")]');
        $this->assertNotFalse($groups);
        $this->assertCount(0, $groups);
        $slots = $xpath->query(expression: '//button[contains(concat(" ", normalize-space(@class), " "), " opening ")]');
        $this->assertNotFalse($slots);
        $this->assertCount(0, $slots);
    }

    public function testEachSlotIsDescribedByItsResourceAndDay(): void
    {
        $room = new TestResourceDto(id: 1, name: 'Room');
        $lab = new TestResourceDto(id: 2, name: 'Lab');
        $xpath = $this->render(openings: [
            $this->opening(resource: $room, start: '2025-01-15 09:00:00', end: '2025-01-15 10:00:00'),
            $this->opening(resource: $room, start: '2025-01-16 09:00:00', end: '2025-01-16 10:00:00'),
            $this->opening(resource: $lab, start: '2025-01-15 09:00:00', end: '2025-01-15 10:00:00'),
        ]);

        $slots = $xpath->query(expression: '//button[contains(concat(" ", normalize-space(@class), " "), " opening ")]');
        $this->assertNotFalse($slots);

        $descriptions = [];
        foreach ($slots as $slot) {
            $this->assertInstanceOf(DOMElement::class, $slot);
            $described = [];
            foreach (explode(separator: ' ', string: $slot->getAttribute(qualifiedName: 'aria-describedby')) as $id) {
                $referenced = $xpath->query(expression: sprintf('//*[@id="%s"]', $id));
                $this->assertNotFalse($referenced);
                $this->assertCount(1, $referenced, "id $id must be unique");
                $described[] = trim(string: $referenced->item(index: 0)->textContent);
            }
            $descriptions[] = $described;
        }

        $this->assertSame([['Room', '01-15'], ['Room', '01-16'], ['Lab', '01-15']], $descriptions);
    }

    public function testEscapesTheResourceName(): void
    {
        $resource = new TestResourceDto(id: 1, name: '<b>Room</b>');
        $xpath = $this->render(openings: [
            $this->opening(resource: $resource, start: '2025-01-15 09:00:00', end: '2025-01-15 10:00:00'),
        ]);

        $resourceNames = $xpath->query(expression: '//span[contains(concat(" ", normalize-space(@class), " "), " resourceName ")]');
        $this->assertNotFalse($resourceNames);
        $this->assertCount(1, $resourceNames);
        $this->assertSame('<b>Room</b>', trim(string: $resourceNames->item(index: 0)->textContent));
        $this->assertCount(0, $xpath->query(expression: '//b'));
    }

    public function testEscapesTheResourceColor(): void
    {
        // The first six characters are a valid colour, the rest tries to leave the style attribute
        $resource = new TestResourceDto(id: 1, name: 'Room', color: '#ffffff" onclick="alert(1)');
        $xpath = $this->render(openings: [
            $this->opening(resource: $resource, start: '2025-01-15 09:00:00', end: '2025-01-15 10:00:00'),
        ]);

        $resourceNames = $xpath->query(expression: '//span[contains(concat(" ", normalize-space(@class), " "), " resourceName ")]');
        $this->assertNotFalse($resourceNames);
        $resourceName = $resourceNames->item(index: 0);
        $this->assertInstanceOf(DOMElement::class, $resourceName);
        $this->assertFalse($resourceName->hasAttribute(qualifiedName: 'onclick'));
        $this->assertStringContainsString('#ffffff" onclick="alert(1)', $resourceName->getAttribute(qualifiedName: 'style'));
    }

    public function testFoundOpeningsAreCountedInTheAnnouncementForScreenReaders(): void
    {
        $resource = new TestResourceDto(id: 1, name: 'Room');
        $xpath = $this->render(openings: [
            $this->opening(resource: $resource, start: '2025-01-15 09:00:00', end: '2025-01-15 10:00:00'),
            $this->opening(resource: $resource, start: '2025-01-16 09:00:00', end: '2025-01-16 10:00:00'),
        ]);

        // availability-search.js finds the announcement by this class and moves it into the page's status region
        $announcements = $xpath->query(expression: '//*[contains(concat(" ", normalize-space(@class), " "), " availability-announcement ")]');
        $this->assertNotFalse($announcements);
        $this->assertCount(1, $announcements);
        $announcement = $announcements->item(index: 0);
        $this->assertInstanceOf(DOMElement::class, $announcement);
        $this->assertStringContainsString('visually-hidden', $announcement->getAttribute(qualifiedName: 'class'));
        // FakeResources appends the arguments to the key
        $this->assertSame('AvailableTimesFound2', trim(string: $announcement->textContent));
    }

    private function opening(TestResourceDto $resource, string $start, string $end): AvailableOpeningView
    {
        return new AvailableOpeningView(
            resource: $resource,
            start: Date::Parse(dateString: $start, timezone: 'UTC'),
            end: Date::Parse(dateString: $end, timezone: 'UTC')
        );
    }

    /**
     * Groups the openings as the presenter does, then renders them.
     *
     * @param AvailableOpeningView[] $openings
     */
    private function render(array $openings): DOMXPath
    {
        $page = new SmartyPage();
        $page->assign(
            tpl_var: 'OpeningsByResource',
            value: AvailableOpeningsGrouper::byResourceAndDay(openings: $openings, timezone: 'UTC')
        );
        $page->assign(tpl_var: 'OpeningCount', value: count($openings));

        $document = new DOMDocument();
        $document->loadHTML(source: $page->fetch(template: 'SearchAvailability/search-availability-results.tpl'));

        return new DOMXPath(document: $document);
    }
}
