/**
 * BootstrapPopoverEditor
 *
 * Inline editing with a Bootstrap 5 popover.
 * Minimal replacement for x-editable.
 *
 * Compatible with Bootstrap 5.x
 *
 * PopoverEditControl renders each field's trigger with its configuration in
 * data-popover-edit. A single click listener for the whole page creates the
 * editor, and its popover, the first time a trigger is clicked, so pages with
 * many fields run no per-field code while loading. The translated messages are
 * shared by the page (#popoverEditMessages in globalfooter.tpl).
 */

class BootstrapPopoverEditor {
  constructor(config, triggerButton = null) {
    this.config = config;
    this.fieldId = config.fieldId;
    this.primaryKey = config.primaryKey;
    this.parameterName = config.parameterName;
    this.submitUrl = config.submitUrl;
    this.required = config.required || false;
    this.fieldType = config.fieldType || 'text';
    // Submitted values are stored entity-encoded (Server::GetForm), so decode them for the editor
    this.fieldValue =
      typeof config.fieldValue === 'string' ? this.decodeEntities(config.fieldValue) : config.fieldValue;
    // Option values and labels are stored entity-encoded too (e.g. custom attribute
    // choices): decode them like fieldValue, so the current choice is selected and
    // the server, which encodes what it receives, gets the plain value
    this.options = this.decodeOptions(config.options || []);
    this.min = config.min;
    this.max = config.max;
    this.step = config.step || '1';
    this.emptyText = config.emptyText || '';
    this.optionsUrl = config.optionsUrl || '';
    this.autocompleteUrl = config.autocompleteUrl || '';
    // With autocompleteUrl: only a suggested user may be saved, not free text
    this.requireSuggestion = config.requireSuggestion || false;
    // Text of the last suggestion chosen in this editor
    this.chosenSuggestion = null;
    // Accessible name of the input; labels may be stored entity-encoded (custom attributes)
    this.label = this.decodeEntities(config.label || '');
    this.messages = config.messages || {};

    this.popoverInstance = null;
    this.valueDisplay = null;
    this.triggerButton = triggerButton;
    this.input = null;
    this.richTextInput = null;
    // jQuery object of the input that has the suggestions widget, while open
    this.autocompleteInput = null;
    this.isPopoverOpen = false;
    // Bootstrap is fading the popover out. Showing it again before 'hidden' would
    // let the pending hide remove the new popover, so opening waits for it.
    this.isHiding = false;
    this.reopenAfterHide = false;
    this.autocompleteMenuOpen = false;
    // A save in flight: no further edits or submissions until it settles, even if
    // the popover is closed and reopened meanwhile (out-of-order responses would
    // otherwise let an older value overwrite a newer one)
    this.saving = false;
    // Value being saved, or whose save failed; shown instead of fieldValue when reopened
    this.pendingValue = null;
    // Save error to show once the popover is open again
    this.pendingError = null;

    this.init();
  }

  init() {
    // Get DOM elements
    this.valueDisplay = document.getElementById(this.fieldId);
    this.triggerButton = this.triggerButton || document.getElementById(this.fieldId + '_edit_btn');
    this.input = null; // Set once the popover has been created

    if (!this.valueDisplay || !this.triggerButton) {
      console.error(`BootstrapPopoverEditor: elements not found for ${this.fieldId}`);
    }
  }

  /**
   * Creates the Bootstrap 5 popover; called the first time the editor opens
   */
  initializePopover() {
    try {
      this.popoverInstance = new bootstrap.Popover(this.triggerButton, {
        trigger: 'manual', // Manual trigger gives full control over the lifecycle
        placement: 'top',
        customClass: 'popover-inline-edit-tip',
        html: true,
        sanitize: false,
        content: this.getPopoverContent(),
      });
    } catch (e) {
      console.error('Error initializing popover:', e);
      return;
    }

    // 'inserted' fires as soon as the popover is in the DOM, before its fade-in,
    // so the editor is ready the moment it becomes visible ('shown' comes after
    // the animation, leaving a window where the input is empty and inert).
    this.triggerButton.addEventListener('inserted.bs.popover', () => this.onPopoverInserted());
    this.triggerButton.addEventListener('hidden.bs.popover', () => this.onPopoverHidden());
  }

