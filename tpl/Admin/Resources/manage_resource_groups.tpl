{include file='globalheader.tpl' cssFiles='assets/vendor/jqtree/1.8.11/css/jqtree.css'}

<div id="page-manage-resource-groups" class="admin-page row">

    {include file='Admin/Resources/manage_resource_menu.tpl' ResourcePageTitleKey='ManageResourceGroups'}

    <div id="globalError" class="alert alert-danger d-none" role="alert"></div>

    <div id="manage-resource-groups-container" class="mx-auto col-12 col-sm-8">
        <div class="card shadow mb-3">
            <div class="card-body">
                <div id="help" class="alert alert-info">
                    {* Names the label that marks resources outside every group in the resource list. *}
                    {capture assign=notInAnyGroupLabel}{translate key=NotInAnyGroup}{/capture}
                    <p class="mb-2">{translate key=ResourceGroupPurpose args=$notInAnyGroupLabel}</p>
                    <ul class="mb-0 ps-3">
                        <li>{translate key=ResourceGroupHelp1}</li>
                        <li>{translate key=ResourceGroupHelp2}</li>
                        <li>{translate key=ResourceGroupHelp3}</li>
                    </ul>
                </div>
                <div id="new-group">
                    <form method="post" id="addGroupForm" ajaxAction="{ManageResourceGroupsActions::AddGroup}">
                        <div class="row">
                            <div class="form-group col-sm-6 mx-auto">
                                <label for="groupName" class="visually-hidden">{translate key=AddNewGroup}</label>
                                <div class="input-group mb-3">
                                    <input type="text" name="{FormKeys::GROUP_NAME}"
                                        class="form-control form-control-sm new-group inline" size="30" id="groupName"
                                        placeholder="{translate key=AddNewGroup}" />
                                    <input type="hidden" name="{FormKeys::PARENT_ID}" />
                                    <button type="button" class="btn btn-primary btn-sm" id="btnAddGroup">
                                        <i class="bi bi-plus-circle-fill icon add inline" aria-hidden="true"></i>
                                        {translate key=Add}</button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="row g-4">
                    <div class="col-md-6">
                        <div class="d-flex align-items-baseline justify-content-between gap-2 mb-2">
                            <h2 class="fs-5 mb-0">{translate key=Groups}</h2>
                        </div>
                        <div id="group-tree"></div>
                    </div>
                    <div class="col-md-6" id="resource-list">
                        <div class="d-flex align-items-baseline justify-content-between gap-2 mb-2">
                            <h2 class="fs-5 mb-0">{translate key=Resources}</h2>
                            <span class="small text-body-secondary" id="resource-list-count" role="status"></span>
                        </div>
                        <label for="resource-search" class="visually-hidden">{translate key=SearchResources}</label>
                        <input type="search" id="resource-search" class="form-control form-control-sm mb-2"
                            placeholder="{translate key=SearchResources}" autocomplete="off" />
                        <ul class="resource-list-items list-unstyled position-relative d-grid gap-1 overflow-y-auto mb-0"
                            id="resource-list-items">
                            {foreach from=$Resources item=resource}
                                <li class="resource-item d-flex align-items-center justify-content-between gap-2 px-2 py-1 border rounded bg-body"
                                    resource-id="{$resource->GetId()}">
                                    <span class="resource-name text-break">{$resource->GetName()|escape:'html':'UTF-8':false}</span>
                                    <span class="resource-group-count flex-shrink-0 text-nowrap"></span>
                                </li>
                            {/foreach}
                        </ul>
                        <p class="small text-body-secondary mt-2 d-none" id="resource-search-empty">
                            {translate key=NoResultsFound}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<input type="hidden" id="activeId" value="" />

<div id="renameDialog" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="renameGroupDialogLabel"
    aria-hidden="true">
    <form id="renameForm" method="post" ajaxAction="{ManageResourceGroupsActions::RenameGroup}" class="was-validated">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="renameGroupDialogLabel">{translate key=Rename} <span class="group-dialog-name fw-normal text-body-secondary"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{translate key=Close}"></button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label fw-bold" for="editName">{translate key='Name'}</label>
                        <input id="editName" type="text" class="form-control textbox required triggerSubmit" required
                            maxlength="85" {formname key=GROUP_NAME} />
                    </div>
                </div>
                <div class="modal-footer">
                    {cancel_button}
                    {update_button}
                    {indicator}
                </div>
            </div>
        </div>
    </form>
</div>

<div id="deleteDialog" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="deleteDialogLabel"
    aria-hidden="true">
    <form id="deleteForm" method="post" ajaxAction="{ManageResourceGroupsActions::DeleteGroup}">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteDialogLabel">{translate key=Delete} <span class="group-dialog-name fw-normal text-body-secondary"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{translate key=Close}"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning">
                        <div>{translate key=DeleteWarning}</div>
                    </div>
                </div>
                <div class="modal-footer">
                    {cancel_button}
                    {delete_button}
                    {indicator}
                </div>
            </div>
        </div>
    </form>
</div>

