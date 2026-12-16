const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const scripts = ['ajax-helpers.js', 'monitor-display.js', 'resourceDisplay.js']
  .map((name) => fs.readFileSync(path.join(__dirname, '../../Web/scripts', name), 'utf8'))
  .join('\n');

const resources = [
  { id: 1, name: '<b>Lab</b>' },
  { id: 2, name: 'R&D' },
  { id: 3, name: 'Tom &amp; &lt;i&gt;Ann&#039;s&lt;/i&gt;' },
];
const expectedOptions = [
  { value: 1, text: '<b>Lab</b>' },
  { value: 2, text: 'R&D' },
  { value: 3, text: "Tom & <i>Ann's</i>" },
];

// The part of a jQuery object that the scripts use. It has no way to read a
// string of HTML, so a script that appends one fails the comparison.
function createElement() {
  return {
    handlers: {},
    children: [],
    on(type, handler) {
      this.handlers[type] = handler;
      return this;
    },
    submit(handler) {
      return this.on('submit', handler);
    },
    click(handler) {
      return this.on('click', handler);
    },
    val(value) {
      if (value === undefined) return this.value;
      this.value = value;
      return this;
    },
    text(value) {
      if (value === undefined) return this.content;
      this.content = value;
      return this;
    },
    html(value) {
      this.markup = value;
      return this;
    },
    append(child) {
      this.children.push(child);
      return this;
    },
    empty() {
      this.children = [];
      return this;
    },
    find() {
      return this.found;
    },
    first() {
      return this;
    },
    clone() {
      return this;
    },
    addClass() {
      return this;
    },
    removeClass() {
      return this;
    },
  };
}

function load() {
  const elements = {};
  const $ = (selector) => {
    if (typeof selector !== 'string') return selector;
    if (selector.startsWith('<')) return createElement();
    elements[selector] ??= createElement();
    return elements[selector];
  };
  $.each = (items, callback) => items.forEach((item, index) => callback(index, item));

  const document = {
    createElement: () => ({
      // Mimics a textarea: assigning innerHTML decodes entities into value
      set innerHTML(html) {
        this.value = String(html)
          .replace(/&lt;/g, '<')
          .replace(/&gt;/g, '>')
          .replace(/&#0?39;/g, "'")
          .replace(/&amp;/g, '&');
      },
    }),
  };
  // setDialogVisible() is defined in phpscheduleit.js
  const context = { $, document, window: {}, setInterval() {}, setDialogVisible() {} };
  vm.runInNewContext(scripts, context);
  return { context, $ };
}

const optionsOf = (select) => select.children.map((option) => ({ value: option.value, text: option.content }));

test('the monitor display shows the schedule name as text', () => {
  const { context, $ } = load();
  $('#schedules').found = createElement().text('<b>R&D</b> &amp; more');
  context.ajaxGet = (url, data, onSuccess) => onSuccess('');

  new context.MonitorDisplay({ resourcesUrl: 'r', scheduleUrl: 's' }).init();

  assert.equal($('#scheduleName').content, '<b>R&D</b> &amp; more');
  assert.equal($('#scheduleName').markup, undefined);
});

test('the monitor display lists the resources of a schedule as text', () => {
  const { context, $ } = load();
  $('#schedules').found = createElement().text('Schedule');
  $('#resources').found = createElement().val(-1).text('All');
  context.ajaxGet = (url, data, onSuccess) => onSuccess(url.startsWith('resources') ? resources : '');

  new context.MonitorDisplay({ resourcesUrl: 'resources', scheduleUrl: 's' }).init();
  $('#schedules').handlers.change.call($('#schedules'));

  assert.deepEqual(optionsOf($('#resources')), [{ value: -1, text: 'All' }, ...expectedOptions]);
});

test('the resource display lists the resources as text', () => {
  const { context, $ } = load();
  context.ajaxPost = (form, url, before, onSuccess) => onSuccess({ resources });

  new context.ResourceDisplay().init();
  $('#loginForm').handlers.submit({ preventDefault() {} });

  assert.deepEqual(optionsOf($('#resourceList')), expectedOptions);
});
