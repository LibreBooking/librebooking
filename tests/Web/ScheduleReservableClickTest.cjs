const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../Web/scripts/schedule.js'), 'utf8');

const button = {
  data: { href: 'reservation.php?rid=1&sid=3&rd=2026-03-06', start: '2026-03-06+00%3A00%3A00', end: '2026-03-06' },
};
const icon = { data: {} };

/** Clicks on an element in the button and returns the address that is opened. */
function click(target) {
  const handlers = {};
  // Stands in for jQuery: every call and every property is this object again.
  // It keeps the handlers of on(type, selector, handler) and has the data
  // attributes of the elements above.
  const on = (type, selector, handler) => {
    if (handler) handlers[`${type} ${selector}`] = handler;
    return $;
  };
  const $ = new Proxy(function () {}, {
    get: (target, name) => (name === 'on' ? on : $),
    apply: (target, self, [element]) => (element?.data ? { data: (name) => element.data[name] } : $),
  });
  const window = {};
  const Schedule = vm.runInNewContext(`${script}\nSchedule`, { $, window });
  // Phones have no selection of several slots
  new Schedule({ disableSelectable: '1' }, []).initReservable();

  // For a delegated handler, currentTarget is the element that the selector matches
  handlers['click .reservable']({ target, currentTarget: button });
  return window.location;
}

const expected = `${button.data.href}&sd=${button.data.start}&ed=${button.data.end}`;

test('a click on the button opens the reservation page', () => {
  assert.equal(click(button), expected);
});

test('a click on the icon in the button opens the same page', () => {
  assert.equal(click(icon), expected);
});
