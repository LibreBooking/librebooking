const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const script = fs.readFileSync(path.join(root, 'Web/scripts/admin/schedule.js'), 'utf8');
const dateHelperScript = fs.readFileSync(path.join(root, 'Web/scripts/date-helper.js'), 'utf8');

// The period_time formats of the language files, which the page passes as timeFormat
const formats = {
  'g:i A': { hour: 'numeric', minute: '2-digit', hour12: true, meridiem: 'short' },
  'G:i': { hour: 'numeric', minute: '2-digit', hour12: false },
  'G.i': { hour: 'numeric', minute: '2-digit', hour12: false },
  'H:i': { hour: '2-digit', minute: '2-digit', hour12: false },
};

/** Opens the custom layout calendar and returns the options that the script gives to FullCalendar */
function customLayoutCalendarOptions(timeFormat) {
  const handlers = {};
  // Stands in for jQuery and for the elements: every call and every property is
  // this object again, and as a value it is a string. It keeps the handlers of
  // on(type, [selector,] handler).
  const on = (type, selector, handler) => {
    handlers[handler ? `${type} ${selector}` : type] = handler ?? selector;
    return stub;
  };
  const stub = new Proxy(function () {}, {
    get: (target, name) => {
      if (name === Symbol.toPrimitive) return () => 'stub';
      return name === 'on' ? on : stub;
    },
    apply: () => stub,
  });

  let options;
  class FullCalendarStub {
    constructor(element, calendarOptions) {
      options = calendarOptions;
    }
    render() {}
  }

  const context = {
    $: stub,
    document: { getElementById: () => stub, querySelectorAll: () => [], documentElement: { lang: 'en' } },
    FullCalendar: { Calendar: FullCalendarStub },
    ConfigureAsyncForm: () => {},
    setDialogVisible: () => {},
  };
  const ScheduleManagement = vm.runInNewContext(`${dateHelperScript}\n${script}\nScheduleManagement`, context);
  new ScheduleManagement({ calendarOptions: { timeFormat, buttonText: {} } }).init();

  // A custom layout: the clicked button has a layout type other than 0
  handlers['click .changeLayoutButton'].call(stub, { target: stub });
  handlers['shown.bs.modal']();

  // Copied, because objects of another context are never strictly equal
  return structuredClone({
    eventDisplay: options.eventDisplay,
    displayEventEnd: options.displayEventEnd,
    event: options.eventTimeFormat,
    slot: options.slotLabelFormat,
  });
}

test('the time slots are blocks that show their start and end time', () => {
  const options = customLayoutCalendarOptions('H:i');

  assert.equal(options.eventDisplay, 'block');
  assert.equal(options.displayEventEnd, true);
});

test('the times are in the format of the language', () => {
  for (const [format, expected] of Object.entries(formats)) {
    const options = customLayoutCalendarOptions(format);
    assert.deepEqual({ event: options.event, slot: options.slot }, { event: expected, slot: expected }, format);
  }
});

test('the test above has the time format of every language', () => {
  const lang = path.join(root, 'lang');
  const used = fs
    .readdirSync(lang)
    .filter((name) => name.endsWith('.php'))
    .map((name) => fs.readFileSync(path.join(lang, name), 'utf8').match(/\['period_time'\] = '([^']*)'/)?.[1])
    .filter((format) => format !== undefined);

  assert.ok(used.length > 0);
  assert.deepEqual(
    used.filter((format) => !(format in formats)),
    []
  );
});