<div id="addChildDialog" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="addGroupDialogLabel"
    aria-hidden="true">
    <form id="addChildForm" method="post" ajaxAction="{ManageResourceGroupsActions::AddGroup}" class="was-validated">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="addGroupDialogLabel">{translate key=AddNewGroup} <span class="group-dialog-name fw-normal text-body-secondary"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{translate key=Close}"></button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label for="childName" class="form-label fw-bold">{translate key='Name'}</label>
                        <input id="childName" type="text" class="form-control required new-group" maxlength="85"
                            {formname key=GROUP_NAME} required />
                    </div>
                </div>
                <div class="modal-footer">
                    {cancel_button}
                    {add_button}
                    <input type="hidden" id="groupParentId" name="{FormKeys::PARENT_ID}" />

                    {indicator}
                </div>
            </div>
        </div>
    </form>
</div>

<div id="groupResourcesDialog" class="modal fade" tabindex="-1" role="dialog"
    aria-labelledby="groupResourcesDialogLabel" aria-hidden="true">
    <form id="groupResourcesForm" method="post">
        <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="groupResourcesDialogLabel">{translate key=AddResources} <span class="group-dialog-name fw-normal text-body-secondary"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{translate key=Close}"></button>
                </div>
                <div class="group-resources-toolbar d-flex flex-wrap flex-shrink-0 align-items-center gap-2 px-3 py-2 border-bottom">
                    <label for="groupResourcesSearch" class="visually-hidden">{translate key=SearchResources}</label>
                    <input type="search" id="groupResourcesSearch" class="form-control form-control-sm flex-fill w-auto"
                        placeholder="{translate key=SearchResources}" autocomplete="off" />
                    <div class="btn-group btn-group-sm" role="group" aria-label="{translate key=Filter}">
                        <input type="radio" class="btn-check" name="groupResourcesFilter" id="groupResourcesFilterAll"
                            value="all" autocomplete="off" checked />
                        <label class="btn btn-outline-primary" for="groupResourcesFilterAll">{translate key=All}</label>
                        <input type="radio" class="btn-check" name="groupResourcesFilter" id="groupResourcesFilterSelected"
                            value="selected" autocomplete="off" />
                        <label class="btn btn-outline-primary" for="groupResourcesFilterSelected">{translate key=Selected}</label>
                        <input type="radio" class="btn-check" name="groupResourcesFilter"
                            id="groupResourcesFilterNotSelected" value="not-selected" autocomplete="off" />
                        <label class="btn btn-outline-primary"
                            for="groupResourcesFilterNotSelected">{translate key=NotSelected}</label>
                    </div>
                    <span class="small text-body-secondary ms-auto" id="groupResourcesCount"></span>
                </div>
                <div class="modal-body group-resources-body">
                    <div class="group-resources-list d-grid row-gap-1 column-gap-2" id="groupResourcesList"></div>
                    <div role="status">
                        <p class="small text-body-secondary mt-2 d-none" id="groupResourcesEmpty">
                            {translate key=NoResultsFound}</p>
                    </div>
                </div>
                <div class="modal-footer">
                    {cancel_button}
                    {update_button submit=true}
                </div>
            </div>
        </div>
    </form>
</div>

<div id="moveGroupDialog" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="moveGroupDialogLabel"
    aria-hidden="true">
    <form id="moveGroupForm" method="post">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="moveGroupDialogLabel">{translate key=Move} <span class="group-dialog-name fw-normal text-body-secondary"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{translate key=Close}"></button>
                </div>
                <div class="modal-body">
                    <label for="moveGroupParent" class="form-label fw-bold">{translate key=ResourceGroups}</label>
                    <select id="moveGroupParent" class="form-select"></select>
                </div>
                <div class="modal-footer">
                    {cancel_button}
                    {update_button submit=true}
                </div>
            </div>
        </div>
    </form>
</div>

{csrf_token}

{include file="javascript-includes.tpl"}
{jsfile src="ajax-helpers.js"}
{jsfile src="admin/resource-groups.js"}
{vendor_js src="jqtree/1.8.11/js/tree.jquery.js"}

<script type="text/javascript">
    $(document).ready(function() {
        var actions = {
            addResource: '{ManageResourceGroupsActions::AddResource}',
            removeResource: '{ManageResourceGroupsActions::RemoveResource}',
            moveNode: '{ManageResourceGroupsActions::MoveNode}'
        };

        var groupOptions = {
            submitUrl: '{$smarty.server.SCRIPT_NAME}',
            actions: actions,
            renameText: '{translate key=Rename|escape:'javascript'}',
            addChildText: '{translate key=AddGroup|escape:'javascript'}',
            deleteText: '{translate key=Delete|escape:'javascript'}',
            addResourcesText: '{translate key=AddResources|escape:'javascript'}',
            editText: '{translate key=Edit|escape:'javascript'}',
            resourcesText: '{translate key=Resources|escape:'javascript'}',
            groupsText: '{translate key=Groups|escape:'javascript'}',
            notInAnyGroupText: '{translate key=NotInAnyGroup|escape:'javascript'}',
            moveText: '{translate key=Move|escape:'javascript'}',
            topLevelText: '{translate key=TopLevelGroup|escape:'javascript'}',
            removeText: '{translate key=Remove|escape:'javascript'}',
            showHideText: '{translate key=ShowHide|escape:'javascript'}',
            selectedText: '{translate key=Selected|escape:'javascript'}',
            saveErrorText: '{translate key=ResourceGroupSaveError|escape:'javascript'}',
            refreshText: '{translate key=Refresh|escape:'javascript'}'
        };

        var groupManagement = new ResourceGroupManagement(groupOptions);
        groupManagement.init({$ResourceGroups});
    });
</script>

{include file='globalfooter.tpl'}
