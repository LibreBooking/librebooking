const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const script = fs.readFileSync(path.join(root, 'Web/scripts/calendar.js'), 'utf8');
const dateHelperScript = fs.readFileSync(path.join(root, 'Web/scripts/date-helper.js'), 'utf8');

const formats = {
  'h:mmt': { hour: 'numeric', minute: '2-digit', hour12: true, meridiem: 'narrow' },
  'H:mm': { hour: 'numeric', minute: '2-digit', hour12: false },
  'H:mmt': { hour: 'numeric', minute: '2-digit', hour12: false },
  'HH:mm': { hour: '2-digit', minute: '2-digit', hour12: false },
  'H:i': { hour: '2-digit', minute: '2-digit', hour12: false },
};

/** Returns the options that the script gives to FullCalendar. */
function fullCalendarOptions(timeFormat) {
  // Stands in for jQuery: every call and every property is this object again
  const $ = new Proxy(function () {}, { get: () => $, apply: () => $ });
  let options;
  class FullCalendarStub {
    constructor(element, calendarOptions) {
      options = calendarOptions;
    }
    render() {}
  }
  const context = {
    $,
    document: { getElementById: () => ({}), documentElement: { lang: 'en' } },
    FullCalendar: { Calendar: FullCalendarStub },
  };
  const Calendar = vm.runInNewContext(`${dateHelperScript}\n${script}\nCalendar`, context);
  new Calendar({ timeFormat, eventsData: {} }).init();

  // Copied, because objects of another context are never strictly equal
  return structuredClone({ event: options.eventTimeFormat, slot: options.slotLabelFormat });
}

test('the calendar shows times in the format of the language', () => {
  for (const [format, expected] of Object.entries(formats)) {
    assert.deepEqual(fullCalendarOptions(format), { event: expected, slot: expected }, format);
  }
});

test('the test above has the time format of every language', () => {
  const lang = path.join(root, 'lang');
  const used = fs
    .readdirSync(lang)
    .filter((name) => name.endsWith('.php'))
    .map((name) => fs.readFileSync(path.join(lang, name), 'utf8').match(/\['calendar_time'\] = '([^']*)'/)?.[1])
    .filter((format) => format !== undefined);

  assert.ok(used.length > 0);
  assert.deepEqual(
    used.filter((format) => !(format in formats)),
    []
  );
});
