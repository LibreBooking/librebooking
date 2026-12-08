function ResourceGroupManagement(opts) {
  var options = opts;

  var elements = {
    groupDiv: $('#group-tree'),
    globalError: document.getElementById('globalError'),

    addGroupButton: $('#btnAddGroup'),
    addGroupForm: $('#addGroupForm'),

    activeId: $('#activeId'),

    renameForm: $('#renameForm'),
    renameDialog: document.getElementById('renameDialog'),
    newName: $('#editName'),

    deleteForm: $('#deleteForm'),
    deleteDialog: document.getElementById('deleteDialog'),

    addChildForm: $('#addChildForm'),
    addChildDialog: document.getElementById('addChildDialog'),

    groupResourcesDialog: document.getElementById('groupResourcesDialog'),
    groupResourcesForm: document.getElementById('groupResourcesForm'),
    groupResourcesSearch: document.getElementById('groupResourcesSearch'),
    groupResourcesList: document.getElementById('groupResourcesList'),
    groupResourcesEmpty: document.getElementById('groupResourcesEmpty'),
    groupResourcesCount: document.getElementById('groupResourcesCount'),
    groupResourcesFilters: document.querySelectorAll('input[name=groupResourcesFilter]'),

    moveGroupDialog: document.getElementById('moveGroupDialog'),
    moveGroupForm: document.getElementById('moveGroupForm'),
    moveGroupParent: document.getElementById('moveGroupParent'),
  };

  // Case and accent insensitive, so "camara" finds "Cámara".
  var normalizeSearchText = function (text) {
    return text
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLowerCase()
      .trim();
  };

  ResourceGroupManagement.prototype.init = function (groups) {
    $('.save').click(function () {
      $(this).closest('form').submit();
    });

    wireUpTree(groups);

    ConfigureAsyncForm(elements.addGroupForm, defaultSubmitCallback(elements.addGroupForm), onGroupAdded, null, {
      onBeforeSubmit: onBeforeAddGroup,
    });
    ConfigureAsyncForm(elements.renameForm, defaultSubmitCallback(elements.renameForm), hideDialogs, null, {
      onBeforeSubmit: onBeforeRename,
    });
    ConfigureAsyncForm(elements.deleteForm, defaultSubmitCallback(elements.deleteForm), hideDialogs, null, {
      onBeforeSubmit: onBeforeDelete,
    });
    ConfigureAsyncForm(elements.addChildForm, defaultSubmitCallback(elements.addChildForm), onChildGroupAdded, null, {
      onBeforeSubmit: onBeforeAddGroup,
    });

    wireUpGroupResourcesDialog();
    wireUpMoveGroupDialog();
    wireUpDialogFocus();
    wireUpSaveErrors();
  };

  /**
   * The tree shows each change as soon as it is made, before the server has stored it. When a
   * request fails, the tree no longer matches what is stored: an error says so and offers to
   * reload the page, which shows the stored groups. One handler covers every request this page
   * sends, from the forms and from PerformAsyncPost alike.
   */
  function wireUpSaveErrors() {
    $(document).ajaxError(function (event, xhr, settings) {
      if (settings.url && settings.url.indexOf(options.submitUrl) === 0) {
        showSaveError();
      }
    });
  }

  function showSaveError() {
    var message = document.createElement('span');
    message.textContent = options.saveErrorText;

    var reload = document.createElement('button');
    reload.type = 'button';
    reload.className = 'btn btn-sm btn-outline-danger ms-2';
    reload.textContent = options.refreshText;
    reload.addEventListener('click', function () {
      window.location.reload();
    });

    // Shown before it is filled, so that screen readers announce the alert's text.
    elements.globalError.classList.remove('d-none');
    elements.globalError.replaceChildren(message, reload);
    elements.globalError.scrollIntoView({ block: 'nearest' });

    // A dialog would hide the error behind its backdrop.
    hideDialogs();
  }

  function wireUpTree(groups) {
    var toggleIcons = treeToggleIcons();
    elements.groupDiv.tree({
      data: decodeNames(groups),
      saveState: false,
      // Groups and resources are managed from each group's actions menu, which works the same with
      // a mouse, a finger, the keyboard and a screen reader. Dragging is not used.
      dragAndDrop: false,
      selectable: false,
      keyboardSupport: false,
      autoOpen: true,
      openedIcon: toggleIcons.openedIcon,
      closedIcon: toggleIcons.closedIcon,

      onCreateLi: function (node, $li) {
        $li.attr('node-id', node.id);

        var row = $li[0].querySelector(':scope > .jqtree-element');
        var title = row.querySelector(':scope > .jqtree-title');
        removeTreeRoles($li[0], row, title);
        setUpToggler(node, row);
        row.classList.add('align-items-center', 'rounded', 'px-1');
        title.classList.add('lh-base');

        if (node.type === 'resource') {
          $li.addClass('group-resource');
          title.classList.add('text-body');
          title.after(createRemoveResourceButton(node));
        } else {
          title.classList.add('fw-semibold');
          title.after(createGroupMenu(node));
          title.after(createGroupCount());
        }

        scheduleSummaryRefresh();
      },
    });

    elements.groupDiv.on('click', '.remove-resource', function () {
      var hadFocus = document.activeElement === this;
      var resourceNode = elements.groupDiv.tree('getNodeByHtmlElement', this);
      var groupNode = resourceNode.parent;
      removeResource(resourceNode);

      // jqTree recreates the group's row, so keyboard users would be left at the top of the page.
      if (hadFocus) {
        groupNode.element.querySelector(':scope > .jqtree-element > .group-menu > [data-bs-toggle]').focus();
      }
    });

    // Enter already clicks the toggler, which has an href; Space is the other key for a button.
    elements.groupDiv.on('keydown', '.jqtree-toggler', function (e) {
      if (e.key === ' ') {
        e.preventDefault();
        this.click();
      }
    });

    // jqTree puts aria-expanded back on the name when a group opens or closes; the state belongs
    // to the toggler.
    elements.groupDiv.on('tree.open tree.close', function (e) {
      var row = e.node.element.querySelector(':scope > .jqtree-element');
      row.querySelector(':scope > .jqtree-title').removeAttribute('aria-expanded');
      var toggler = row.querySelector(':scope > .jqtree-toggler');
      if (toggler) {
        toggler.setAttribute('aria-expanded', String(e.node.is_open));
      }
    });

    wireUpResourceSearch();
    setListRoles();
    refreshSummaries();

    elements.addGroupButton.click(function (e) {
      e.preventDefault();
      elements.addGroupForm.submit();
    });
  }

  /**
   * jqTree marks the tree up as an ARIA tree ("tree", "treeitem", "group"): a single widget moved
   * through with the arrow keys once an item is selected. Nothing is selectable here and the
   * actions are buttons next to each name, which an ARIA tree cannot contain, so screen readers
   * announced a tree that could not be used. It is announced as the nested list it is instead.
   */
  function removeTreeRoles(li, row, title) {
    li.removeAttribute('role');
    row.removeAttribute('role');
    ['role', 'aria-level', 'aria-selected', 'aria-label', 'aria-expanded', 'tabindex'].forEach(function (name) {
      title.removeAttribute(name);
    });
  }

  /**
   * The lists are created after their items, so their roles are fixed once per batch of changes.
   * role="list" rather than none: Safari drops the list role of a list without bullets.
   */
  function setListRoles() {
    elements.groupDiv[0].querySelectorAll('ul').forEach(function (list) {
      list.setAttribute('role', 'list');
    });
  }

  /**
   * jqTree's open/close toggler is a link without an href, so it could not get the keyboard
   * focus and had no name. It is made a button named after its group, with its state in
   * aria-expanded. jqTree handles its click and keeps the element when the group opens or closes.
   */
  function setUpToggler(node, row) {
    var toggler = row.querySelector(':scope > .jqtree-toggler');
    if (!toggler) {
      return;
    }

    toggler.href = '#';
    toggler.setAttribute('role', 'button');
    toggler.setAttribute('aria-label', options.showHideText + ': ' + node.name);
    toggler.setAttribute('aria-expanded', String(node.is_open));
  }

  function createGroupCount() {
    var count = document.createElement('span');
    count.className = 'group-count badge rounded-pill bg-primary text-white ms-2';
    return count;
  }

  /**
   * Shows short text on screen and gives screen readers a version that makes sense on its own:
   * a bare "3" after a group name, for example, does not say what is being counted.
   */
  function setSpokenText(element, visibleText, spokenText) {
    var visible = document.createElement('span');
    visible.setAttribute('aria-hidden', 'true');
    visible.textContent = visibleText;

    var spoken = document.createElement('span');
    spoken.className = 'visually-hidden';
    spoken.textContent = spokenText;

    element.replaceChildren(visible, spoken);
  }

  var summaryRefreshPending = false;

  /**
   * jqTree recreates list items whenever nodes are added, moved or removed, so the counters are
   * refreshed once after each batch of changes instead of from every place that changes the tree.
   */
  function scheduleSummaryRefresh() {
    if (summaryRefreshPending) {
      return;
    }
    summaryRefreshPending = true;
    setTimeout(function () {
      summaryRefreshPending = false;
      setListRoles();
      refreshSummaries();
    }, 0);
  }

  /**
   * Shows how many resources each group holds (including subgroups) and, in the resource list,
   * which groups each resource belongs to. A resource outside every group can still be
   * reserved, but filtering by any group hides it, so the list marks it with a neutral label.
   */
  function refreshSummaries() {
    var root = elements.groupDiv.tree('getTree');
    if (!root) {
      return;
    }

    var groupsByResource = {};

    // Returns the ids of the resources in the group and its subgroups. A resource can be in a
    // group and in one of its subgroups, and is counted once.
    var countResources = function (groupNode) {
      var resourceIds = new Set();
      groupNode.children.forEach(function (child) {
        if (child.type === 'resource') {
          resourceIds.add(String(child.resource_id));
          (groupsByResource[child.resource_id] = groupsByResource[child.resource_id] || []).push(groupNode.name);
        } else {
          countResources(child).forEach(function (resourceId) {
            resourceIds.add(resourceId);
          });
        }
      });

      if (groupNode.element) {
        var count = groupNode.element.querySelector(':scope > .jqtree-element .group-count');
        if (count) {
          setSpokenText(count, String(resourceIds.size), options.resourcesText + ': ' + resourceIds.size);
          count.title = options.resourcesText + ': ' + resourceIds.size;
        }
      }

      return resourceIds;
    };

    root.children.forEach(countResources);

    document.querySelectorAll('#resource-list-items .resource-item').forEach(function (item) {
      var groupNames = groupsByResource[item.getAttribute('resource-id')] || [];
      var badge = item.querySelector('.resource-group-count');
      if (groupNames.length) {
        badge.className = 'resource-group-count flex-shrink-0 text-nowrap small text-body-secondary';
        // The names are only in a tooltip on screen, which screen readers do not announce.
        setSpokenText(
          badge,
          options.groupsText + ': ' + groupNames.length,
          options.groupsText + ': ' + groupNames.join(', ')
        );
        badge.title = groupNames.join(', ');
      } else {
        badge.className =
          'resource-group-count flex-shrink-0 text-nowrap badge text-body-secondary bg-body-tertiary border';
        badge.textContent = options.notInAnyGroupText;
        badge.title = '';
      }
    });
  }

  function wireUpResourceSearch() {
    var search = document.getElementById('resource-search');
    var items = document.querySelectorAll('#resource-list-items .resource-item');
    var empty = document.getElementById('resource-search-empty');
    var counter = document.getElementById('resource-list-count');

    var names = Array.prototype.map.call(items, function (item) {
      return normalizeSearchText(item.querySelector('.resource-name').textContent);
    });

    var applyFilter = function () {
      var term = normalizeSearchText(search.value);
      var shown = 0;
      items.forEach(function (item, index) {
        var matches = term === '' || names[index].indexOf(term) !== -1;
        item.classList.toggle('d-none', !matches);
        if (matches) {
          shown++;
        }
      });

      empty.classList.toggle('d-none', shown > 0 || items.length === 0);
      // The counter is a status region: screen readers announce how many resources the search
      // left without the focus leaving the search box.
      var count = term === '' ? String(items.length) : shown + ' / ' + items.length;
      setSpokenText(counter, count, options.resourcesText + ': ' + count);
    };

    search.addEventListener('input', applyFilter);
    search.addEventListener('keydown', function (e) {
      // Enter must not submit anything on this page; Escape clears the search.
      if (e.key === 'Enter') {
        e.preventDefault();
      }
      if (e.key === 'Escape' && search.value !== '') {
        search.value = '';
        applyFilter();
      }
    });

    applyFilter();
  }

  /**
   * "Add resources" dialog: lists every resource with a checkbox, checked when it is already in
   * the group. Works the same with a mouse, a finger, the keyboard and a screen reader, and lets
   * several resources be added to or removed from the group at once.
   */
  function wireUpGroupResourcesDialog() {
    elements.groupResourcesSearch.addEventListener('input', filterGroupResources);
    elements.groupResourcesSearch.addEventListener('keydown', function (e) {
      // Enter must not save the dialog while searching.
      if (e.key === 'Enter') {
        e.preventDefault();
      }
    });

    elements.groupResourcesFilters.forEach(function (filter) {
      filter.addEventListener('change', filterGroupResources);
    });

    // Ticking a resource only updates the count. The filter is applied again when the search or
    // the filter changes: a row that vanished as soon as it was ticked would be disorienting.
    elements.groupResourcesList.addEventListener('change', updateGroupResourcesCount);

    elements.groupResourcesForm.addEventListener('submit', function (e) {
      e.preventDefault();
      saveGroupResources();
      setDialogVisible(elements.groupResourcesDialog, false);
    });
  }

  function getGroupResourceNodes(groupNode) {
    var nodes = {};
    groupNode.children.forEach(function (child) {
      if (child.type === 'resource') {
        nodes[child.resource_id] = child;
      }
    });
    return nodes;
  }

  var groupResourcesNode = null;

  function showGroupResources(node) {
    groupResourcesNode = node;
    elements.groupResourcesSearch.value = '';
    elements.groupResourcesFilters[0].checked = true;

    var inGroup = getGroupResourceNodes(node);
    var list = elements.groupResourcesList;
    list.replaceChildren();

    document.querySelectorAll('#resource-list-items .resource-item').forEach(function (item) {
      var resourceId = item.getAttribute('resource-id');
      var name = item.querySelector('.resource-name').textContent.trim();

      var checkbox = document.createElement('input');
      checkbox.type = 'checkbox';
      checkbox.className = 'form-check-input flex-shrink-0 mt-0';
      checkbox.value = resourceId;
      checkbox.checked = Object.prototype.hasOwnProperty.call(inGroup, resourceId);

      var label = document.createElement('span');
      label.className = 'text-break';
      label.textContent = name;

      var row = document.createElement('label');
      row.className = 'd-flex align-items-center gap-2 px-2 py-1 rounded';
      row.setAttribute('data-search', normalizeSearchText(name));
      row.append(checkbox, label);
      list.append(row);
    });

    filterGroupResources();
    updateGroupResourcesCount();
    openGroupDialog(elements.groupResourcesDialog, node);
  }

  /**
   * Shows the resources that match the search and the All / Selected / Not selected filter.
   */
  function filterGroupResources() {
    var term = normalizeSearchText(elements.groupResourcesSearch.value);
    var filter = document.querySelector('input[name=groupResourcesFilter]:checked').value;
    var shown = 0;
    elements.groupResourcesList.querySelectorAll('label').forEach(function (row) {
      var checked = row.querySelector('input[type=checkbox]').checked;
      var matches =
        (term === '' || row.getAttribute('data-search').indexOf(term) !== -1) &&
        (filter === 'all' || checked === (filter === 'selected'));
      row.classList.toggle('d-none', !matches);
      if (matches) {
        shown++;
      }
    });
    elements.groupResourcesEmpty.classList.toggle('d-none', shown > 0);
  }

  function updateGroupResourcesCount() {
    var checkboxes = elements.groupResourcesList.querySelectorAll('input[type=checkbox]');
    var selected = elements.groupResourcesList.querySelectorAll('input[type=checkbox]:checked').length;
    elements.groupResourcesCount.textContent = options.selectedText + ': ' + selected + ' / ' + checkboxes.length;
  }

  function saveGroupResources() {
    var groupNode = groupResourcesNode;
    groupResourcesNode = null;
    if (!groupNode) {
      return;
    }

    var inGroup = getGroupResourceNodes(groupNode);
    elements.groupResourcesList.querySelectorAll('input[type=checkbox]').forEach(function (checkbox) {
      var resourceId = checkbox.value;
      var resourceNode = inGroup[resourceId];

      if (checkbox.checked && !resourceNode) {
        addResource(groupNode, $('#resource-list-items .resource-item[resource-id="' + resourceId + '"]'));
      } else if (!checkbox.checked && resourceNode) {
        removeResource(resourceNode);
      }
    });
  }

  /**
   * "Move" dialog: picks the group's new parent (or the top level) from a list. There is no
   * position to choose: the server only stores each group's parent, not its order among siblings.
   */
  function wireUpMoveGroupDialog() {
    elements.moveGroupForm.addEventListener('submit', function (e) {
      e.preventDefault();
      saveMoveGroup();
      setDialogVisible(elements.moveGroupDialog, false);
    });
  }

  var moveGroupNode = null;
  // Candidate parents by <option> value; null is the top level.
  var moveGroupTargets = [];

  function showMoveGroup(node) {
    moveGroupNode = node;
    moveGroupTargets = [null];

    var select = elements.moveGroupParent;
    select.replaceChildren(new Option(options.topLevelText, '0'));

    // Each option shows the group's full path. Indenting showed the nesting on screen only:
    // screen readers do not announce it, and subgroups with the same name sounded the same.
    var addOptions = function (parent, path) {
      parent.children.forEach(function (child) {
        // A group cannot be moved into itself or into one of its own subgroups.
        if (child.type === 'resource' || child === node) {
          return;
        }

        var childPath = path.concat(child.name);
        moveGroupTargets.push(child);
        select.append(new Option(childPath.join(' › '), String(moveGroupTargets.length - 1)));
        addOptions(child, childPath);
      });
    };
    addOptions(elements.groupDiv.tree('getTree'), []);

    var currentParent = node.parent && node.parent.parent ? node.parent : null;
    select.value = String(Math.max(0, moveGroupTargets.indexOf(currentParent)));

    openGroupDialog(elements.moveGroupDialog, node);
  }

  function saveMoveGroup() {
    var node = moveGroupNode;
    var target = moveGroupTargets[Number(elements.moveGroupParent.value)];
    moveGroupNode = null;
    moveGroupTargets = [];

    var previousParent = node ? node.parent : null;
    var currentParent = previousParent && previousParent.parent ? previousParent : null;
    if (!node || target === undefined || target === currentParent) {
      return;
    }

    if (target) {
      elements.groupDiv.tree('moveNode', node, target, 'inside');
      elements.groupDiv.tree('openNode', target, false);
    } else {
      // To the top level: after the last top-level group (the moved one is not among them).
      var topLevel = elements.groupDiv.tree('getTree').children;
      elements.groupDiv.tree('moveNode', node, topLevel[topLevel.length - 1], 'after');
    }

    PerformAsyncPost(
      getMoveNodeUrl(target ? target.id : null, node.id, previousParent.id, node.type, options.actions.moveNode),
      {
        done: function (data) {},
      }
    );
  }

  function createRemoveResourceButton(node) {
    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'remove-resource btn btn-sm btn-link link-danger py-0 px-1 ms-1';
    button.setAttribute('aria-label', options.removeText + ': ' + node.name);
    button.title = options.removeText;

    var icon = document.createElement('i');
    icon.className = 'bi bi-x-lg';
    icon.setAttribute('aria-hidden', 'true');
    button.append(icon);

    return button;
  }

  function createGroupMenu(node) {
    var menu = document.createElement('div');
    menu.className = 'dropdown d-inline-block group-menu ms-1';

    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-sm btn-link link-primary py-0 px-1';
    button.setAttribute('data-bs-toggle', 'dropdown');
    button.setAttribute('aria-expanded', 'false');
    // "Edit", as the help text calls it, and named after its group: every group has one, and a
    // list of buttons that all say "Edit" does not tell which group each one is for.
    button.setAttribute('aria-label', options.editText + ': ' + node.name);
    button.title = options.editText;

    var buttonIcon = document.createElement('i');
    buttonIcon.className = 'bi bi-pencil-square';
    buttonIcon.setAttribute('aria-hidden', 'true');
    button.append(buttonIcon);

    var list = document.createElement('ul');
    list.className = 'dropdown-menu';

    [
      { icon: 'bi-box-arrow-in-down-right', text: options.addResourcesText, handler: showGroupResources },
      { icon: 'bi-plus-lg', text: options.addChildText, handler: showAddChild },
      { icon: 'bi-pencil', text: options.renameText, handler: showRename },
      { icon: 'bi-arrows-move', text: options.moveText, handler: showMoveGroup },
      { divider: true },
      { icon: 'bi-trash3', text: options.deleteText, handler: showDelete, className: 'text-danger' },
    ].forEach(function (item) {
      var listItem = document.createElement('li');
      if (item.divider) {
        var divider = document.createElement('hr');
        divider.className = 'dropdown-divider';
        listItem.append(divider);
        list.append(listItem);
        return;
      }

      // A button, not a link: each item opens a dialog rather than going to another page.
      var itemButton = document.createElement('button');
      itemButton.type = 'button';
      itemButton.className = 'dropdown-item ' + (item.className || '');
      itemButton.addEventListener('click', function () {
        item.handler(node);
      });

      var icon = document.createElement('i');
      icon.className = 'bi me-2 ' + item.icon;
      icon.setAttribute('aria-hidden', 'true');

      var label = document.createElement('span');
      label.textContent = item.text;

      itemButton.append(icon, label);

      listItem.append(itemButton);
      list.append(listItem);
    });

    menu.append(button, list);

    return menu;
  }

  // Group the rename, delete or add child dialog acts on. Kept as a node rather than looked up by
  // activeId: getNodeById() is type sensitive and the hidden field holds a string.
  var activeGroupNode = null;

  // Group whose actions button gets the focus back when its dialog closes.
  var dialogGroupNode = null;
  // Set when the last group was deleted: the focus goes to the field that creates a new one.
  var focusNewGroupField = false;

  /**
   * Opens one of the group dialogs, showing the group's name in its title.
   */
  function openGroupDialog(dialog, node) {
    dialogGroupNode = node;
    dialog.querySelector('.group-dialog-name').textContent = node.name;
    setDialogVisible(dialog, true);
  }

  /**
   * The dialogs are opened from code, so Bootstrap does not return the focus to anything when they
   * close: it stayed on the clicked button while Bootstrap set aria-hidden on the dialog, which
   * browsers block ("Blocked aria-hidden on an element because its descendant retained focus").
   * The focus leaves the dialog as soon as it starts closing (moving it elsewhere at that point
   * would be pulled back by Bootstrap's focus trap, still active) and goes back to the group's
   * actions button once it is closed, or nowhere if the group was deleted.
   */
  function wireUpDialogFocus() {
    [
      elements.renameDialog,
      elements.deleteDialog,
      elements.addChildDialog,
      elements.groupResourcesDialog,
      elements.moveGroupDialog,
    ].forEach(function (dialog) {
      // Into the dialog's first field once it is shown: focusing it earlier does nothing, because
      // the dialog is still hidden.
      dialog.addEventListener('shown.bs.modal', function () {
        var field = dialog.querySelector('input[type=text], input[type=search], select');
        if (field) {
          field.focus();
          if (field.select && field.value !== '') {
            field.select();
          }
        }
      });

      dialog.addEventListener('hide.bs.modal', function () {
        if (dialog.contains(document.activeElement)) {
          document.activeElement.blur();
        }
      });

      dialog.addEventListener('hidden.bs.modal', function () {
        var node = dialogGroupNode;
        var toNewGroupField = focusNewGroupField;
        dialogGroupNode = null;
        focusNewGroupField = false;
        var row = node && node.element && document.contains(node.element) ? node.element : null;
        var button = row ? row.querySelector(':scope > .jqtree-element .group-menu > button') : null;
        if (button) {
          button.focus();
        } else if (toNewGroupField) {
          document.getElementById('groupName').focus();
        }
      });
    });
  }

  function showRename(node) {
    activeGroupNode = node;
    elements.activeId.val(node.id);
    openGroupDialog(elements.renameDialog, node);

    elements.newName.val(node.name);
  }

  function showDelete(node) {
    activeGroupNode = node;
    elements.activeId.val(node.id);
    openGroupDialog(elements.deleteDialog, node);
  }

  function showAddChild(node) {
    activeGroupNode = node;
    elements.activeId.val(node.id);
    $('#groupParentId').val(node.id);
    $('#childName').val('');
    openGroupDialog(elements.addChildDialog, node);
  }

  function onBeforeRename(arr, $form, options) {
    elements.groupDiv.tree('updateNode', activeGroupNode, elements.newName.val());
  }

  function onBeforeDelete(arr, $form, options) {
    // The deleted group's button is gone: the focus goes to a neighbour once the dialog closes.
    dialogGroupNode = groupToFocusAfterDeleting(activeGroupNode);
    focusNewGroupField = dialogGroupNode === null;

    elements.groupDiv.tree('removeNode', activeGroupNode);
    scheduleSummaryRefresh();
  }

  /**
   * The next group at the same level, else the previous one, else the parent group, else none.
   */
  function groupToFocusAfterDeleting(node) {
    var siblings = node.parent.children;
    var index = siblings.indexOf(node);
    var isGroup = function (sibling) {
      return sibling.type !== 'resource';
    };
    var next = siblings.slice(index + 1).find(isGroup);
    var previous = siblings.slice(0, index).reverse().find(isGroup);
    var parent = node.parent.parent ? node.parent : null;

    return next || previous || parent || null;
  }

  function addResource(targetNode, resourceElement) {
    var resourceId = resourceElement.attr('resource-id');
    if (canAddResource(targetNode, resourceId)) {
      PerformAsyncPost(getResourceActionUrl(targetNode.id, resourceId, options.actions.addResource), {
        done: function (data) {},
      });

      elements.groupDiv.tree(
        'appendNode',
        {
          // The list shows the name as text, already decoded from its stored entity encoding.
          label: resourceElement.find('.resource-name').text(),
          // Same id format as ResourceGroupAssignment so it cannot clash with a group id.
          id: 'resource-' + targetNode.id + '-' + resourceId,
          group_id: targetNode.id,
          resource_id: resourceId,
          type: 'resource',
        },
        targetNode
      );
      // jqTree creates a group that just got its first child closed; show the new resource.
      elements.groupDiv.tree('openNode', targetNode, false);
    }
  }

  function removeResource(resourceNode) {
    var resourceId = resourceNode.resource_id;
    PerformAsyncPost(getResourceActionUrl(resourceNode.group_id, resourceId, options.actions.removeResource), {
      done: function (data) {},
    });

    elements.groupDiv.tree('removeNode', resourceNode);
    scheduleSummaryRefresh();
  }

  function canAddResource(targetNode, resourceId) {
    var canAdd = true;
    $.each(targetNode.children, function (index, value) {
      if (value.resource_id && value.resource_id == resourceId) {
        canAdd = false;
      }
    });
    return canAdd;
  }

  function onGroupAdded(data) {
    appendGroup(data, null);
  }

  function onChildGroupAdded(data) {
    // Not looked up by the response's parent_id: it is a number, while the ids of the groups
    // loaded with the page are strings, and getNodeById() is type sensitive.
    appendGroup(data, activeGroupNode);

    hideDialogs();
  }

  function appendGroup(data, parentNode) {
    elements.groupDiv.tree('appendNode', decodeNames([JSON.parse(data)])[0], parentNode);
  }

  function onBeforeAddGroup(arr, $form, options) {
    var newGroup = $form.find('.new-group').first();
    var groupName = $.trim(newGroup.val());

    if (groupName != '') {
      $form.find('.new-group').val('');
      return true;
    }

    return false;
  }

  function hideDialogs() {
    document.querySelectorAll('div.modal.show').forEach((el) => setDialogVisible(el, false));
  }

  function getMoveNodeUrl(targetNodeId, movedNodeId, previousId, type, action) {
    return (
      options.submitUrl +
      '?gid=' +
      targetNodeId +
      '&nid=' +
      movedNodeId +
      '&type=' +
      type +
      '&pid=' +
      previousId +
      '&action=' +
      action
    );
  }

  var getResourceActionUrl = function (targetGroupId, resourceId, action) {
    return options.submitUrl + '?gid=' + targetGroupId + '&rid=' + resourceId + '&action=' + action;
  };

  var defaultSubmitCallback = function (form) {
    return function () {
      return options.submitUrl + '?action=' + form.attr('ajaxAction') + '&nid=' + elements.activeId.val();
    };
  };
}