  /**
   * Build the popover content
   */
  getPopoverContent() {
    // The ids only label the elements; the editor finds them by class (see
    // getPopoverElement()), so a field id needs no escaping as a CSS selector
    const inputId = this.escapeHtml(this.fieldId + '_edit_input');
    // The alert role is on a wrapper that is never hidden: screen readers only
    // announce changes inside an alert they can see, and the error box starts
    // with display: none
    return `<div class='popover-inline-edit'>
    ${this.getInputHtml(inputId)}
    <div class='popover-buttons d-flex gap-2'>
      <button type='button' class='btn btn-sm btn-primary popover-save w-50'>${this.escapeHtml(this.messages.accept)}</button>
      <button type='button' class='btn btn-sm btn-secondary popover-cancel w-50'>${this.escapeHtml(this.messages.cancel)}</button>
    </div>
    <div role='alert'><div id='${inputId}_error' class='alert alert-danger alert-sm d-none mt-2 popover-edit-error'></div></div>
    <div id='${inputId}_loading' class='spinner-border spinner-border-sm d-none popover-edit-loading'></div>
</div>`;
  }

  escapeHtml(text) {
    return String(text ?? '').replace(/[&<>"']/g, (c) => BootstrapPopoverEditor.HTML_ESCAPES[c]);
  }

  /**
   * aria-label attribute naming the field, so screen readers announce it when
   * focus moves into the popover (the visible label next to the field is not
   * associated with the input)
   */
  getAriaLabelAttribute() {
    return this.label ? ` aria-label='${this.escapeHtml(this.label)}'` : '';
  }

  /**
   * Input control HTML for the field type. inputId must already be escaped
   * for an attribute; the input carries the popover-edit-input class the
   * editor finds it by.
   */
  getInputHtml(inputId) {
    const ariaLabel = this.getAriaLabelAttribute();

    if (this.fieldType === 'select') {
      const options = this.options
        .map((o) => `<option value='${this.escapeHtml(o.value)}'>${this.escapeHtml(o.text)}</option>`)
        .join('');
      return `<select class='form-select form-select-sm mb-2 popover-edit-input' id='${inputId}'${ariaLabel}>${options}</select>`;
    }

    if (this.fieldType === 'checkbox') {
      const label = this.options.length ? this.options[0].text : '';
      return `<div class='form-check mb-2'><input type='checkbox' class='form-check-input popover-edit-input' id='${inputId}'${ariaLabel}><label class='form-check-label' for='${inputId}'>${this.escapeHtml(label)}</label></div>`;
    }

    if (this.fieldType === 'textarea') {
      return `<textarea autocomplete='off' class='form-control form-control-sm mb-2 popover-edit-input' rows='4' id='${inputId}'${ariaLabel}></textarea>`;
    }

    if (this.fieldType === 'richtext') {
      // Trumbowyg moves the textarea into its own box, so the margin goes on a
      // wrapper: the box takes the textarea's place inside it
      return `<div class='mb-2'><textarea class='form-control form-control-sm popover-edit-input' rows='7' id='${inputId}'${ariaLabel}></textarea></div>`;
    }

    if (this.fieldType === 'number') {
      const min = this.min !== null && this.min !== undefined ? ` min='${this.escapeHtml(String(this.min))}'` : '';
      const max = this.max !== null && this.max !== undefined ? ` max='${this.escapeHtml(String(this.max))}'` : '';
      return `<input type='number' autocomplete='off' step='${this.escapeHtml(String(this.step))}'${min}${max} class='form-control form-control-sm mb-2 popover-edit-input' id='${inputId}'${ariaLabel}>`;
    }

    const clearLabel = this.escapeHtml(this.messages.clear);
    return `<div class='position-relative mb-2'>
      <input type='text' autocomplete='off' class='form-control form-control-sm pe-4 popover-edit-input' id='${inputId}'${ariaLabel}>
      <button type='button' class='searchclear bi bi-x-circle-fill popover-clear' title='${clearLabel}' aria-label='${clearLabel}'></button>
    </div>`;
  }

  /**
   * Text to display for a value (for selects, the option text)
   */
  getDisplayText(value) {
    if (this.fieldType === 'select') {
      const option = this.options.find((o) => String(o.value) === String(value));
      return option && option.text !== '' ? option.text : value === '' ? this.emptyText : option ? option.text : value;
    }
    if (this.fieldType === 'checkbox') {
      return String(value) === '1' && this.options.length ? this.options[0].text : this.emptyText;
    }
    return value === '' ? this.emptyText : value;
  }

  /**
   * [{value, text}] with both decoded once; escapeHtml() is applied when they are rendered
   */
  decodeOptions(options) {
    return options.map((o) => ({
      value: this.decodeEntities(String(o.value ?? '')),
      text: this.decodeEntities(String(o.text ?? '')),
    }));
  }

  decodeEntities(encoded) {
    // A <textarea> decodes entities without creating elements
    const textarea = document.createElement('textarea');
    textarea.innerHTML = encoded ?? '';
    return textarea.value;
  }

  isRichText() {
    return this.fieldType === 'richtext';
  }

  sanitizeHtml(html) {
    // Fail closed: never hand unsanitized HTML to Trumbowyg or innerHTML. Rich text
    // fields cannot be edited without DOMPurify (see isRichTextUnavailable()), so
    // this empty result is never submitted in place of the stored value.
    return typeof DOMPurify !== 'undefined' ? DOMPurify.sanitize(html || '') : '';
  }

  /**
   * Rich text is only edited when DOMPurify loaded: without it the stored HTML
   * could not be loaded safely, and saving would replace it with an empty value
   */
  isRichTextUnavailable() {
    return this.isRichText() && typeof DOMPurify === 'undefined';
  }

  /**
   * Value the editor opens with: the one being saved (or that failed to save), else the stored one
   */
  getEditValue() {
    return this.pendingValue !== null && this.pendingValue !== undefined ? this.pendingValue : this.fieldValue;
  }

  setupRichTextEditor() {
    this.destroyRichTextEditor();
    const $input = window.jQuery ? window.jQuery(this.input) : null;
    if (!$input || !$input.trumbowyg) {
      this.input.value = this.getEditValue() ?? '';
      return;
    }

    $input.trumbowyg({
      tagsToRemove: ['script', 'link'],
      removeformatPasted: true,
      urlProtocol: true,
      btns: [['bold', 'italic', 'underline'], ['link'], ['unorderedList', 'orderedList']],
    });
    // Trumbowyg renders its content in a contenteditable, where event handlers
    // in stored HTML would run; sanitize it as getInputValue() does on save
    $input.trumbowyg('html', this.sanitizeHtml(this.getEditValue() ?? ''));
    this.richTextInput = $input;

    // The contenteditable Trumbowyg puts in place of the textarea is what gets focus
    const editingArea = this.getPopoverElement('.trumbowyg-editor');
    if (editingArea) {
      editingArea.setAttribute('role', 'textbox');
      editingArea.setAttribute('aria-multiline', 'true');
      if (this.label) {
        editingArea.setAttribute('aria-label', this.label);
      }
    }

    const tip = this.getPopoverTip();
    if (tip) {
      tip.style.setProperty('--bs-popover-max-width', '520px');
      tip.style.width = '520px';
      this.popoverInstance.update();
    }
  }

  /**
   * Destroys the Trumbowyg instance: removing the popover does not remove the
   * handlers Trumbowyg registers on the page (e.g. a keydown handler on <body>)
   */
  destroyRichTextEditor() {
    if (this.richTextInput) {
      this.richTextInput.trumbowyg('destroy');
      this.richTextInput = null;
    }
  }

  /**
   * Suggests users while typing in a text field (autocomplete.js, jQuery UI).
   * The value stays free text, so a contact that is not a user can still be
   * typed, unless requireSuggestion is set.
   */
  setupUserAutocomplete() {
    // In case the popover was replaced without closing
    this.destroyUserAutocomplete();

    const $input = window.jQuery ? window.jQuery(this.input) : null;
    if (!this.autocompleteUrl || this.fieldType !== 'text' || !$input || !$input.userAutoComplete) {
      return;
    }

    $input.userAutoComplete(this.autocompleteUrl, (ui) => {
      const user = ui.item.data;
      this.input.value = user.Email ? `${user.Name} <${user.Email}>` : user.Name;
      this.chosenSuggestion = this.input.value.trim();
      this.clearError();
    });
    $input.autocomplete('option', 'minLength', BootstrapPopoverEditor.AUTOCOMPLETE_MIN_LENGTH);
    this.input.placeholder = this.messages.suggestionsHint || '';
    // userAutoComplete() writes each highlighted suggestion into the input, and
    // hovering highlights too: a click on Save would then save that suggestion.
    // Only a chosen suggestion replaces what was typed. Returning false also
    // stops jQuery UI from writing the user id into the input.
    $input.autocomplete('option', 'focus', () => false);
    this.autocompleteInput = $input;

    // Enter and Escape belong to the suggestions menu while it is open. jQuery UI
    // closes the menu before the input's own listeners run, so record the state
    // in the capture phase, before the key reaches the input.
    this.getPopoverTip()?.addEventListener(
      'keydown',
      () => {
        this.autocompleteMenuOpen = $input.autocomplete('widget').is(':visible');
      },
      true
    );
  }

  /**
   * Removes the suggestions widget when the popover closes. jQuery UI adds a
   * menu and a screen-reader status region to <body> for each widget, and
   * Bootstrap removes the popover without jQuery, so nothing else would clean
   * them up: every opening would leave two elements behind.
   */
  destroyUserAutocomplete() {
    if (this.autocompleteInput) {
      this.autocompleteInput.autocomplete('destroy');
      this.autocompleteInput = null;
    }
  }

  getInputValue() {
    if (this.isRichText()) {
      const html = this.richTextInput ? this.richTextInput.trumbowyg('html') : this.input.value;
      return this.sanitizeHtml(html).trim();
    }
    if (this.fieldType === 'checkbox') {
      return this.input.checked ? '1' : '';
    }
    // An option's value is sent as configured: the server compares it with the
    // list of choices, and a choice can begin or end with a character trim()
    // removes, such as a non-breaking space
    if (this.fieldType === 'select') {
      return this.input.value;
    }
    return this.input.value.trim();
  }

  /**
   * Show the popover
   */
  showPopover() {
    if (!this.popoverInstance && this.triggerButton) {
      this.initializePopover();
    }
    if (!this.popoverInstance) return;

    const previous = BootstrapPopoverEditor.openEditor;
    if (previous && previous !== this) {
      previous.closePopover();
    }

    this.isPopoverOpen = true;
    BootstrapPopoverEditor.openEditor = this;

    if (this.isHiding) {
      // onPopoverHidden() shows it once the fade-out has finished
      this.reopenAfterHide = true;
      return;
    }
    this.popoverInstance.show();
  }

  /**
   * Runs when the popover has been added to the DOM, before it fades in
   * Gets references to the elements inside the popover
   */
  onPopoverInserted() {
    // Get the popover input
    this.input = this.getPopoverElement('.popover-edit-input');

    if (!this.input) {
      console.error(`Input not found for field: ${this.fieldId}`);
      return;
    }

    // Set the current value
    const editValue = this.getEditValue();
    const richTextUnavailable = this.isRichTextUnavailable();
    if (richTextUnavailable) {
      // Leave the textarea empty and disabled: submit() ignores disabled inputs
      this.input.disabled = true;
    } else if (this.isRichText()) {
      this.setupRichTextEditor();
    } else if (this.fieldType === 'checkbox') {
      this.input.checked = String(editValue) === '1';
    } else {
      this.input.value = editValue !== null && editValue !== undefined ? editValue : '';
      // A select whose stored value is not among its options opens with nothing
      // selected: preselecting an option would let Save write a value nobody
      // chose. submit() saves nothing until one is chosen.
    }

    // Save button
    const saveBtn = this.getPopoverElement('.popover-save');
    if (saveBtn) {
      saveBtn.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        this.submit();
      });
    }

    // Cancel button
    const cancelBtn = this.getPopoverElement('.popover-cancel');
    if (cancelBtn) {
      cancelBtn.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        this.closePopover();
      });
    }

    // Clear button (text fields only)
    const clearBtn = this.getPopoverElement('.popover-clear');
    if (clearBtn) {
      clearBtn.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        this.input.value = '';
        this.clearError();
        this.input.focus();
      });
    }

    // Enter saves
    this.input.addEventListener('keypress', (e) => {
      if (e.key === 'Enter' && !this.isRichText() && this.fieldType !== 'textarea' && !this.autocompleteMenuOpen) {
        e.preventDefault();
        this.submit();
      }
    });

    // Escape cancels from anywhere in the popover (input or buttons), except
    // while the suggestions menu or a rich-text dialog handles the key itself
    this.getPopoverTip()?.addEventListener('keydown', (e) => {
      if (
        e.key === 'Escape' &&
        !this.autocompleteMenuOpen &&
        !(e.target && e.target.closest && e.target.closest('.trumbowyg-modal'))
      ) {
        e.preventDefault();
        this.closePopover();
        this.triggerButton?.focus();
      }
    });

    if (this.optionsUrl && this.fieldType === 'select') {
      this.loadRemoteOptions();
    }

    this.setupUserAutocomplete();

    // Focus the input, so typing and Escape work right away (with focus left
    // on the trigger, keys never reach the popover). For rich text that is the
    // Trumbowyg editing area, which hides the textarea. The popover is still
    // unpositioned at the end of <body> here (Popper places it right after
    // 'inserted'), so a plain focus() would scroll the page down to it.
    if (richTextUnavailable) {
      if (saveBtn) {
        saveBtn.disabled = true;
      }
      this.showError(this.messages.richTextUnavailable);
      // The disabled textarea cannot take focus; Cancel keeps Escape working
      cancelBtn?.focus({ preventScroll: true });
      return;
    }

    const focusTarget = (this.isRichText() && this.getPopoverElement('.trumbowyg-editor')) || this.input;
    focusTarget.focus({ preventScroll: true });

    // Reopened while a save is in flight, or to report one that failed while closed
    if (this.saving) {
      this.setBusy(true);
    }
    if (this.pendingError) {
      this.showError(this.pendingError);
      this.pendingError = null;
    }
  }

  /**
   * Loads the select options from optionsUrl ([{value, text}]) when the popover opens
   */
  async loadRemoteOptions() {
    const select = this.input;
    const saveBtn = this.getPopoverElement('.popover-save');
    // Until the options arrive the select is empty: saving now would clear the value
    select.disabled = true;
    if (saveBtn) {
      saveBtn.disabled = true;
    }
    let loaded = false;
    try {
      const response = await fetch(this.optionsUrl);
      if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
      }
      this.options = this.decodeOptions(await response.json());
      loaded = true;
    } catch (error) {
      console.warn('Error loading options:', error);
    }

    // Keep the current value even if it is not in the list. A value being saved,
    // or whose save failed, wins over the stored one so it survives the reload.
    const editValue = this.getEditValue();
    const current = editValue !== null && editValue !== undefined ? String(editValue) : '';
    if (!this.options.some((o) => o.value === current)) {
      this.options.unshift({ value: current, text: current });
    }

    if (this.input !== select) return;
    select.innerHTML = this.options
      .map((o) => `<option value='${this.escapeHtml(o.value)}'>${this.escapeHtml(o.text)}</option>`)
      .join('');
    select.value = current;

    if (!loaded) {
      // Without its options the select only holds the current value: keep it and
      // Save disabled and say why. Reopening the popover loads the options again.
      this.showError(this.messages.connectionError);
      // The disabled select cannot take focus; Cancel keeps Escape working
      this.getPopoverElement('.popover-cancel')?.focus({ preventScroll: true });
      return;
    }

    select.disabled = this.saving;
    if (saveBtn) {
      saveBtn.disabled = this.saving;
    }
  }

  /**
   * Runs when the popover closes
   */
  onPopoverHidden() {
    const reopen = this.reopenAfterHide;
    this.isHiding = false;
    this.reopenAfterHide = false;

    // Clear references
    this.destroyRichTextEditor();
    this.destroyUserAutocomplete();
    this.input = null;
    this.autocompleteMenuOpen = false;
    this.isPopoverOpen = false;
    // Closing after a failed save discards the rejected value and its error; a
    // save in flight, or one whose error is reopening the popover, keeps them
    const reportsSaveError = reopen && this.pendingError !== null;
    if (!this.saving && !reportsSaveError) {
      this.pendingValue = null;
      this.pendingError = null;
    }
    if (BootstrapPopoverEditor.openEditor === this) {
      BootstrapPopoverEditor.openEditor = null;
    }

    if (reopen) {
      this.showPopover();
    }
  }

  /**
   * The popover element owned by this editor, or null while it is closed.
   * Never use a global '.popover' lookup: other popovers may be in the DOM.
   */
  getPopoverTip() {
    return this.popoverInstance ? this.popoverInstance.tip || null : null;
  }

  /**
   * Find an element inside this editor's own popover
   */
  getPopoverElement(selector) {
    const tip = this.getPopoverTip();
    return tip ? tip.querySelector(selector) : null;
  }

  /**
   * Send the change to the server
   */
  async submit() {
    // A disabled input is still loading its options (OptionsUrl) or saving: its value is not the user's choice
    if (!this.input || this.input.disabled || this.saving) return;

    // Nothing is selected when the stored value is not among the options and no
    // option was chosen. The select then reports an empty value, which would
    // clear the field: there is nothing to save.
    if (this.fieldType === 'select' && this.input.selectedIndex === -1) {
      this.closePopover();
      return;
    }

    // A number input holding text that is not a number ("1e", "--") reports an
    // empty value, which must not be saved as a cleared field
    if (this.fieldType === 'number' && this.input.validity?.badInput) {
      this.showError(this.acceptsIntegersOnly() ? this.messages.invalidInteger : this.messages.invalidNumber);
      return;
    }

    const newValue = this.getInputValue();

    // Basic validation
    if (this.required && !newValue) {
      this.showError(this.messages.required);
      return;
    }

    if (this.fieldType === 'number' && newValue !== '') {
      const number = Number(newValue);
      const belowMin = this.min !== null && this.min !== undefined && number < Number(this.min);
      const aboveMax = this.max !== null && this.max !== undefined && number > Number(this.max);
      const integersOnly = this.acceptsIntegersOnly();
      const validFormat = integersOnly
        ? /^-?\d+$/.test(newValue)
        : Number.isFinite(number) && !this.exceedsStepPrecision(number);
      if (!validFormat || belowMin || aboveMax) {
        this.showError(integersOnly ? this.messages.invalidInteger : this.messages.invalidNumber);
        return;
      }
    }

    // Only a user chosen from the suggestions may be saved. The stored value
    // may stay, whatever it is, and the field may be cleared.
    const mustBeSuggestion = this.requireSuggestion && this.fieldType === 'text' && this.autocompleteUrl;
    const isStoredValue = String(newValue) === String(this.fieldValue ?? '');
    if (mustBeSuggestion && newValue !== '' && !isStoredValue && newValue !== this.chosenSuggestion) {
      this.showError(this.messages.suggestionRequired);
      return;
    }

    // Unchanged: just close
    if (isStoredValue) {
      this.closePopover();
      return;
    }

    // Lock the editor until the server answers
    this.saving = true;
    this.pendingValue = newValue;
    this.setBusy(true);
    this.clearError();

    try {
      const response = await this.sendAjax(newValue);

      const serverError = this.extractServerError(response);
      if (!serverError) {
        // Update the displayed value
        this.fieldValue = newValue;
        this.pendingValue = null;
        if (this.isRichText() && newValue) {
          this.valueDisplay.innerHTML = this.sanitizeHtml(newValue);
        } else {
          this.valueDisplay.textContent = this.getDisplayText(newValue);
        }

        // Close the popover
        this.closePopover();

        // Notify success
        this.showSuccessToast();
      } else {
        console.error('Error saving:', response);
        this.reportSaveError(serverError);
      }
    } catch (error) {
      console.error('Error AJAX:', error);
      this.reportSaveError(this.messages.connectionError + ': ' + error.message);
    } finally {
      this.saving = false;
      this.setBusy(false);
    }
  }

  /**
   * Number fields take integers only when their step is a whole number (the
   * default, 1); a fractional step or 'any' takes decimals
   */
  acceptsIntegersOnly() {
    return this.step !== 'any' && Number.isInteger(Number(this.step));
  }

  /**
   * Whether a number has more decimal places than a fractional step: a step of
   * 0.01 takes 1.25 but not 1.239, which the server would round. 'any' has no
   * limit.
   */
  exceedsStepPrecision(number) {
    if (this.step === 'any') return false;
    const places = (String(this.step).split('.')[1] || '').length;
    // A number with no more places than that is unchanged by formatting it to
    // them and reading it back. No tolerance is involved, which would let
    // 0.000000001 pass as floating-point noise.
    return Number(number.toFixed(places)) !== number;
  }

  /**
   * Shows a failed save; if the popover was closed meanwhile, reopens it with
   * the rejected value so the error is not lost. A popover that is fading out
   * is as good as closed: an error written to it would disappear with it.
   */
  reportSaveError(message) {
    if (this.isPopoverOpen && this.input && !this.isHiding) {
      this.showError(message);
      return;
    }
    this.pendingError = message;
    this.showPopover();
  }

  /**
   * Disables the input, Save and clear buttons (and shows the spinner) while a save is in flight.
   * Cancel stays enabled: closing the popover does not cancel the save.
   */
  setBusy(busy) {
    if (busy) {
      this.showLoading();
    } else {
      this.hideLoading();
    }
    if (this.input) {
      this.input.disabled = busy;
    }
    const saveBtn = this.getPopoverElement('.popover-save');
    if (saveBtn) {
      saveBtn.disabled = busy;
    }
    const clearBtn = this.getPopoverElement('.popover-clear');
    if (clearBtn) {
      clearBtn.disabled = busy;
    }
    if (this.richTextInput && this.input) {
      this.richTextInput.trumbowyg(busy ? 'disable' : 'enable');
    }
  }

  /**
   * Send the AJAX request to the server
   */
  async sendAjax(newValue) {
    // URL-encoded, as x-editable sent it. A multipart FormData body would turn
    // the line breaks of multi-line values into CRLF.
    const params = new URLSearchParams();

    // Parameters the server expects for every inline action
    params.append('pk', this.primaryKey);
    params.append('name', this.parameterName);
    params.append('value', newValue); // Always 'value', not parameterName

    // CSRF token from the page's hidden input
    const csrfInput = document.querySelector('input[name="CSRF_TOKEN"]');
    if (csrfInput) {
      params.append('CSRF_TOKEN', csrfInput.value);
    }

    const response = await fetch(this.submitUrl, {
      method: 'POST',
      body: params,
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
      },
    });

    const text = await response.text();

    // A failed request may still carry the error to show (e.g. a validator
    // message as JSON); anything else, including JSON without an error, keeps
    // the generic connection error so it is never taken for a successful save
    if (!response.ok) {
      let body;
      try {
        body = JSON.parse(text);
      } catch {
        // Not JSON (e.g. a PHP warning or an error page): keep it for debugging
        console.warn('Server returned a non-JSON error response:', text);
        throw new Error(`HTTP ${response.status}`);
      }
      if (!this.extractServerError(body)) {
        throw new Error(`HTTP ${response.status}`);
      }
      return body;
    }

    // Parse JSON when the response has content
    if (!text || text.trim() === '') {
      // Empty response: treat as success (server returned no data)
      return { success: true };
    }

    try {
      return JSON.parse(text);
    } catch {
      // Inline actions answer an empty body on success, so any other text
      // (e.g. a PHP warning or an error page) means the save failed
      console.warn('Server returned a non-JSON response:', text);
      return { success: false };
    }
  }

  /**
   * Returns the server error message, or '' when the response has no error.
   *
   * Error shapes sent by the server (today all with HTTP 200, since
   * Page::SetJson() resets the status code; sendAjax() also accepts them
   * from a non-2xx response):
   * - "message": a JSON string, from validators that return an inline error
   * - {ErrorIds: [...], Messages: {id: [...]}}: ActionErrors from other validators
   * - {response: null, errors: [...]}: Page::SetJson() with an error list
   */
  extractServerError(response) {
    if (typeof response === 'string') return response.trim() || this.messages.saveError;
    if (!response || typeof response !== 'object') return '';
    if (Array.isArray(response.ErrorIds) && response.ErrorIds.length > 0) {
      return [].concat(...Object.values(response.Messages || {})).join('\n') || this.messages.saveError;
    }
    if (response.success === false) {
      return response.error || this.messages.saveError;
    }
    const errors = response.errors || response.error;
    if (!errors) return '';
    if (typeof errors === 'string') return errors;
    return [].concat(...Object.values(errors)).join('\n') || this.messages.saveError;
  }

  /**
   * Show an error message in the popover
   */
  showError(message) {
    const errorDiv = this.getPopoverElement('.popover-edit-error');
    if (errorDiv) {
      errorDiv.textContent = message;
      errorDiv.classList.remove('d-none');
    }
  }

  /**
   * Clear the error message
   */
  clearError() {
    const errorDiv = this.getPopoverElement('.popover-edit-error');
    if (errorDiv) {
      errorDiv.classList.add('d-none');
      errorDiv.textContent = '';
    }
  }

  /**
   * Show the loading indicator
   */
  showLoading() {
    const loadingDiv = this.getPopoverElement('.popover-edit-loading');
    if (loadingDiv) {
      loadingDiv.classList.remove('d-none');
    }
  }

  /**
   * Hide the loading indicator
   */
  hideLoading() {
    const loadingDiv = this.getPopoverElement('.popover-edit-loading');
    if (loadingDiv) {
      loadingDiv.classList.add('d-none');
    }
  }

  /**
   * Close the popover
   */
  closePopover() {
    if (this.popoverInstance) {
      if (this.isHiding) {
        // Still fading out: cancel a reopen requested meanwhile
        this.reopenAfterHide = false;
      } else if (this.isPopoverOpen) {
        this.isHiding = true;
        this.popoverInstance.hide();
      }
      this.isPopoverOpen = false;
    }
    if (BootstrapPopoverEditor.openEditor === this) {
      BootstrapPopoverEditor.openEditor = null;
    }
  }

  /**
   * Show the shared "saved" toast defined in globalfooter.tpl
   */
  showSuccessToast() {
    if (typeof window.showToastById === 'function') {
      window.showToastById('inlineEditSavedToast');
    }
  }
}

