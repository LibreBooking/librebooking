const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../Web/scripts/datatable-responsive.js'), 'utf8');
const listeners = [];
const DataTable = { tables: () => ({ on: (...args) => listeners.push(args) }) };
const { dataTableRowOf, layOutResponsiveDetails } = vm.runInNewContext(
  `${script}\n({ dataTableRowOf, layOutResponsiveDetails })`,
  { DataTable }
);

function createElement(classNames = [], children = {}) {
  const classes = new Set(classNames);
  return {
    classes,
    classList: { add: (...names) => names.forEach((name) => classes.add(name)), contains: (name) => classes.has(name) },
    querySelector: (selector) => children[selector.replace(':scope > ', '')] ?? null,
  };
}

function createItem(classNames) {
  const title = createElement(['dtr-title']);
  const data = createElement(['dtr-data']);
  const item = createElement(classNames, { '.dtr-title': title, '.dtr-data': data });
  return { item, title, data };
}

function createRow(classNames, previousElementSibling = null) {
  return {
    classList: { contains: (name) => classNames.includes(name) },
    previousElementSibling,
  };
}

function elementIn(row) {
  return { closest: (selector) => (selector === 'tr' ? row : null) };
}

test('an element in a record row returns that row', () => {
  const row = createRow([]);

  assert.equal(dataTableRowOf(elementIn(row)), row);
});

test('an element in a Responsive child row returns the record row before it', () => {
  const row = createRow([]);
  const childRow = createRow(['child'], row);

  assert.equal(dataTableRowOf(elementIn(childRow)), row);
});

test('an element outside a row returns null', () => {
  assert.equal(dataTableRowOf(elementIn(null)), null);
});

test('child rows are laid out each time Responsive shows them', () => {
  const list = createElement();
  list.children = [createItem([]).item];
  const table = { querySelectorAll: () => [list] };
  const api = { table: () => ({ node: () => table }) };

  assert.equal(listeners.length, 1);
  const [type, handler] = listeners[0];
  assert.equal(type, 'responsive-display');
  handler({}, api);

  assert.ok(list.classes.has('w-100'));
});

test('a hidden column shows its label beside its value', () => {
  const { item, title, data } = createItem([]);
  const list = createElement();
  list.children = [item];

  layOutResponsiveDetails(list);

  assert.ok(list.classes.has('w-100'));
  assert.ok(item.classes.has('d-flex'));
  assert.ok(title.classes.has('col-sm-4'));
  assert.ok(!title.classes.has('d-none'));
  assert.ok(data.classes.has('col-sm'));
});

test('a column with dtr-no-title hides its label and spans the row', () => {
  const { item, title, data } = createItem(['dtr-no-title']);
  const list = createElement();
  list.children = [item];

  layOutResponsiveDetails(list);

  assert.ok(title.classes.has('d-none'));
  assert.ok(data.classes.has('col-12'));
  assert.ok(!data.classes.has('col-sm'));
});
