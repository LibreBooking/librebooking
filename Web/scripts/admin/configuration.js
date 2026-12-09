function Configuration() {
  var elements = {
    form: $('#frmConfigSettings'),
    configFileSelection: $('#cf'),
    configFileForm: $('#frmConfigFile'),
    updateHomepageForm: $('#updateHomepageForm'),
    updateHomepageButton: $('#applyHomepage'),
  };

  Configuration.prototype.init = function () {
    $('.save').click(function (e) {
      e.preventDefault();
      elements.form.submit();
    });

    elements.configFileSelection.change(function (e) {
      elements.configFileForm.submit();
    });

    elements.form.bind('onValidationFailed', onValidationFailed);

    // Fields disabled by the server (set by an environment variable) stay disabled.
    elements.form.find(':input').each(function () {
      $(this).data('locked', this.disabled);
    });
    elements.form.on('change', ':input', applyRequirements);
    applyRequirements();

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
    return form.attr('action') + '?action=' + form.attr('ajaxAction') + '&cf=' + elements.configFileSelection.val();
  };

  function settingRow(key) {
    return elements.form.find('[data-config-key="' + key + '"]');
  }

  function settingValue(row) {
    var radio = row.find('input[type=radio]:checked');
    return radio.length ? radio.val() : row.find('select, input').first().val();
  }

  // data-requires lists the whole chain, so each requirement is checked
  // directly. A requirement on a setting that is not on the page counts as met.
  function isActive(row) {
    return (row.data('requires') || []).every(function (requirement) {
      var requiredRow = settingRow(requirement.key);
      return requiredRow.length === 0 || settingValue(requiredRow) === String(requirement.value);
    });
  }

  // Disabled fields are not posted, so saving keeps their stored value.
  function applyRequirements() {
    elements.form.find('[data-requires]').each(function () {
      var row = $(this);
      var active = isActive(row);
      row.find(':input').each(function () {
        this.disabled = !active || $(this).data('locked');
      });
      row.find('.config-requires-hint').prop('hidden', active);
    });
  }

  function onValidationFailed(event, data) {
    hideModal();
  }

  function successHandler(response) {
    hideModal();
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
