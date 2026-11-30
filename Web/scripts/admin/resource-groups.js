function ResourceGroupManagement(opts) {
  var options = opts;

  var elements = {
    groupDiv: $('#group-tree'),
    deleteResource: $('.remove-resource'),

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
  };

  function wireUpTree(groups) {
    elements.groupDiv.tree({
      data: decodeNames(groups),
      saveState: false,
      dragAndDrop: true,
      selectable: false,
      autoOpen: true,

      onCreateLi: function (node, $li) {
        $li.attr('node-id', node.id);

        if (node.type == 'resource') {
          $li.addClass('group-resource');
          $li
            .find('.jqtree-title')
            .after(
              '&nbsp;<span class="remove-resource bi bi-x-lg text-danger icon remove" node-id="' + node.id + '"></span>'
            );
        } else {
          $li[0].querySelector('.jqtree-title').after(createGroupMenu(node));
          $li.find('.jqtree-element').droppable({
            drop: function (event, ui) {
              $(this).removeClass('drop-resource');
              addResource(node, ui.draggable);
            },
            over: function (event, ui) {
              $(this).addClass('drop-resource');
            },
            out: function (event, ui) {
              $(this).removeClass('drop-resource');
            },
          });
        }
      },

      onCanMove: function (node) {
        return !node.resource_id;
      },

      onCanMoveTo: function (moved_node, target_node, position) {
        if (moved_node.resource_id) {
          return canAddResource(target_node, moved_node.resource_id);
        }

        return true;
      },
    });

    elements.groupDiv.bind('tree.move', function (event) {
      moveNode(
        event.move_info.moved_node,
        event.move_info.target_node,
        event.move_info.previous_parent,
        event.move_info.position
      );
    });

    elements.groupDiv.on('click', '.remove-resource', function (e) {
      var nodeId = $(this).attr('node-id');
      var resourceNode = elements.groupDiv.tree('getNodeById', nodeId);
      removeResource(resourceNode);
    });

    $('.resource-draggable').draggable({ revert: true });

    elements.addGroupButton.click(function (e) {
      e.preventDefault();
      elements.addGroupForm.submit();
    });
  }

  function createGroupMenu(node) {
    var menu = document.createElement('div');
    menu.className = 'dropdown d-inline-block group-menu ms-1';

    // Keep jqTree (listening on the tree container) from treating presses on the menu as a drag.
    ['mousedown', 'touchstart'].forEach(function (eventName) {
      menu.addEventListener(
        eventName,
        function (e) {
          e.stopPropagation();
        },
        { passive: true }
      );
    });

    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-sm btn-link link-primary py-0 px-1';
    button.setAttribute('data-bs-toggle', 'dropdown');
    button.setAttribute('aria-expanded', 'false');
    button.setAttribute('aria-label', options.actionsText);
    button.title = options.actionsText;

    var buttonIcon = document.createElement('i');
    buttonIcon.className = 'bi bi-pencil-square';
    buttonIcon.setAttribute('aria-hidden', 'true');
    button.append(buttonIcon);

    var list = document.createElement('ul');
    list.className = 'dropdown-menu';

    [
      { icon: 'bi-pencil', text: options.renameText, handler: showRename },
      { icon: 'bi-plus-lg', text: options.addChildText, handler: showAddChild },
      { icon: 'bi-trash3 text-danger', text: options.deleteText, handler: showDelete },
    ].forEach(function (item) {
      var link = document.createElement('a');
      link.className = 'dropdown-item';
      link.href = '#';
      link.addEventListener('click', function (e) {
        e.preventDefault();
        item.handler(node);
      });

      var icon = document.createElement('i');
      icon.className = 'bi me-2 ' + item.icon;
      icon.setAttribute('aria-hidden', 'true');

      var label = document.createElement('span');
      label.textContent = item.text;

      link.append(icon, label);

      var listItem = document.createElement('li');
      listItem.append(link);
      list.append(listItem);
    });

    menu.append(button, list);

    return menu;
  }

  function showRename(node) {
    elements.activeId.val(node.id);
    setDialogVisible(elements.renameDialog, true);

    elements.newName.val(node.name);
  }

  function showDelete(node) {
    elements.activeId.val(node.id);
    setDialogVisible(elements.deleteDialog, true);
  }

  function showAddChild(node) {
    elements.activeId.val(node.id);
    $('#groupParentId').val(node.id);
    $('#childName').val('');
    $('#childName').focus();
    setDialogVisible(elements.addChildDialog, true);
  }

  function onBeforeRename(arr, $form, options) {
    var id = elements.activeId.val();
    var node = elements.groupDiv.tree('getNodeById', id);
    var newName = elements.newName.val();

    elements.groupDiv.tree('updateNode', node, newName);
  }

  function onBeforeDelete(arr, $form, options) {
    var id = elements.activeId.val();
    var node = elements.groupDiv.tree('getNodeById', id);

    elements.groupDiv.tree('removeNode', node);
  }

  function addResource(targetNode, resourceElement) {
    var resourceId = resourceElement.attr('resource-id');
    if (canAddResource(targetNode, resourceId)) {
      PerformAsyncPost(getResourceActionUrl(targetNode.id, resourceId, opts.actions.addResource), {
        done: function (data) {},
      });

      elements.groupDiv.tree(
        'appendNode',
        {
          label: resourceElement.attr('resource-name'),
          id: resourceId,
          resource_id: resourceId,
          type: 'resource',
        },
        targetNode
      );
    }
  }

  function removeResource(resourceNode) {
    var resourceId = resourceNode.resource_id;
    PerformAsyncPost(getResourceActionUrl(resourceNode.group_id, resourceId, opts.actions.removeResource), {
      done: function (data) {},
    });

    elements.groupDiv.tree('removeNode', resourceNode);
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
    var parentNode = null;

    data = decodeNames([JSON.parse(data)])[0];
    if (data.parent_id && data.parent_id != null && data.parent_id != '') {
      parentNode = elements.groupDiv.tree('getNodeById', data.parent_id);
    }
    elements.groupDiv.tree('appendNode', data, parentNode);
  }

  function onChildGroupAdded(data) {
    onGroupAdded(data);

    hideDialogs();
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

  function moveNode(movedNode, targetNode, previousNode, newPosition) {
    var movedId = movedNode.id;
    var targetNodeId = targetNode.id;
    if (movedNode.type == 'resource') {
      movedId = movedNode.resource_id;
    }
    if (newPosition == 'before') {
      targetNodeId = null;
    }
    if (newPosition == 'after') {
      targetNodeId = targetNode.parent.id;
    }
    var previousId = previousNode.id;
    PerformAsyncPost(getMoveNodeUrl(targetNodeId, movedId, previousId, movedNode.type, opts.actions.moveNode), {
      done: function (data) {},
    });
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
