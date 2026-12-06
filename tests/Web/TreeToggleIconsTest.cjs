const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../Web/scripts/phpscheduleit.js'), 'utf8');

function createElement(tagName) {
  return {
    tagName: tagName.toUpperCase(),
    className: '',
    attributes: {},
    setAttribute(name, value) {
      this.attributes[name] = String(value);
    },
  };
}

function loadTreeToggleIcons(dir) {
  const document = {
    documentElement: { dir },
    // Still loading: the script then only registers its page set-up instead of running it.
    readyState: 'loading',
    addEventListener() {},
    createElement,
  };
  const context = { document, window: {} };
  return vm.runInNewContext(`${script}\ntreeToggleIcons`, context);
}

test('tree toggle icons are decorative Bootstrap Icons', () => {
  const icons = loadTreeToggleIcons('ltr')();

  for (const icon of [icons.openedIcon, icons.closedIcon]) {
    assert.equal(icon.tagName, 'I');
    assert.match(icon.className, /^bi bi-/);
    assert.equal(icon.attributes['aria-hidden'], 'true');
  }
  assert.equal(icons.openedIcon.className, 'bi bi-caret-down-fill');
  assert.equal(icons.closedIcon.className, 'bi bi-caret-right-fill');
});

test('a closed group points the way the text reads on right-to-left pages', () => {
  const icons = loadTreeToggleIcons('rtl')();

  assert.equal(icons.openedIcon.className, 'bi bi-caret-down-fill');
  assert.equal(icons.closedIcon.className, 'bi bi-caret-left-fill');
});

test('each call returns new elements, so pages do not share them', () => {
  const treeToggleIcons = loadTreeToggleIcons('ltr');

  assert.notEqual(treeToggleIcons().openedIcon, treeToggleIcons().openedIcon);
});
