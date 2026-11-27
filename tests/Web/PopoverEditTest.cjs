const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../Web/scripts/popover-edit.js'), 'utf8');
const elements = {};
const documentListeners = [];
const document = {
  addEventListener(type, listener, capture) {
    documentListeners.push({ type, listener, capture });
  },
  getElementById(id) {
    return elements[id] || null;
  },
  createElement(tagName) {
    if (tagName === 'textarea') {
      // Mimics the browser: assigning innerHTML decodes entities into value
      return {
        set innerHTML(html) {
          this.value = String(html)
            .replace(/&lt;/g, '<')
            .replace(/&gt;/g, '>')
            .replace(/&quot;/g, '"')
            .replace(/&#0?39;/g, "'")
            .replace(/&amp;/g, '&');
        },
      };
    }
    return {
      set textContent(value) {
        this.innerHTML = String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
      },
    };
  },
};
const window = {};
const context = { document, window };
const Editor = vm.runInNewContext(`${script}\nBootstrapPopoverEditor`, context);

test('popover buttons use escaped translated labels', () => {
  const editor = Object.create(Editor.prototype);
  editor.fieldId = 'field';
  editor.fieldType = 'text';
  editor.messages = { accept: "Save <'now'>", cancel: 'Abbrechen & close' };

  const html = editor.getPopoverContent();
  assert.match(html, /Save &lt;&#39;now&#39;&gt;/);
  assert.match(html, /Abbrechen &amp; close/);
  assert.doesNotMatch(html, />Aceptar<|>Cancelar</);
});

test('only text fields get a clear button with an escaped translated label', () => {
  const editor = Object.create(Editor.prototype);
  editor.messages = { clear: "Vider l'entrée" };

  editor.fieldType = 'text';
  const textHtml = editor.getInputHtml('field_edit_input');
  // A native button: focusable, and activated with Enter or Space
  assert.match(textHtml, /<button type='button' class='searchclear bi bi-x-circle-fill popover-clear'/);
  assert.doesNotMatch(textHtml, /role='button'/);
  assert.match(textHtml, /aria-label='Vider l&#39;entrée'/);

  editor.fieldType = 'number';
  editor.step = '1';
  assert.doesNotMatch(editor.getInputHtml('field_edit_input'), /popover-clear/);
});

function fakeEditor(tip = null) {
  const editor = Object.create(Editor.prototype);
  editor.popoverInstance = {
    tip,
    show() {
      editor.shown = true;
    },
    hide() {
      editor.shown = false;
    },
  };
  return editor;
}

test('opening an editor closes the one already open', () => {
  const first = fakeEditor();
  const second = fakeEditor();

  first.showPopover();
  assert.equal(Editor.openEditor, first);

  second.showPopover();
  assert.equal(first.shown, false);
  assert.equal(first.isPopoverOpen, false);
  assert.equal(second.shown, true);
  assert.equal(Editor.openEditor, second);

  // The late hidden event of the first editor must not clear the second
  first.onPopoverHidden();
  assert.equal(Editor.openEditor, second);

  second.closePopover();
  assert.equal(Editor.openEditor, null);
});

test('popover elements are looked up in the editor own popover only', () => {
  const ownElement = {};
  const tip = {
    querySelector(selector) {
      return selector === '.popover-save' ? ownElement : null;
    },
  };

  assert.equal(fakeEditor(tip).getPopoverElement('.popover-save'), ownElement);
  assert.equal(fakeEditor(null).getPopoverElement('.popover-save'), null);
});

test('numeric errors use the translated message appropriate to the field', async () => {
  const editor = Object.create(Editor.prototype);
  editor.input = { value: '-1' };
  editor.fieldType = 'number';
  editor.min = 0;
  editor.messages = { invalidInteger: 'Whole number', invalidNumber: 'Number' };
  editor.showError = (message) => {
    editor.error = message;
  };

  editor.step = '1';
  await editor.submit();
  assert.equal(editor.error, 'Whole number');

  editor.step = 'any';
  await editor.submit();
  assert.equal(editor.error, 'Number');
});

test('a fractional step accepts decimals, a whole step only integers', async () => {
  const editor = Object.create(Editor.prototype);
  editor.fieldType = 'number';
  editor.fieldValue = '1.5';
  editor.input = { value: '1.5' };
  editor.messages = { invalidInteger: 'Whole number', invalidNumber: 'Number' };
  editor.showError = (message) => {
    editor.error = message;
  };
  editor.closePopover = () => {};

  // Valid and unchanged: closes without an error
  editor.step = '0.5';
  await editor.submit();
  assert.equal(editor.error, undefined);

  editor.step = '2';
  await editor.submit();
  assert.equal(editor.error, 'Whole number');
});

test('a fractional step limits the decimal places, any does not', async () => {
  const editor = Object.create(Editor.prototype);
  editor.fieldType = 'number';
  editor.messages = { invalidInteger: 'Whole number', invalidNumber: 'Number' };
  editor.showError = (message) => {
    editor.error = message;
  };
  editor.closePopover = () => {};

  // Unchanged values, so a valid one closes without saving
  const errorFor = async (step, value) => {
    editor.error = undefined;
    editor.step = step;
    editor.fieldValue = value;
    editor.input = { value };
    await editor.submit();
    return editor.error;
  };

  // The server would round 1.239 to 1.24 while the page showed 1.239
  assert.equal(await errorFor('0.01', '1.239'), 'Number');
  assert.equal(await errorFor('0.01', '1.25'), undefined);
  // 1.15 * 100 is 114.99999999999999 as a Number: a check that multiplies needs
  // a tolerance for that, and the tolerance would let these through
  assert.equal(await errorFor('0.01', '1.15'), undefined);
  assert.equal(await errorFor('0.01', '0.000000001'), 'Number');
  assert.equal(await errorFor('0.01', '5.000000001'), 'Number');
  // A number input can report an exponent
  assert.equal(await errorFor('0.01', '1e-9'), 'Number');
  assert.equal(await errorFor('0.01', '1.5e1'), undefined);
  assert.equal(await errorFor('0.01', '150e-2'), undefined);
  // Trailing zeros are not decimal places
  assert.equal(await errorFor('0.01', '1.500'), undefined);
  assert.equal(await errorFor('0.01', '0.000'), undefined);
  assert.equal(await errorFor('0.01', '.5'), undefined);
  assert.equal(await errorFor('0.1', '1.25'), 'Number');
  assert.equal(await errorFor('0.01', '99999.99'), undefined);
  assert.equal(await errorFor('0.01', '-0.5'), undefined);
  assert.equal(await errorFor('0.01', '7'), undefined);
  assert.equal(await errorFor('any', '1.239'), undefined);
});

test('text that is not a number is rejected, not saved as an empty value', async () => {
  const editor = Object.create(Editor.prototype);
  editor.fieldType = 'number';
  editor.fieldValue = '5.00';
  editor.messages = { invalidInteger: 'Whole number', invalidNumber: 'Number' };
  editor.showError = (message) => {
    editor.error = message;
  };
  const sent = [];
  editor.sendAjax = async (value) => {
    sent.push(value);
    return {};
  };

  // As a browser reports "1e" in a number input: no value, and badInput set
  editor.input = { value: '', validity: { badInput: true } };

  editor.step = '0.01';
  await editor.submit();
  assert.equal(editor.error, 'Number');

  editor.step = '1';
  await editor.submit();
  assert.equal(editor.error, 'Whole number');

  assert.deepEqual(sent, []);
});

test('a field id with selector or quote characters cannot break the popover', () => {
  const editor = Object.create(Editor.prototype);
  editor.fieldId = "attr.1[2]'x";
  editor.fieldType = 'text';
  editor.messages = {};

  const html = editor.getPopoverContent();
  assert.match(html, /id='attr\.1\[2\]&#39;x_edit_input'/);
  assert.match(html, /id='attr\.1\[2\]&#39;x_edit_input_error'/);
  // Elements are found by class, never by an id selector built from the field id
  assert.match(html, /class='[^']*popover-edit-input'/);
  assert.match(html, /class='[^']*popover-edit-error'/);
  assert.match(html, /class='[^']*popover-edit-loading'/);
});

test('saving shows the shared toast from the global footer', () => {
  const shown = [];
  window.showToastById = (id) => shown.push(id);

  Object.create(Editor.prototype).showSuccessToast();
  assert.deepEqual(shown, ['inlineEditSavedToast']);

  delete window.showToastById;
  assert.doesNotThrow(() => Object.create(Editor.prototype).showSuccessToast());
});

test('typed inputs disable browser autocomplete', () => {
  const editor = Object.create(Editor.prototype);
  editor.messages = {};
  editor.step = '1';

  for (const fieldType of ['text', 'number', 'textarea']) {
    editor.fieldType = fieldType;
    assert.match(editor.getInputHtml('field_edit_input'), /autocomplete='off'/, fieldType);
  }
});

class TestEditor extends Editor {
  init() {}
}

test('stored values are decoded once for the editor', () => {
  const richText = new TestEditor({ fieldType: 'richtext', fieldValue: '&lt;p&gt;Tom &amp;amp; Jerry&lt;/p&gt;' });
  assert.equal(richText.fieldValue, '<p>Tom &amp; Jerry</p>');

  const text = new TestEditor({ fieldType: 'text', fieldValue: 'Ana &lt;ana@example.com&gt;' });
  assert.equal(text.fieldValue, 'Ana <ana@example.com>');

  assert.equal(new TestEditor({ fieldType: 'richtext', fieldValue: null }).fieldValue, null);
  assert.equal(new TestEditor({ fieldType: 'number', fieldValue: 5 }).fieldValue, 5);
});

function autocompleteEditor({ fieldType = 'text', menuVisible = false } = {}) {
  const calls = { autocomplete: [], tipListeners: [] };
  const $input = {
    userAutoComplete(url, callback) {
      calls.url = url;
      calls.select = callback;
    },
    autocomplete(...args) {
      calls.autocomplete.push(args);
      return { is: (selector) => selector === ':visible' && menuVisible };
    },
  };
  window.jQuery = () => $input;

  const editor = new TestEditor({ fieldType, autocompleteUrl: 'autocomplete.php?type=user' });
  editor.input = { value: '' };
  editor.clearError = () => {};
  editor.popoverInstance = {
    tip: {
      addEventListener(type, listener, capture) {
        calls.tipListeners.push({ type, listener, capture });
      },
    },
  };
  return { editor, calls };
}

test('choosing a suggested user fills the field with name and email', () => {
  const { editor, calls } = autocompleteEditor();
  editor.setupUserAutocomplete();

  assert.equal(calls.url, 'autocomplete.php?type=user');
  assert.deepEqual(calls.autocomplete[0], ['option', 'minLength', Editor.AUTOCOMPLETE_MIN_LENGTH]);

  calls.select({ item: { data: { Name: 'Ana Pérez', Email: 'ana@example.com' } } });
  assert.equal(editor.input.value, 'Ana Pérez <ana@example.com>');

  delete window.jQuery;
});

test('an empty suggestions field lists every user on the down arrow, and says so', () => {
  const { editor, calls } = autocompleteEditor();
  editor.messages = { suggestionsHint: 'Search, or press ↓ for all users' };
  editor.setupUserAutocomplete();

  // jQuery UI searches on the down arrow when the term is long enough: with
  // no minimum, an empty field searches for '', which matches every user
  assert.equal(Editor.AUTOCOMPLETE_MIN_LENGTH, 0);
  assert.deepEqual(calls.autocomplete[0], ['option', 'minLength', 0]);
  assert.equal(editor.input.placeholder, 'Search, or press ↓ for all users');

  delete window.jQuery;
});

test('fields without suggestions get no placeholder', () => {
  const { editor } = autocompleteEditor({ fieldType: 'textarea' });
  editor.messages = { suggestionsHint: 'Search, or press ↓ for all users' };
  editor.setupUserAutocomplete();

  assert.equal(editor.input.placeholder, undefined);

  delete window.jQuery;
});

test('highlighting a suggestion leaves the typed contact in the input', () => {
  const { editor, calls } = autocompleteEditor();
  editor.input.value = 'Front desk';
  editor.setupUserAutocomplete();

  // Replaces the handler of userAutoComplete(), which writes the highlighted
  // label into the input, also when the mouse only passes over the menu
  const [, , onFocus] = calls.autocomplete.find(([, option]) => option === 'focus');
  const item = { label: 'Alex Green (alex@example.com)', value: 7 };

  // false stops jQuery UI from writing the item value, the user id
  assert.equal(onFocus({}, { item }), false);
  assert.equal(editor.input.value, 'Front desk');
  assert.equal(editor.chosenSuggestion, null);

  delete window.jQuery;
});

test('keys pressed while the suggestions menu is open are left to the menu', () => {
  const { editor, calls } = autocompleteEditor({ menuVisible: true });
  editor.setupUserAutocomplete();

  const [{ type, listener, capture }] = calls.tipListeners;
  assert.equal(type, 'keydown');
  assert.equal(capture, true);

  listener();
  assert.equal(editor.autocompleteMenuOpen, true);

  delete window.jQuery;
});

test('user suggestions are only set up for text fields with an autocomplete URL', () => {
  const { editor, calls } = autocompleteEditor({ fieldType: 'select' });
  editor.setupUserAutocomplete();
  assert.equal(calls.url, undefined);

  editor.fieldType = 'text';
  editor.autocompleteUrl = '';
  editor.setupUserAutocomplete();
  assert.equal(calls.url, undefined);

  delete window.jQuery;
});

test('the suggestions widget is destroyed each time the popover closes', () => {
  const { editor, calls } = autocompleteEditor();
  const destroyed = () => calls.autocomplete.filter(([command]) => command === 'destroy').length;

  // jQuery UI adds a menu and a status region to <body> for every widget, and
  // Bootstrap removes the popover without jQuery: nothing else cleans them up
  editor.setupUserAutocomplete();
  assert.equal(destroyed(), 0);
  editor.onPopoverHidden();
  assert.equal(destroyed(), 1);
  assert.equal(editor.autocompleteInput, null);

  // Closing again without a widget destroys nothing
  editor.onPopoverHidden();
  assert.equal(destroyed(), 1);

  // The next opening sets up a new widget, which is destroyed in turn
  editor.input = { value: '' };
  editor.setupUserAutocomplete();
  editor.onPopoverHidden();
  assert.equal(destroyed(), 2);

  delete window.jQuery;
});

function savingAutocompleteEditor(requireSuggestion) {
  const { editor, calls } = autocompleteEditor();
  editor.requireSuggestion = requireSuggestion;
  editor.fieldValue = 'Front desk';
  editor.messages = { suggestionRequired: 'Choose a user' };
  editor.showError = (message) => {
    editor.error = message;
  };
  editor.valueDisplay = {};
  editor.showSuccessToast = () => {};
  editor.closePopover = () => {};
  editor.setBusy = () => {};
  const sent = [];
  editor.sendAjax = async (value) => {
    sent.push(value);
    return {};
  };
  editor.setupUserAutocomplete();

  const submit = async (value) => {
    editor.error = undefined;
    if (value !== undefined) {
      editor.input.value = value;
    }
    await editor.submit();
    return editor.error;
  };
  return { editor, calls, sent, submit };
}

test('with requireSuggestion, only a user chosen from the suggestions is saved', async () => {
  const { calls, sent, submit } = savingAutocompleteEditor(true);

  // Typed text is not a registered user
  assert.equal(await submit('Someone else'), 'Choose a user');
  assert.deepEqual(sent, []);

  // The stored value may stay, even though it was never a suggestion
  assert.equal(await submit('Front desk'), undefined);
  assert.deepEqual(sent, []);

  calls.select({ item: { data: { Name: 'Ana Pérez', Email: 'ana@example.com' } } });
  assert.equal(await submit(), undefined);
  assert.deepEqual(sent, ['Ana Pérez <ana@example.com>']);

  // Editing a chosen suggestion makes it free text again
  assert.equal(await submit('Ana Pérez <other@example.com>'), 'Choose a user');

  // The contact can still be cleared
  assert.equal(await submit(''), undefined);
  assert.deepEqual(sent, ['Ana Pérez <ana@example.com>', '']);

  delete window.jQuery;
});

test('without requireSuggestion, suggestions are optional and free text is saved', async () => {
  const { sent, submit } = savingAutocompleteEditor(false);

  assert.equal(await submit('Someone else'), undefined);
  assert.deepEqual(sent, ['Someone else']);

  delete window.jQuery;
});

function fakeTrigger(config) {
  return {
    dataset: { popoverEdit: JSON.stringify(config) },
    closest(selector) {
      return selector === '[data-popover-edit]' ? this : null;
    },
  };
}

function click(target) {
  const event = {
    target,
    prevented: false,
    stopped: false,
    preventDefault() {
      this.prevented = true;
    },
    stopPropagation() {
      this.stopped = true;
    },
  };
  Editor.onDocumentClick(event);
  return event;
}

test('one capturing click listener serves every editor of the page', () => {
  const listeners = documentListeners.filter((l) => l.type === 'click');
  assert.equal(listeners.length, 1);
  assert.equal(listeners[0].capture, true);
  assert.equal(listeners[0].listener, Editor.onDocumentClick);
});

test('the first click on a trigger creates its editor with the page messages', () => {
  elements.popoverEditMessages = { dataset: { accept: 'Aceptar', invalidInteger: 'Entero' } };
  elements.name_1 = {};
  const trigger = fakeTrigger({ fieldId: 'name_1', fieldType: 'text', fieldValue: 'Sala &amp; 1' });

  const shown = [];
  const originalShow = Editor.prototype.showPopover;
  Editor.prototype.showPopover = function () {
    shown.push(this);
    this.isPopoverOpen = true;
  };

  try {
    const event = click(trigger);
    assert.equal(event.prevented, true);
    assert.equal(event.stopped, true, 'row handlers around the trigger must not run');

    const editor = trigger.popoverEditor;
    assert.ok(editor);
    assert.equal(editor.triggerButton, trigger);
    assert.equal(editor.fieldValue, 'Sala & 1');
    assert.deepEqual({ ...editor.messages }, { accept: 'Aceptar', invalidInteger: 'Entero' });
    assert.deepEqual(shown, [editor]);

    // Later clicks reuse the editor and toggle it
    let closed = 0;
    editor.closePopover = () => {
      closed++;
      editor.isPopoverOpen = false;
    };
    click(trigger);
    assert.equal(trigger.popoverEditor, editor);
    assert.equal(closed, 1);
  } finally {
    Editor.prototype.showPopover = originalShow;
    Editor.openEditor = null;
    delete elements.popoverEditMessages;
    delete elements.name_1;
  }
});

test('clicking outside closes the open editor, clicking inside its popover does not', () => {
  let closed = 0;
  Editor.openEditor = {
    triggerButton: {},
    closePopover() {
      closed++;
    },
  };

  const inside = { closest: (selector) => (selector.includes('.popover') ? {} : null) };
  const outside = { closest: () => null };

  try {
    const event = click(inside);
    assert.equal(closed, 0);
    assert.equal(event.prevented, false);

    click(outside);
    assert.equal(closed, 1);

    // Targets without closest() (e.g. the document itself) are outside clicks
    assert.doesNotThrow(() => click({}));
    assert.equal(closed, 2);
  } finally {
    Editor.openEditor = null;
  }
});

test('the popover is only created when the editor first opens', () => {
  const editor = new TestEditor({ fieldId: 'f', fieldType: 'text' });
  assert.equal(editor.popoverInstance, null);

  let created = 0;
  editor.triggerButton = {};
  editor.initializePopover = function () {
    created++;
    this.popoverInstance = { show() {}, hide() {} };
  };

  editor.showPopover();
  editor.closePopover();
  editor.showPopover();
  assert.equal(created, 1);
  editor.closePopover();
});

test('HTML is escaped without creating elements', () => {
  const editor = Object.create(Editor.prototype);
  assert.equal(
    editor.escapeHtml(`<a href="x">Tom & 'Jerry'</a>`),
    '&lt;a href=&quot;x&quot;&gt;Tom &amp; &#39;Jerry&#39;&lt;/a&gt;'
  );
  assert.equal(editor.escapeHtml(null), '');
  assert.equal(editor.escapeHtml(5), '5');
});

test('the editor is wired when the popover is inserted, before it fades in', () => {
  const triggerListeners = {};
  const trigger = {
    addEventListener(type, listener) {
      triggerListeners[type] = listener;
    },
  };
  context.bootstrap = {
    Popover: class {
      constructor(element, options) {
        this.element = element;
        this.options = options;
      }
    },
  };

  try {
    const editor = new TestEditor({ fieldId: 'f', fieldType: 'text' });
    editor.triggerButton = trigger;
    let wired = 0;
    editor.onPopoverInserted = () => wired++;
    editor.initializePopover();

    assert.equal(editor.popoverInstance.options.customClass, 'popover-inline-edit-tip');
    assert.equal(typeof triggerListeners['inserted.bs.popover'], 'function');
    assert.equal(triggerListeners['shown.bs.popover'], undefined);
    triggerListeners['inserted.bs.popover']();
    assert.equal(wired, 1);
  } finally {
    delete context.bootstrap;
  }
});

function insertedEditor() {
  const listeners = [];
  const node = () => ({ addEventListener() {}, focus() {}, value: '' });
  const nodes = { input: node(), '.popover-save': node(), '.popover-cancel': node() };
  const tip = {
    addEventListener(type, listener) {
      listeners.push({ type, listener });
    },
    querySelector(selector) {
      return selector === '.popover-edit-input' ? nodes.input : nodes[selector] || null;
    },
  };
  const editor = new TestEditor({ fieldId: 'f', fieldType: 'text', fieldValue: 'Sala 1' });
  editor.popoverInstance = { tip, hide() {} };
  let focused = 0;
  editor.triggerButton = {
    focus() {
      focused++;
    },
  };
  let closed = 0;
  editor.closePopover = () => closed++;
  editor.setupUserAutocomplete = () => {};
  editor.onPopoverInserted();

  const keydown = listeners.find((l) => l.type === 'keydown').listener;
  const press = (target) => {
    const event = { key: 'Escape', target, preventDefault() {} };
    keydown(event);
  };
  return { editor, press, counts: () => ({ closed, focused }), input: nodes.input };
}

test('Escape closes the popover from any element in it and refocuses the trigger', () => {
  const { editor, press, counts, input } = insertedEditor();
  assert.equal(input.value, 'Sala 1', 'the value is set when the popover is inserted');

  const button = { closest: () => null };
  press(button);
  assert.deepEqual(counts(), { closed: 1, focused: 1 });

  editor.autocompleteMenuOpen = true;
  press(button);
  assert.deepEqual(counts(), { closed: 1, focused: 1 }, 'Escape belongs to the open suggestions menu');

  editor.autocompleteMenuOpen = false;
  press({ closest: (selector) => (selector === '.trumbowyg-modal' ? {} : null) });
  assert.deepEqual(counts(), { closed: 1, focused: 1 }, 'Escape belongs to the rich-text dialog');
});

test('stored rich text is sanitized before it is loaded into Trumbowyg', () => {
  const calls = [];
  const $input = {
    trumbowyg(...args) {
      calls.push(args);
    },
  };
  window.jQuery = () => $input;
  context.DOMPurify = { sanitize: (html) => html.replace(/ onerror="[^"]*"/g, '') };

  try {
    const editor = new TestEditor({ fieldType: 'richtext', fieldValue: '<img src="x" onerror="alert(1)">' });
    editor.input = {};
    editor.popoverInstance = { tip: null };
    editor.setupRichTextEditor();

    assert.deepEqual(calls[1], ['html', '<img src="x">']);
  } finally {
    delete window.jQuery;
    delete context.DOMPurify;
  }
});

test('every error shape the server sends is reported, success shapes are not', () => {
  const editor = new TestEditor({ fieldType: 'text' });
  editor.messages = { saveError: 'Error while saving' };

  // Errors
  assert.equal(
    editor.extractServerError('The value provided for Tipo is invalid.'),
    'The value provided for Tipo is invalid.'
  );
  assert.equal(
    editor.extractServerError({ ErrorIds: ['attributeValidator'], Messages: { attributeValidator: ['Bad value'] } }),
    'Bad value'
  );
  assert.equal(editor.extractServerError({ response: null, errors: ['Required', 'Too long'] }), 'Required\nToo long');
  assert.equal(editor.extractServerError({ success: false }), 'Error while saving');

  // Success: empty body, JSON null, ActionErrors without failures
  assert.equal(editor.extractServerError({ success: true }), '');
  assert.equal(editor.extractServerError(null), '');
  assert.equal(editor.extractServerError({ ErrorIds: [], Messages: [] }), '');
});

async function sendWithResponse(fakeResponse) {
  const editor = new TestEditor({ fieldType: 'text', submitUrl: 'x.php' });
  context.URLSearchParams = URLSearchParams;
  context.fetch = async () => fakeResponse;
  document.querySelector = () => null;
  try {
    return { editor, result: await editor.sendAjax('v') };
  } finally {
    delete context.URLSearchParams;
    delete context.fetch;
    delete document.querySelector;
  }
}

test('an HTTP error with a JSON error message shows that message', async () => {
  const { editor, result } = await sendWithResponse({
    ok: false,
    status: 400,
    text: async () => '"Value is required"',
  });
  assert.equal(editor.extractServerError(result), 'Value is required');
});

test('an HTTP error without a JSON error is a connection error', async () => {
  for (const text of ['<h1>Internal Server Error</h1>', '', '{}', 'null']) {
    await assert.rejects(
      sendWithResponse({ ok: false, status: 500, text: async () => text }),
      { message: 'HTTP 500' },
      `body: ${text}`
    );
  }
});

test('the body of an HTTP error that is not JSON is logged', async () => {
  const warnings = [];
  context.console = { warn: (...args) => warnings.push(args) };
  try {
    await assert.rejects(
      sendWithResponse({ ok: false, status: 500, text: async () => '<b>Fatal error</b>: something broke' }),
      { message: 'HTTP 500' }
    );
  } finally {
    delete context.console;
  }

  assert.equal(warnings.length, 1);
  assert.equal(warnings[0][1], '<b>Fatal error</b>: something broke');
});

test('a response that is not JSON is a failed save', async () => {
  const editor = new TestEditor({ fieldType: 'text', submitUrl: 'x.php' });
  context.URLSearchParams = URLSearchParams;
  context.fetch = async () => ({ ok: true, text: async () => '<br><b>Warning</b>: something broke' });
  document.querySelector = () => null;

  try {
    const response = await editor.sendAjax('v');
    assert.equal(response.success, false);
    assert.notEqual(editor.extractServerError(response), '');
  } finally {
    delete context.URLSearchParams;
    delete context.fetch;
    delete document.querySelector;
  }
});

test('the value is sent URL-encoded, so multi-line values keep their line breaks', async () => {
  const editor = new TestEditor({
    fieldType: 'textarea',
    submitUrl: 'x.php',
    primaryKey: 7,
    parameterName: 'psiattribute4',
  });
  const requests = [];
  context.URLSearchParams = URLSearchParams;
  context.fetch = async (url, init) => {
    requests.push({ url, init });
    return { ok: true, text: async () => '' };
  };
  document.querySelector = (selector) => (selector === 'input[name="CSRF_TOKEN"]' ? { value: 'token' } : null);

  try {
    await editor.sendAjax('first\nsecond');
  } finally {
    delete context.URLSearchParams;
    delete context.fetch;
    delete document.querySelector;
  }

  // A multipart FormData body would send the line break as CRLF
  assert.equal(requests[0].url, 'x.php');
  assert.equal(requests[0].init.method, 'POST');
  assert.equal(String(requests[0].init.body), 'pk=7&name=psiattribute4&value=first%0Asecond&CSRF_TOKEN=token');
});

test('the input is focused without scrolling to the not yet positioned popover', () => {
  const focusCalls = [];
  const input = {
    addEventListener() {},
    focus(options) {
      focusCalls.push(options);
    },
  };
  const tip = {
    addEventListener() {},
    querySelector: (selector) => (selector === '.popover-edit-input' ? input : null),
  };
  const editor = new TestEditor({ fieldId: 'f', fieldType: 'text', fieldValue: '' });
  editor.popoverInstance = { tip };
  editor.setupUserAutocomplete = () => {};
  editor.onPopoverInserted();

  assert.equal(focusCalls.length, 1);
  assert.equal(focusCalls[0]?.preventScroll, true);
});

test('the rich text margin is on a wrapper, outside the box Trumbowyg builds around the textarea', () => {
  const editor = new TestEditor({ fieldType: 'richtext' });
  const html = editor.getInputHtml('f_edit_input');
  assert.match(html, /^<div class='mb-2'><textarea [^>]*id='f_edit_input'><\/textarea><\/div>$/);
  assert.doesNotMatch(html, /<textarea[^>]*mb-2/);
});

test('rich text editors focus the Trumbowyg editing area when they open', () => {
  const focused = [];
  const node = (name) => ({
    addEventListener() {},
    focus(options) {
      focused.push({ name, options });
    },
  });
  const nodes = { '.popover-edit-input': node('textarea'), '.trumbowyg-editor': node('trumbowyg') };
  const tip = { addEventListener() {}, querySelector: (selector) => nodes[selector] || null };
  const editor = new TestEditor({ fieldId: 'f', fieldType: 'richtext', fieldValue: '' });
  editor.popoverInstance = { tip };
  editor.setupRichTextEditor = () => {};
  editor.setupUserAutocomplete = () => {};
  context.DOMPurify = { sanitize: (html) => html };
  try {
    editor.onPopoverInserted();
  } finally {
    delete context.DOMPurify;
  }

  assert.deepEqual(
    focused.map((f) => [f.name, f.options?.preventScroll]),
    [['trumbowyg', true]]
  );
});

test('without DOMPurify, HTML is never passed on unsanitized', () => {
  const editor = new TestEditor({ fieldType: 'richtext' });
  assert.equal(editor.sanitizeHtml('<img src=x onerror="alert(1)">'), '');
});

test('without DOMPurify, rich text cannot be edited, so the stored value is never cleared', async () => {
  const focused = [];
  const node = (name, extra = {}) => ({
    addEventListener() {},
    focus() {
      focused.push(name);
    },
    ...extra,
  });
  const errorDiv = { textContent: '', classList: { remove() {}, add() {} } };
  const nodes = {
    '.popover-edit-input': node('textarea', { value: '', disabled: false }),
    '.popover-save': node('save', { disabled: false }),
    '.popover-cancel': node('cancel'),
    '.popover-edit-error': errorDiv,
  };
  const tip = { addEventListener() {}, querySelector: (selector) => nodes[selector] || null };
  const editor = new TestEditor({
    fieldId: 'f',
    fieldType: 'richtext',
    fieldValue: '<p>Stored notes</p>',
    messages: { richTextUnavailable: 'Editor unavailable' },
  });
  editor.popoverInstance = { tip };
  let trumbowyg = 0;
  editor.setupRichTextEditor = () => trumbowyg++;
  editor.setupUserAutocomplete = () => {};
  let sent = 0;
  editor.sendAjax = async () => {
    sent++;
    return {};
  };

  editor.onPopoverInserted();

  assert.equal(trumbowyg, 0);
  assert.equal(nodes['.popover-edit-input'].value, '');
  assert.equal(nodes['.popover-edit-input'].disabled, true);
  assert.equal(nodes['.popover-save'].disabled, true);
  assert.equal(errorDiv.textContent, 'Editor unavailable');
  assert.deepEqual(focused, ['cancel']);

  await editor.submit();
  assert.equal(sent, 0);
});

function savingEditor() {
  const saveBtn = { disabled: false };
  const loading = { classList: { add() {}, remove() {} } };
  const tip = {
    querySelector(selector) {
      if (selector === '.popover-save') return saveBtn;
      if (selector === '.popover-edit-loading') return loading;
      return null;
    },
  };
  const editor = new TestEditor({ fieldId: 'f', fieldType: 'text', fieldValue: 'Sala 1' });
  editor.popoverInstance = { tip, show() {}, hide() {} };
  editor.isPopoverOpen = true;
  editor.input = { value: 'Sala 2', disabled: false };
  editor.valueDisplay = {};
  editor.showSuccessToast = () => {};
  const requests = [];
  editor.sendAjax = (value) =>
    new Promise((resolve) => {
      requests.push({ value, resolve });
    });
  return { editor, saveBtn, requests };
}

test('a save in flight locks the editor and ignores further submissions', async () => {
  const { editor, saveBtn, requests } = savingEditor();

  const first = editor.submit();
  await editor.submit();
  editor.input.value = 'Sala 3';
  await editor.submit();

  assert.equal(requests.length, 1);
  assert.equal(requests[0].value, 'Sala 2');
  assert.equal(editor.input.disabled, true);
  assert.equal(saveBtn.disabled, true);

  requests[0].resolve({});
  await first;

  assert.equal(editor.fieldValue, 'Sala 2');
  assert.equal(editor.saving, false);
  assert.equal(editor.input.disabled, false);
  assert.equal(saveBtn.disabled, false);
});

test('reopening during a save shows the value being saved, still locked', async () => {
  const { editor, requests } = savingEditor();
  const pending = editor.submit();

  // Closed and reopened while the request is in flight
  editor.input = null;
  editor.onPopoverHidden();
  const input = { addEventListener() {}, focus() {}, value: '', disabled: false };
  editor.popoverInstance.tip = {
    addEventListener() {},
    querySelector: (selector) => (selector === '.popover-edit-input' ? input : null),
  };
  editor.setupUserAutocomplete = () => {};
  editor.onPopoverInserted();

  assert.equal(input.value, 'Sala 2');
  assert.equal(input.disabled, true);

  requests[0].resolve({});
  await pending;
  assert.equal(input.disabled, false);
});

test('a save that fails while the popover is closed reopens it with the error', async () => {
  const { editor, requests } = savingEditor();
  editor.messages = { saveError: 'Not saved' };
  const pending = editor.submit();

  editor.input = null;
  editor.onPopoverHidden();
  let reopened = 0;
  editor.showPopover = () => {
    reopened++;
  };

  requests[0].resolve({ success: false });
  await pending;

  assert.equal(reopened, 1);
  assert.equal(editor.pendingError, 'Not saved');
  assert.equal(editor.fieldValue, 'Sala 1');
  assert.equal(editor.getEditValue(), 'Sala 2');

  // Cancelling afterwards discards the rejected value
  editor.onPopoverHidden();
  assert.equal(editor.getEditValue(), 'Sala 1');
});

test('static options are decoded once, like the stored value', () => {
  const editor = new TestEditor({
    fieldType: 'select',
    fieldValue: 'R&amp;D',
    options: [
      { value: '', text: '' },
      { value: 'R&amp;D', text: 'R&amp;D' },
      { value: 'A &amp;amp; B', text: 'A &amp;amp; B' },
    ],
  });

  assert.equal(editor.fieldValue, 'R&D');
  assert.deepEqual(
    editor.options.map((o) => o.value),
    ['', 'R&D', 'A &amp; B']
  );
  assert.ok(editor.options.some((o) => o.value === editor.fieldValue));

  // Escaped once more when rendered, so the browser shows and submits the plain value
  const html = editor.getInputHtml('f_edit_input');
  assert.match(html, /<option value='R&amp;D'>R&amp;D<\/option>/);
  assert.match(html, /<option value='A &amp;amp; B'>A &amp;amp; B<\/option>/);
});

test('every input type is named by the field label for screen readers', () => {
  const editor = new TestEditor({
    fieldType: 'text',
    label: 'Nom d&#039;usage <A&amp;B>',
    options: [{ value: '1', text: 'Oui' }],
  });
  assert.equal(editor.label, "Nom d'usage <A&B>");

  for (const fieldType of ['text', 'number', 'select', 'checkbox', 'textarea', 'richtext']) {
    editor.fieldType = fieldType;
    const html = editor.getInputHtml('f_edit_input');
    assert.match(
      html,
      /id='f_edit_input' aria-label='Nom d&#39;usage &lt;A&amp;B&gt;'/,
      `${fieldType} input has no accessible name`
    );
  }

  const unlabelled = new TestEditor({ fieldType: 'text' });
  assert.match(unlabelled.getInputHtml('f_edit_input'), /id='f_edit_input'>/);
});

test('the Trumbowyg editing area gets the field label and a textbox role', () => {
  const attributes = {};
  const editingArea = {
    setAttribute(name, value) {
      attributes[name] = value;
    },
  };
  const editor = new TestEditor({ fieldId: 'f', fieldType: 'richtext', label: 'Description' });
  editor.input = {};
  editor.popoverInstance = {
    tip: {
      querySelector: (selector) => (selector === '.trumbowyg-editor' ? editingArea : null),
      style: { setProperty() {} },
    },
    update() {},
  };
  const $input = { trumbowyg() {} };
  window.jQuery = () => $input;
  context.DOMPurify = { sanitize: (html) => html };

  try {
    editor.setupRichTextEditor();
    assert.deepEqual(attributes, { role: 'textbox', 'aria-multiline': 'true', 'aria-label': 'Description' });
  } finally {
    delete window.jQuery;
    delete context.DOMPurify;
  }
});

test('saving is blocked while the select options are still loading', async () => {
  const saveBtn = { disabled: false };
  const select = { disabled: false, value: '', innerHTML: '' };
  const editor = new TestEditor({ fieldId: 'f', fieldType: 'select', fieldValue: '3', optionsUrl: 'options.php' });
  editor.input = select;
  editor.popoverInstance = { tip: { querySelector: (selector) => (selector === '.popover-save' ? saveBtn : null) } };
  let sent = 0;
  editor.sendAjax = async () => {
    sent++;
    return {};
  };

  let answer;
  context.fetch = () =>
    new Promise((resolve) => {
      answer = resolve;
    });
  try {
    const loading = editor.loadRemoteOptions();
    assert.equal(select.disabled, true);
    assert.equal(saveBtn.disabled, true);

    // The empty select must not be saved over the current value
    await editor.submit();
    assert.equal(sent, 0);

    answer({ ok: true, json: async () => [{ value: '3', text: 'Sala 3' }] });
    await loading;
    assert.equal(select.disabled, false);
    assert.equal(saveBtn.disabled, false);
    assert.equal(select.value, '3');
  } finally {
    delete context.fetch;
  }
});

test('loading the select options keeps a pending value', async () => {
  const select = { disabled: false, value: '', innerHTML: '' };
  const editor = new TestEditor({ fieldId: 'f', fieldType: 'select', fieldValue: '3', optionsUrl: 'options.php' });
  editor.input = select;
  editor.popoverInstance = { tip: { querySelector: () => null } };
  // Reopened after a failed save of '5'
  editor.pendingValue = '5';

  context.fetch = async () => ({
    ok: true,
    json: async () => [
      { value: '3', text: 'Sala 3' },
      { value: '5', text: 'Sala 5' },
    ],
  });
  try {
    await editor.loadRemoteOptions();
    assert.equal(select.value, '5');
  } finally {
    delete context.fetch;
  }
});

test('a select whose options fail to load stays locked and reports the error', async () => {
  const failures = [
    async () => ({ ok: false, status: 500, json: async () => [{ value: '9', text: 'Not an option list' }] }),
    async () => {
      throw new Error('offline');
    },
    async () => ({ ok: true, json: async () => ({ error: 'not a list' }) }),
  ];

  for (const failure of failures) {
    const saveBtn = { disabled: false };
    const focused = [];
    const cancelBtn = { focus: (options) => focused.push(options) };
    const select = { disabled: false, value: '', innerHTML: '' };
    const editor = new TestEditor({
      fieldId: 'f',
      fieldType: 'select',
      fieldValue: '3',
      optionsUrl: 'options.php',
      messages: { connectionError: 'Connection error' },
    });
    editor.input = select;
    const nodes = { '.popover-save': saveBtn, '.popover-cancel': cancelBtn };
    editor.popoverInstance = { tip: { querySelector: (selector) => nodes[selector] || null } };
    const errors = [];
    editor.showError = (message) => errors.push(message);
    let sent = 0;
    editor.sendAjax = async () => {
      sent++;
      return {};
    };

    context.fetch = failure;
    try {
      await editor.loadRemoteOptions();
    } finally {
      delete context.fetch;
    }

    assert.equal(select.disabled, true);
    assert.equal(saveBtn.disabled, true);
    assert.deepEqual(errors, ['Connection error']);
    // The stored value is still what the select shows
    assert.equal(select.value, '3');
    assert.match(select.innerHTML, /^<option value='3'>3<\/option>$/);
    assert.equal(focused[0]?.preventScroll, true, 'Cancel takes focus so Escape still closes the popover');

    await editor.submit();
    assert.equal(sent, 0);
  }
});

test('opening during the fade-out waits for hidden, or Bootstrap removes the new popover', () => {
  const editor = fakeEditor();
  let shows = 0;
  editor.popoverInstance.show = () => shows++;

  editor.showPopover();
  editor.closePopover();
  editor.showPopover();
  assert.equal(shows, 1);
  assert.equal(editor.isPopoverOpen, true);
  assert.equal(Editor.openEditor, editor);

  editor.onPopoverHidden();
  assert.equal(shows, 2);
  assert.equal(editor.isPopoverOpen, true);
  assert.equal(Editor.openEditor, editor);

  editor.closePopover();
  editor.onPopoverHidden();
});

test('closing again during the fade-out cancels the requested reopen', () => {
  const editor = fakeEditor();
  let shows = 0;
  editor.popoverInstance.show = () => shows++;

  editor.showPopover();
  editor.closePopover();
  editor.showPopover();
  editor.closePopover();
  editor.onPopoverHidden();

  assert.equal(shows, 1);
  assert.equal(editor.isPopoverOpen, false);
  assert.equal(Editor.openEditor, null);
});

test('a save that fails during the fade-out reopens afterwards with the rejected value', async () => {
  const { editor, requests } = savingEditor();
  editor.messages = { saveError: 'Not saved' };
  let shows = 0;
  editor.popoverInstance.show = () => shows++;
  const pending = editor.submit();

  // Cancel: the popover fades out while the request is in flight
  editor.closePopover();
  requests[0].resolve({ success: false });
  await pending;
  assert.equal(shows, 0);

  editor.onPopoverHidden();
  assert.equal(shows, 1);
  assert.equal(editor.pendingError, 'Not saved');
  assert.equal(editor.getEditValue(), 'Sala 2');
});

test('the rich text editor is destroyed when the popover closes', () => {
  const editor = fakeEditor();
  const calls = [];
  editor.richTextInput = { trumbowyg: (command) => calls.push(command) };

  editor.onPopoverHidden();

  assert.deepEqual(calls, ['destroy']);
  assert.equal(editor.richTextInput, null);
});

test('save errors are announced to screen readers', () => {
  const editor = Object.create(Editor.prototype);
  editor.fieldId = 'field';
  editor.fieldType = 'text';
  editor.messages = {};

  // The alert itself is never hidden, only the error box inside it: changes in
  // an alert with display: none are not announced
  assert.match(
    editor.getPopoverContent(),
    /<div role='alert'><div id='field_edit_input_error' class='[^']*\bd-none\b[^']*'><\/div><\/div>/
  );
});

test('a save that fails while a reopen is waiting for the fade-out shows its error afterwards', async () => {
  const { editor, requests } = savingEditor();
  editor.messages = { saveError: 'Not saved' };
  const fadingInput = editor.input;
  const shown = [];
  editor.showError = (message) => shown.push(message);
  const pending = editor.submit();

  // Cancel, then the trigger again: the old popover is still fading out
  editor.closePopover();
  editor.showPopover();
  requests[0].resolve({ success: false });
  await pending;

  // Not written to the popover that is about to be removed
  assert.equal(editor.input, fadingInput);
  assert.deepEqual(shown, []);
  assert.equal(editor.pendingError, 'Not saved');

  editor.onPopoverHidden();
  assert.equal(editor.pendingError, 'Not saved');
  assert.equal(editor.getEditValue(), 'Sala 2');
});

test('cancelling the reopen of a failed save discards its error with its value', async () => {
  const { editor, requests } = savingEditor();
  editor.messages = { saveError: 'Not saved' };
  const pending = editor.submit();

  editor.closePopover();
  requests[0].resolve({ success: false });
  await pending;
  assert.equal(editor.pendingError, 'Not saved');

  // Dismissed before the fade-out ends
  editor.closePopover();
  editor.onPopoverHidden();

  assert.equal(editor.isPopoverOpen, false);
  assert.equal(editor.pendingError, null);
  assert.equal(editor.getEditValue(), 'Sala 1');
});

test('reopening during the fade-out after a failed save discards the rejected value', async () => {
  const { editor, requests } = savingEditor();
  editor.messages = { saveError: 'Not saved' };
  editor.showError = () => {};
  const pending = editor.submit();
  requests[0].resolve({ success: false });
  await pending;
  assert.equal(editor.getEditValue(), 'Sala 2');

  // Cancel, then the trigger again before the fade-out ends: as after a slow reopen
  editor.closePopover();
  editor.showPopover();
  editor.onPopoverHidden();

  assert.equal(editor.isPopoverOpen, true);
  assert.equal(editor.getEditValue(), 'Sala 1');
});

function selectEditor(fieldValue, selectedIndex) {
  const editor = new TestEditor({
    fieldId: 'f',
    fieldType: 'select',
    fieldValue,
    options: [
      { value: '0', text: 'None' },
      { value: '5', text: 'Admins' },
    ],
  });
  // As a real <select>: selectedIndex is -1 when no option has the value set
  const input = { addEventListener() {}, focus() {}, value: '', disabled: false, selectedIndex };
  editor.popoverInstance = {
    tip: { addEventListener() {}, querySelector: (selector) => (selector === '.popover-edit-input' ? input : null) },
    show() {},
    hide() {},
  };
  editor.setupUserAutocomplete = () => {};
  editor.valueDisplay = {};
  editor.showSuccessToast = () => {};
  editor.isPopoverOpen = true;
  return { editor, input };
}

test('a select whose stored value is not among its options saves nothing until an option is chosen', async () => {
  const { editor, input } = selectEditor(9, -1);
  const sent = [];
  editor.sendAjax = async (value) => {
    sent.push(value);
    return {};
  };

  // No option is preselected: Save would write a value nobody chose
  editor.onPopoverInserted();
  assert.equal(input.selectedIndex, -1);

  // Save without a choice closes the editor and sends nothing
  await editor.submit();
  assert.deepEqual(sent, []);
  assert.equal(editor.isPopoverOpen, false);

  // Choosing an option is a change from the stored value, so it is saved
  input.selectedIndex = 0;
  input.value = '0';
  await editor.submit();
  assert.deepEqual(sent, ['0']);
  assert.equal(editor.valueDisplay.textContent, 'None');
});

test('a select sends the chosen value as configured, without trimming it', async () => {
  // The server keeps a non-breaking space at the start or end of a configured
  // choice, and trim() would remove it
  const nbsp = String.fromCharCode(0xa0);
  const { editor, input } = selectEditor(`${nbsp}Blue`, 1);
  const sent = [];
  editor.sendAjax = async (value) => {
    sent.push(value);
    return {};
  };

  editor.onPopoverInserted();

  // Saving the stored choice again is no change
  input.value = `${nbsp}Blue`;
  await editor.submit();
  assert.deepEqual(sent, []);
  assert.equal(editor.isPopoverOpen, false);

  input.value = `${nbsp}Green${nbsp}`;
  await editor.submit();
  assert.deepEqual(sent, [`${nbsp}Green${nbsp}`]);
  assert.equal(editor.fieldValue, `${nbsp}Green${nbsp}`);
});

test('a select whose stored value is one of its options keeps it selected', () => {
  const { editor, input } = selectEditor(5, 1);

  editor.onPopoverInserted();

  assert.equal(input.value, 5);
  assert.equal(input.selectedIndex, 1);
});