/**
 * Editor whose popover is currently open; only one may be open at a time
 */
BootstrapPopoverEditor.openEditor = null;

BootstrapPopoverEditor.HTML_ESCAPES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };

/**
 * Translated messages shared by every editor of the page
 */
BootstrapPopoverEditor.pageMessages = function () {
  const element = document.getElementById('popoverEditMessages');
  return element ? { ...element.dataset } : {};
};

/**
 * The editor of a trigger, created from its data-popover-edit on first use
 */
BootstrapPopoverEditor.forTrigger = function (trigger) {
  if (!trigger.popoverEditor) {
    const config = JSON.parse(trigger.dataset.popoverEdit);
    trigger.popoverEditor = new BootstrapPopoverEditor(
      { ...config, messages: BootstrapPopoverEditor.pageMessages() },
      trigger
    );
  }
  return trigger.popoverEditor;
};

/**
 * Page click handler, in the capture phase so that a trigger click does not
 * reach the row and table handlers around it (e.g. rows that open a dialog)
 */
BootstrapPopoverEditor.onDocumentClick = function (e) {
  const target = e.target && typeof e.target.closest === 'function' ? e.target : null;
  const trigger = target ? target.closest('[data-popover-edit]') : null;

  // Close the open editor when clicking outside it
  const open = BootstrapPopoverEditor.openEditor;
  if (
    open &&
    open.triggerButton !== trigger &&
    !(target && target.closest('.popover, .trumbowyg-modal, .trumbowyg-modal-box, .ui-autocomplete'))
  ) {
    open.closePopover();
  }

  if (!trigger) return;

  e.preventDefault();
  e.stopPropagation();

  const editor = BootstrapPopoverEditor.forTrigger(trigger);
  if (editor.isPopoverOpen) {
    editor.closePopover();
  } else {
    editor.showPopover();
  }
};

document.addEventListener('click', BootstrapPopoverEditor.onDocumentClick, true);

/**
 * Characters typed before user suggestions are requested. With 0, the down
 * arrow in an empty field (and emptying the field) lists every user, as the
 * placeholder says; opening the editor requests nothing.
 */
BootstrapPopoverEditor.AUTOCOMPLETE_MIN_LENGTH = 0;
