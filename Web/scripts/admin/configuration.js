function Configuration() {
  var elements = {
    form: $('#frmConfigSettings'),
    configFileSelection: $('#cf'),
    configFileForm: $('#frmConfigFile'),
    updateHomepageForm: $('#updateHomepageForm'),
    updateHomepageButton: $('#applyHomepage'),
  };

  // The file whose settings are on screen. The selector can show another file
  // while the form still holds these settings, so a save must not read it.
  var loadedFile;

  Configuration.prototype.init = function () {
    loadedFile = elements.configFileSelection.val();

    $('.save').click(function (e) {
      e.preventDefault();
      elements.form.submit();
    });

    $('#revertButton').click(revertChanges);

    elements.configFileSelection.change(function (e) {
      if (hasUnsavedChanges() && !confirm(elements.configFileSelection.data('unsavedConfirm'))) {
        elements.configFileSelection.val(loadedFile);
        return;
      }
      // The question replaces the browser's own prompt for this navigation.
      $(window).off('beforeunload');
      elements.configFileForm.submit();
    });

    elements.form.bind('onValidationFailed', onValidationFailed);

    // Fields disabled by the server (set by an environment variable) stay disabled.
    elements.form.find(':input').each(function () {
      $(this).data('locked', this.disabled);
    });
    elements.form.on('change', ':input', applyRequirements);
    applyRequirements();

    elements.form.find('[data-config-key]').each(function () {
      var row = $(this);
      row.data('original', readSettingValue(row));
      row.data(
        'search',
        (row.find('label.fw-bold').text() + ' ' + row.find('.config-description').text()).toLowerCase()
      );
    });
    elements.form.on('input change', '[data-config-key] :input', updateChanged);
    $('#configSearch').on('input', filterSettings);
    updateChanged();

    // Nothing is stored before Update, so warn before unsaved edits are lost.
    $(window).on('beforeunload', function () {
      if (hasUnsavedChanges()) {
        return true;
      }
    });

    elements.updateHomepageButton.click(function (e) {
      e.preventDefault();
      $('#homepage_id').val($('#default__homepage\\|').val());
      elements.updateHomepageForm.submit();
    });

    ConfigureAsyncForm(elements.form, defaultSubmitCallback, successHandler, null, {
      onBeforeSubmit: onBeforeAddSubmit,
    });
    ConfigureAsyncForm(
      elements.updateHomepageForm,
      defaultSubmitCallback,
      function () {},
      function () {}
    );
  };

  var defaultSubmitCallback = function (form) {
    return form.attr('action') + '?action=' + form.attr('ajaxAction') + '&cf=' + loadedFile;
  };

  function hasUnsavedChanges() {
    return elements.form.find('.config-changed').length > 0;
  }

  function findSettingRow(key) {
    return elements.form.find('[data-config-key="' + key + '"]');
  }

  function readSettingValue(row) {
    // A radio group with no selection has no value for the requirement check.
    return row.find('select, input:not([type="radio"]), input[type="radio"]:checked').first().val() || '';
  }

  // data-requires lists the whole chain, so each requirement is checked
  // directly. A requirement on a setting that is not on the page counts as met.
  function requirementsMet(row) {
    return (row.data('requires') || []).every(function (requirement) {
      var requiredRow = findSettingRow(requirement.key);
      return requiredRow.length === 0 || readSettingValue(requiredRow) === String(requirement.value);
    });
  }

  // Disabled fields are not posted, so saving keeps their stored value.
  function applyRequirements() {
    elements.form.find('[data-requires]').each(function () {
      var row = $(this);
      var active = requirementsMet(row);
      row.find(':input').each(function () {
        this.disabled = !active || $(this).data('locked');
      });
      row.find('.config-requires-hint').prop('hidden', active);
    });
  }

  // Shows every section while searching, with only the matching settings.
  function filterSettings() {
    var term = $('#configSearch').val().trim().toLowerCase();
    var panes = $('#frmConfigSettings .tab-pane');

    panes.find('[data-config-key]').each(function () {
      var row = $(this);
      row.toggle(row.data('search').indexOf(term) !== -1);
    });
    panes.each(function () {
      var pane = $(this);
      var hasMatch = pane.find('[data-config-key]').filter(function () {
        return this.style.display !== 'none';
      }).length;
      pane.css('display', term ? (hasMatch ? 'block' : 'none') : '');
    });
    $('#configNav').toggle(!term);
    $('#configNoResults').prop('hidden', !term || panes.filter(':visible').length > 0);
  }

  // Puts every setting back to its saved value. Settings locked by the server
  // never changed, and nothing is sent: Update stays the only way to save.
  function revertChanges() {
    elements.form.find('[data-config-key]').each(function () {
      var row = $(this);
      var original = row.data('original');
      if (row.find(':input').first().data('locked')) {
        return;
      }
      row.find('input[type="radio"]').prop('checked', function () {
        return this.value === original;
      });
      row.find('select, input:not([type="radio"])').first().val(original);
    });
    applyRequirements();
    updateChanged();
    // The disabled button cannot keep the focus.
    $('.save').first().focus();
  }

  // Marks enabled settings that differ from the saved value. A disabled field is not
  // posted, so an edit left in it is not counted as unsaved.
  function updateChanged() {
    elements.form.find('[data-config-key]').each(function () {
      var row = $(this);
      var changed = !row.find(':input').first().prop('disabled') && readSettingValue(row) !== row.data('original');
      row.toggleClass('config-changed', changed);
    });
    updateBadges();
    $('#revertButton').prop('disabled', !hasUnsavedChanges());
  }

  function updateBadges() {
    $('#configNav .nav-link').each(function () {
      var button = $(this);
      var pane = $(document.getElementById(button.attr('data-bs-target').substring(1)));
      var count = pane.find('.config-changed').length;
      button.find('.badge').remove();
      if (count) {
        button.append('<span class="badge rounded-pill">' + count + '</span>');
      }
    });
  }

  function onValidationFailed(event, data) {
    hideModal();
  }

  function successHandler(response) {
    hideModal();
    elements.form.find('[data-config-key]').each(function () {
      var row = $(this);
      if (!row.find(':input').first().prop('disabled')) {
        row.data('original', readSettingValue(row));
      }
    });
    updateChanged();
    $('#updatedMessage').show().delay('3000').fadeOut('slow');
  }

  function onBeforeAddSubmit(formData, jqForm, opts) {
    $('#updatedMessage').hide();
    setDialogVisible('#waitModal', true);

    return true;
  }

  function hideModal() {
    setDialogVisible('#waitModal', false);

    var top = $('#updatedMessage').scrollTop();
    $('html, body').animate({ scrollTop: top }, 'slow');
  }
}
