/**
 * The sentence that says when an attribute is asked and who sees and changes its value,
 * built like AttributeScopeSummary::Summarize from the texts it gives the page.
 *
 * @param {object} texts AttributeScopeSummary::Texts()
 * @param {string|number} category the attribute category
 * @param {Array<Object<string, string[]>>} cases per case, the names of each rule's entities by dimension
 * @param {string} viewLevel
 * @param {string} editLevel
 */
function attributeScopeSummary(texts, category, cases, viewLevel, editLevel) {
  const categoryTexts = texts.categories[category];
  const fill = (template, value) => template.replaceAll('%s', () => value);

  const phrases = cases
    .map((names) =>
      Object.keys(categoryTexts.rules)
        .filter((dimension) => names[dimension] && names[dimension].length > 0)
        .map((dimension) => categoryTexts.rules[dimension] + ' ' + names[dimension].join(' ' + texts.or + ' '))
        .join(' ' + texts.and + ' ')
    )
    .filter((phrase) => phrase !== '');
  const asked =
    phrases.length === 0 ? texts.askedAlways : fill(texts.askedWhen, phrases.join(', ' + texts.orWhen + ' '));

  return (
    asked +
    ' ' +
    fill(texts.visibleTo, categoryTexts.levels[viewLevel]) +
    ', ' +
    fill(texts.changeableBy, categoryTexts.levels[editLevel]) +
    '.'
  );
}

