const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../Web/scripts/calendar.js'), 'utf8');
const dateHelperScript = fs.readFileSync(path.join(__dirname, '../../Web/scripts/date-helper.js'), 'utf8');

/** Clicks a link of the subscription and returns the URLs that are requested. */
function click(link, filter) {
  const handlers = {};
  // Stands in for jQuery: every call and every property is this object again.
  // It keeps the handlers of on('click', link, handler).
  const on = (type, selector, handler) => {
    if (handler) handlers[selector] = handler;
    return $;
  };
  const $ = new Proxy(function () {}, { get: (target, name) => (name === 'on' ? on : $), apply: () => $ });
  const requests = [];
  const context = {
    $,
    document: { getElementById: () => ({}), documentElement: { lang: 'en' } },
    FullCalendar: {
      Calendar: class {
        render() {}
      },
    },
    PerformAsyncAction(element, getUrl, indicator, onSuccess) {
      requests.push(getUrl());
      onSuccess();
    },
    ajaxGet: (url) => requests.push(url),
  };
  const Calendar = vm.runInNewContext(`${dateHelperScript}\n${script}\nCalendar`, context);
  new Calendar({
    eventsData: filter,
    getSubscriptionUrl: 'my-calendar.php?dr=subscription',
    subscriptionEnableUrl: 'enable',
    subscriptionDisableUrl: 'disable',
  }).init();

  handlers[link].call({}, { preventDefault() {} });
  return requests;
}

const filters = {
  'a resource': [{ sid: '3', rid: '1', gid: '' }, '&rid=1&sid=3&gid='],
  'a schedule': [{ sid: '3', rid: '', gid: '' }, '&rid=&sid=3&gid='],
  'no filter': [{ sid: '', rid: '', gid: '' }, '&rid=&sid=&gid='],
};

for (const [name, [filter, query]] of Object.entries(filters)) {
  test(`turning the subscription on or off keeps the selection: ${name}`, () => {
    const reload = 'my-calendar.php?dr=subscription' + query;

    assert.deepEqual(click('#turnOnSubscription', filter), ['enable', reload]);
    assert.deepEqual(click('#turnOffSubscription', filter), ['disable', reload]);
  });
}