function AttributeManagement(opts) {
  const options = opts;

  const elements = {
    activeId: $('#activeId'),
    attributeList: $('#attributeList'),

    attributeCategory: $('#attributeCategory'),
    addCategory: $('#addCategory'),
    attributeType: $('#attributeType'),

    addDialog: $('#addAttributeDialog'),
    editDialog: $('#editAttributeDialog'),
    deleteDialog: document.getElementById('deleteDialog'),
    deleteAttributeLabel: $('#deleteAttributeLabel'),

    addForm: $('#addAttributeForm'),
    form: $('#editAttributeForm'),
    deleteForm: $('#deleteForm'),
  };

  const sources = {
    user: { url: options.usersUrl, id: 'UserId', text: 'FullName' },
    group: { url: options.groupsUrl, id: 'Id', text: 'Name' },
    resource: { url: options.resourcesUrl, id: 'Id', text: 'Name' },
    resource_type: { url: options.resourceTypesUrl, id: 'Id', text: 'Name' },
    schedule: { url: options.schedulesUrl, id: 'Id', text: 'Name' },
  };
  const choices = {};
  const levelRanks = { everyone: 0, owner: 1, admin: 2 };
  let caseCount = 0;
  let ruleCount = 0;

  function RefreshAttributeList() {
    const categoryId = elements.attributeCategory.val();

    $.ajax({
      url: opts.changeCategoryUrl + categoryId,
      cache: false,
      beforeSend: function () {
        $('#indicator').removeClass('d-none').insertBefore(elements.attributeList);
        $(elements.attributeList).html('');
      },
    }).done(function (data) {
      $('#indicator').addClass('d-none');
      $(elements.attributeList).html(data);
    });
  }

  AttributeManagement.prototype.init = function () {
    $('.save').click(function () {
      $(this).closest('form').submit();
    });

    RefreshAttributeList();

    elements.attributeCategory.change(function () {
      RefreshAttributeList();
    });

    elements.attributeList.on('click', 'a.update', function (e) {
      e.preventDefault();
      e.stopPropagation();
    });

    elements.attributeList.on('click', '.delete', function (e) {
      e.preventDefault();
      const attributeId = $(this).closest('tr').attr('attributeId');

      showDeleteDialog(attributeId);
    });

    $('#addAttributeButton').click(function (e) {
      e.preventDefault();
      elements.addDialog.find(':text, :input[type="number"], textarea').val('');
      elements.addCategory.val(elements.attributeCategory.val());
      elements.attributeType.trigger('change');
      setUpScope(elements.addDialog, [], 'everyone', 'owner');
      setDialogVisible(elements.addDialog, true);
    });

    elements.attributeType.on('change', function () {
      showRelevantAttributeOptions($(this).val(), elements.addDialog);
    });

    elements.attributeList.on('click', 'a.edit', function (e) {
      e.preventDefault();
      e.stopPropagation();
      const attributeId = $(this).closest('tr').attr('attributeId');
      const dataList = elements.attributeList.data('list');

      showEditDialog(dataList[attributeId]);
    });

    $.each([elements.addDialog, elements.editDialog], function (i, dialog) {
      dialog.on('change', '.attributeAsk', function () {
        showScope(dialog);
      });
      dialog.on('click', '.addCase', function () {
        addCase(dialog, {});
        refreshCases(dialog);
        showSummary(dialog);
      });
      dialog.on('change', '.addRule', function () {
        const dimension = $(this).val();
        const block = $(this).closest('.scopeCase');
        if (dimension) {
          addRule(block, dimension, [], []);
          refreshCase(block);
          showSummary(dialog);
        }
      });
      dialog.on('click', '.removeRule', function () {
        removeRule(dialog, $(this).closest('.scopeRule'));
      });
      dialog.on('change', '.attributeViewLevel', function () {
        // Changing a value one may not see makes no sense: the edit level follows a stricter view level.
        const edit = dialog.find('.attributeEditLevel');
        if (levelRanks[$(this).val()] > levelRanks[edit.val()]) {
          edit.val($(this).val());
        }
      });
      dialog.on('change', '.attributeEditLevel', function () {
        const view = dialog.find('.attributeViewLevel');
        if (levelRanks[$(this).val()] < levelRanks[view.val()]) {
          view.val($(this).val());
        }
      });
      dialog.on('change', 'select', function () {
        showSummary(dialog);
      });
    });

    ConfigureAsyncForm(elements.addForm, defaultSubmitCallback, addAttributeHandler);
    ConfigureAsyncForm(elements.form, defaultSubmitCallback, editAttributeHandler);
    ConfigureAsyncForm(elements.deleteForm, defaultSubmitCallback, deleteAttributeHandler);
  };

  function categoryTexts() {
    return options.texts.categories[elements.attributeCategory.val()];
  }

  /**
   * Shows an attribute's scope and levels in a dialog.
   *
   * @param {Array<Object<string, {ids: number[], names: string[]}>>} scope
   */
  function setUpScope(dialog, scope, viewLevel, editLevel) {
    dialog.find('.validationSummary').addClass('d-none');
    dialog.find('.scopeCases select.select2-hidden-accessible').select2('destroy');
    dialog.find('.scopeCases').empty();
    $.each(scope, function (i, rules) {
      addCase(dialog, rules);
    });
    refreshCases(dialog);
    dialog.find('.attributeAsk').val(scope.length > 0 ? 'when' : 'always');

    // Resources and resource types have no owner: their owner level means administrators.
    const fillLevels = function (select, labels, level) {
      select.empty();
      $.each(labels, function (value, text) {
        select.append(new Option(text, value));
      });
      select.val(labels[level] === undefined ? 'admin' : level);
    };
    fillLevels(dialog.find('.attributeViewLevel'), categoryTexts().view, viewLevel);
    fillLevels(dialog.find('.attributeEditLevel'), categoryTexts().edit, editLevel);

    showScope(dialog);
  }

  function showScope(dialog) {
    const askWhen = dialog.find('.attributeAsk').val() === 'when';
    if (askWhen && dialog.find('.scopeCase').length === 0) {
      addCase(dialog, {});
      refreshCases(dialog);
    }
    dialog.find('.scopeCases, .addCase').toggleClass('d-none', !askWhen);
    showSummary(dialog);
  }

  /**
   * Adds a case: a block of rules that must all hold. The server numbers the cases again.
   */
  function addCase(dialog, rules) {
    const block = $('<div class="scopeCase border rounded p-2 mb-2"></div>').attr('data-case', caseCount++);
    block.append(
      $('<div class="scopeCaseLabel small text-muted mb-1"></div>').text(options.texts.orWhen),
      $('<div class="scopeRules"></div>'),
      $('<select class="addRule form-select form-select-sm"></select>').attr('aria-label', options.texts.addRule)
    );
    dialog.find('.scopeCases').append(block);
    $.each(rules, function (dimension, rule) {
      addRule(block, dimension, rule.ids, rule.names);
    });
    refreshCase(block);
  }

  function addRule(block, dimension, ids, names) {
    const id = 'attributeScopeRule' + ruleCount++;
    const select = $('<select multiple class="form-select form-select-sm"></select>').attr({
      id: id,
      name: 'ATTRIBUTE_SCOPE[' + block.attr('data-case') + '][' + dimension + '][]',
    });
    $.each(ids, function (i, entityId) {
      select.append(new Option(HtmlDecode(names[i] ?? '#' + entityId), entityId, true, true));
    });

    const row = $('<div class="scopeRule d-flex align-items-start gap-2 mb-2"></div>').attr(
      'data-dimension',
      dimension
    );
    row.append(
      $('<label class="form-label mb-0 pt-1 text-nowrap"></label>')
        .attr('for', id)
        .text(categoryTexts().rules[dimension]),
      // min-width 0 lets the Select2 box shrink to the row, so long names do not push out the remove button
      $('<div class="flex-grow-1"></div>').css('min-width', 0).append(select),
      $(
        '<button type="button" class="removeRule btn btn-link link-danger p-0 pt-1"><i class="bi bi-x-lg"></i></button>'
      )
        .attr('aria-label', options.texts.removeRule)
        .attr('title', options.texts.removeRule)
    );
    block.find('.scopeRules').append(row);
    select.select2({ dropdownParent: block.closest('.modal'), width: '100%' });

    loadChoices(dimension).then(function (items) {
      const present = select
        .find('option')
        .map(function () {
          return this.value;
        })
        .get();
      $.each(items, function (i, item) {
        if (present.indexOf(String(item.id)) === -1) {
          select.append(new Option(HtmlDecode(item.text), item.id));
        }
      });
      select.trigger('change.select2');
    });
  }

  function removeRule(dialog, row) {
    const block = row.closest('.scopeCase');
    row.find('select').select2('destroy');
    row.remove();
    if (block.find('.scopeRule').length === 0 && dialog.find('.scopeCase').length > 1) {
      block.remove();
      refreshCases(dialog);
    } else {
      refreshCase(block);
    }
    showSummary(dialog);
  }

  /**
   * A case offers the rules of the category it does not have yet.
   */
  function refreshCase(block) {
    const used = block
      .find('.scopeRule')
      .map(function () {
        return $(this).attr('data-dimension');
      })
      .get();
    const add = block.find('.addRule').empty();
    add.append(new Option('+ ' + options.texts.addRule, ''));
    $.each(categoryTexts().rules, function (dimension, wording) {
      if (used.indexOf(dimension) === -1) {
        add.append(new Option(wording, dimension));
      }
    });
    add.val('').toggleClass('d-none', add.find('option').length === 1);
  }

  function refreshCases(dialog) {
    dialog.find('.scopeCase').each(function (i) {
      $(this)
        .find('.scopeCaseLabel')
        .toggleClass('d-none', i === 0);
    });
  }

  function showSummary(dialog) {
    const cases = [];
    if (dialog.find('.attributeAsk').val() === 'when') {
      dialog.find('.scopeCase').each(function () {
        const names = {};
        $(this)
          .find('.scopeRule')
          .each(function () {
            names[$(this).attr('data-dimension')] = $(this)
              .find('select option:selected')
              .map(function () {
                return this.text;
              })
              .get();
          });
        cases.push(names);
      });
    }

    dialog
      .find('.attributeScopeSummary')
      .text(
        attributeScopeSummary(
          options.texts,
          elements.attributeCategory.val(),
          cases,
          dialog.find('.attributeViewLevel').val(),
          dialog.find('.attributeEditLevel').val()
        )
      );
  }

  /**
   * The entities a rule can name, loaded once per dimension.
   */
  function loadChoices(dimension) {
    if (!choices[dimension]) {
      const source = sources[dimension];
      choices[dimension] = $.getJSON(source.url)
        .then(function (data) {
          return $.map(data, function (item) {
            return { id: item[source.id], text: item[source.text] };
          });
        })
        .fail(function () {
          delete choices[dimension];
        });
    }

    return choices[dimension];
  }

  const showRelevantAttributeOptions = function (selectedType, optionsDiv) {
    $('.textBoxOptions', optionsDiv).find('div').show();

    if (selectedType != opts.selectList) {
      $('.attributePossibleValues').hide();
    }

    if (selectedType == opts.selectList || selectedType == opts.date) {
      $('.attributeValidationExpression').hide();
    }

    if (selectedType == opts.checkbox) {
      $('.attributePossibleValues, .attributeValidationExpression').hide();
    }
  };

  const addAttributeHandler = function () {
    elements.addForm.resetForm();
    setDialogVisible(elements.addDialog, false);
    RefreshAttributeList();
  };

  const editAttributeHandler = function () {
    elements.form.resetForm();
    setDialogVisible(elements.editDialog, false);
    RefreshAttributeList();
  };

  const deleteAttributeHandler = function () {
    setDialogVisible(elements.deleteDialog, false);
    RefreshAttributeList();
  };

  const showEditDialog = function (selectedAttribute) {
    showRelevantAttributeOptions(selectedAttribute.type, elements.editDialog);

    $('.editAttributeType', elements.editDialog).hide();
    $('#editType' + selectedAttribute.type).show();

    $('#editAttributeLabel').val(HtmlDecode(selectedAttribute.label));
    $('#editAttributeRequired').prop('checked', selectedAttribute.required);
    $('#editAttributeRegex').val(selectedAttribute.regex);
    $('#editAttributePossibleValues').val(selectedAttribute.possibleValues);
    $('#editAttributeSortOrder').val(selectedAttribute.sortOrder);
    $('#editAttributeDescription').val(selectedAttribute.description);

    setUpScope(elements.editDialog, selectedAttribute.scope, selectedAttribute.viewLevel, selectedAttribute.editLevel);
    setActiveId(selectedAttribute.id);

    setDialogVisible(elements.editDialog, true);
  };

  const showDeleteDialog = function (selectedAttributeId) {
    const dataList = elements.attributeList.data('list');
    const selectedAttribute = dataList[selectedAttributeId];

    elements.deleteAttributeLabel.text(HtmlDecode(selectedAttribute?.label ?? ''));

    setActiveId(selectedAttributeId);
    setDialogVisible(elements.deleteDialog, true);
  };

  const defaultSubmitCallback = function (form) {
    return options.submitUrl + '?aid=' + getActiveId() + '&action=' + form.attr('ajaxAction');
  };

  function setActiveId(id) {
    elements.activeId.val(id);
  }

  function getActiveId() {
    return elements.activeId.val();
  }
}
