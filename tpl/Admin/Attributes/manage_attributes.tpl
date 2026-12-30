{include file='globalheader.tpl' DataTable=true Select2=true}

<div id="page-manage-attributes" class="admin-page">
    <h1 class="border-bottom mb-3">{translate key=CustomAttributes}</h1>

    <div id="customAttributeHeader" class="card shadow mb-3">
        <div class="card-body">
            <label class="fw-bold" for="attributeCategory">{translate key=Category}: </label>
            <div class="input-group">
                <select id="attributeCategory" class="inline form-select">
                    <option value="{CustomAttributeCategory::RESERVATION}">{translate key=CategoryReservation}</option>
                    <option value="{CustomAttributeCategory::USER}">{translate key=User}</option>
                    <option value="{CustomAttributeCategory::RESOURCE}">{translate key=Resource}</option>
                    <option value="{CustomAttributeCategory::RESOURCE_TYPE}">{translate key=ResourceType}</option>
                </select>
                <a href="#" id="addAttributeButton" class="btn btn-primary"><i
                        class="bi bi-plus-circle-fill me-1 icon add"></i>{translate key=AddAttribute}</a>
            </div>
        </div>
    </div>

    <div class="modal fade" id="addAttributeDialog" tabindex="-1" role="dialog" aria-labelledby="addLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <form id="addAttributeForm" ajaxAction="{ManageAttributesActions::AddAttribute}" method="post">
                <input type="hidden" {formname key=ATTRIBUTE_CATEGORY} id="addCategory" value="" />

                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="addLabel">{translate key=AddAttribute}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-hidden="true"></button>
                    </div>
                    <div class="modal-body">
                        <div class="textBoxOptions">
                            <div class="row g-3">
                                <div class="col-lg-6 form-group">
                                    <label class="fw-bold" for="attributeType">{translate key=Type}</label>
                                    <select {formname key=ATTRIBUTE_TYPE} id="attributeType" class="form-select form-select-sm">
                                        <option value="{CustomAttributeTypes::SINGLE_LINE_TEXTBOX}">
                                            {translate key=$Types[CustomAttributeTypes::SINGLE_LINE_TEXTBOX]}</option>
                                        <option value="{CustomAttributeTypes::MULTI_LINE_TEXTBOX}">
                                            {translate key=$Types[CustomAttributeTypes::MULTI_LINE_TEXTBOX]}</option>
                                        <option value="{CustomAttributeTypes::SELECT_LIST}">
                                            {translate key=$Types[CustomAttributeTypes::SELECT_LIST]}</option>
                                        <option value="{CustomAttributeTypes::CHECKBOX}">
                                            {translate key=$Types[CustomAttributeTypes::CHECKBOX]}</option>
                                        <option value="{CustomAttributeTypes::DATETIME}">
                                            {translate key=$Types[CustomAttributeTypes::DATETIME]}</option>
                                    </select>
                                </div>
                                <div class="col-lg-6 attributeLabel form-group">
                                    <label class="fw-bold" for="ATTRIBUTE_LABEL">{translate key=DisplayLabel}<i
                                            class="bi bi-asterisk text-danger align-top form-control-feedback"
                                            style="font-size: 0.5rem;"></i></label>
                                    {textbox name=ATTRIBUTE_LABEL class="required has-feedback"}
                                </div>

                                <div class="col-12 attributeDescription form-group">
                                    <label class="fw-bold" for="ATTRIBUTE_DESCRIPTION">{translate key=Description}</label>
                                    <textarea class="form-control form-control-sm" {formname key=ATTRIBUTE_DESCRIPTION} id="ATTRIBUTE_DESCRIPTION" rows="3"></textarea>
                                </div>

                                <div class="col-lg-6 attributeValidationExpression form-group">
                                    <label class="fw-bold"
                                        for="ATTRIBUTE_VALIDATION_EXPRESSION">{translate key=ValidationExpression}</label>
                                    {textbox name=ATTRIBUTE_VALIDATION_EXPRESSION}
                                </div>

                                <div class="col-lg-6 attributePossibleValues form-group" style="display:none">
                                    <label class="fw-bold" for="ATTRIBUTE_POSSIBLE_VALUES">{translate key=PossibleValues} <span
                                            class="note fw-normal">({translate key=CommaSeparated})</span></label>
                                    {textbox name=ATTRIBUTE_POSSIBLE_VALUES class="required has-feedback"}
                                </div>

                                <div class="col-lg-3 attributeSortOrder form-group">
                                    <label class="fw-bold" for="ATTRIBUTE_SORT_ORDER">{translate key=SortOrder}</label>
                                    <input type="number" class="form-control form-control-sm" min="0" {formname key=ATTRIBUTE_SORT_ORDER}
                                        maxlength=3 id="ATTRIBUTE_SORT_ORDER" />
                                </div>

                                <div class="col-lg-3 attributeRequired form-group align-self-lg-end pb-lg-1">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" {formname key=ATTRIBUTE_IS_REQUIRED}
                                            id="attributeRequired" />
                                        <label class="form-check-label"
                                            for="attributeRequired">{translate key=Required}</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        {include file="Admin/Attributes/attribute-scope-fields.tpl" prefix="add"}
                    </div>
                    <div class="modal-footer">
                        {cancel_button}
                        {add_button}
                        {indicator}
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="editAttributeDialog" tabindex="-1" role="dialog" aria-labelledby="editLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <form id="editAttributeForm" ajaxAction="{ManageAttributesActions::UpdateAttribute}" method="post">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="editLabel">{translate key=EditAttribute}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-hidden="true"></button>
                    </div>
                    <div class="modal-body">
                        <div class="textBoxOptions">
                            <div class="row g-3">
                                <div class="col-lg-6 form-group">
                                    <label class="fw-bold">{translate key=Type}</label>
                                    <div>
                                        <span class='editAttributeType'
                                            id="editType{CustomAttributeTypes::SINGLE_LINE_TEXTBOX}">{translate key=$Types[CustomAttributeTypes::SINGLE_LINE_TEXTBOX]}</span>
                                        <span class='editAttributeType'
                                            id="editType{CustomAttributeTypes::MULTI_LINE_TEXTBOX}">{translate key=$Types[CustomAttributeTypes::MULTI_LINE_TEXTBOX]}</span>
                                        <span class='editAttributeType'
                                            id="editType{CustomAttributeTypes::SELECT_LIST}">{translate key=$Types[CustomAttributeTypes::SELECT_LIST]}</span>
                                        <span class='editAttributeType'
                                            id="editType{CustomAttributeTypes::CHECKBOX}">{translate key=$Types[CustomAttributeTypes::CHECKBOX]}</span>
                                        <span class='editAttributeType'
                                            id="editType{CustomAttributeTypes::DATETIME}">{translate key=$Types[CustomAttributeTypes::DATETIME]}</span>
                                    </div>
                                </div>
                                <div class="col-lg-6 form-group attributeLabel">
                                    <label class="fw-bold" for="editAttributeLabel">{translate key=DisplayLabel}<i
                                            class="bi bi-asterisk text-danger align-top form-control-feedback"
                                            style="font-size: 0.5rem;"></i></label>
                                    {textbox name=ATTRIBUTE_LABEL class="required has-feedback" id='editAttributeLabel'}
                                </div>

                                <div class="col-12 attributeDescription form-group">
                                    <label class="fw-bold" for="editAttributeDescription">{translate key=Description}</label>
                                    <textarea class="form-control form-control-sm" {formname key=ATTRIBUTE_DESCRIPTION} id="editAttributeDescription" rows="3"></textarea>
                                </div>

                                <div class="col-lg-6 form-group attributeValidationExpression">
                                    <label class="fw-bold"
                                        for="editAttributeRegex">{translate key=ValidationExpression}</label>
                                    {textbox name=ATTRIBUTE_VALIDATION_EXPRESSION id='editAttributeRegex'}
                                </div>

                                <div class="col-lg-6 form-group attributePossibleValues has-feedback" style="display:none">
                                    <label class="fw-bold" for="editAttributePossibleValues">{translate key=PossibleValues} <span
                                            class="note fw-normal">({translate key=CommaSeparated}
                                            )</span></label>
                                    {textbox name=ATTRIBUTE_POSSIBLE_VALUES class="required" id="editAttributePossibleValues"}
                                </div>

                                <div class="col-lg-3 form-group attributeSortOrder">
                                    <label class="fw-bold" for="editAttributeSortOrder">{translate key=SortOrder}</label>
                                    <input type="number" class="form-control form-control-sm" min="0" {formname key=ATTRIBUTE_SORT_ORDER}
                                        id="editAttributeSortOrder" />
                                </div>

                                <div class="col-lg-3 form-group attributeRequired align-self-lg-end pb-lg-1">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" {formname key=ATTRIBUTE_IS_REQUIRED}
                                            id='editAttributeRequired' />
                                        <label class="form-check-label"
                                            for="editAttributeRequired">{translate key=Required}</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        {include file="Admin/Attributes/attribute-scope-fields.tpl" prefix="edit"}
                    </div>
                    <div class="modal-footer">
                        {cancel_button}
                        {update_button}
                        {indicator}
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="deleteDialog" tabindex="-1" role="dialog" aria-labelledby="deleteLabel"
        aria-hidden="true">
        <div class="modal-dialog">
            <form id="deleteForm" ajaxAction="{ManageAttributesActions::DeleteAttribute}" method="post">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="deleteLabel">{translate key=Delete}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-hidden="true"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger">
                            {translate key=DeleteWarning}<br>
                            <strong>{translate key=DisplayLabel}: <span id="deleteAttributeLabel"></span></strong>
                        </div>
                    </div>
                    <div class="modal-footer">
                        {cancel_button}
                        {delete_button}
                        {indicator}
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow">
        <div class="card-body">
            <div id="attributeList">
            </div>
        </div>
    </div>

    {csrf_token}
    {indicator id="indicator"}

    <input type="hidden" id="activeId" value="" />
    {include file="javascript-includes.tpl" DataTable=true Select2=true}
    {jsfile src="ajax-helpers.js"}
    {jsfile src="admin/attributes.js"}

    <script type="text/javascript">
        $(document).ready(function() {
            var attributeOptions = {
                submitUrl: '{$smarty.server.SCRIPT_NAME}',
                changeCategoryUrl: '{$smarty.server.SCRIPT_NAME}?{QueryStringKeys::DATA_REQUEST}=attributes&{QueryStringKeys::ATTRIBUTE_CATEGORY}=',
                singleLine: '{CustomAttributeTypes::SINGLE_LINE_TEXTBOX}',
                multiLine: '{CustomAttributeTypes::MULTI_LINE_TEXTBOX}',
                selectList: '{CustomAttributeTypes::SELECT_LIST}',
                date: '{CustomAttributeTypes::DATETIME}',
                checkbox: '{CustomAttributeTypes::CHECKBOX}',
                categories: {
                    reservation: {CustomAttributeCategory::RESERVATION},
                    resource: {CustomAttributeCategory::RESOURCE},
                    user: {CustomAttributeCategory::USER},
                    resource_type: {CustomAttributeCategory::RESOURCE_TYPE}
                },
                resourcesUrl: 'manage_resources.php?{QueryStringKeys::DATA_REQUEST}=all',
                usersUrl: 'manage_users.php?{QueryStringKeys::DATA_REQUEST}=all',
                resourceTypesUrl: 'manage_resource_types.php?{QueryStringKeys::DATA_REQUEST}=all',
                groupsUrl: 'manage_groups.php?{QueryStringKeys::DATA_REQUEST}=all',
                schedulesUrl: 'manage_schedules.php?{QueryStringKeys::DATA_REQUEST}=all',
                texts: {$ScopeTexts}
            };

            var attributeManagement = new AttributeManagement(attributeOptions);
            attributeManagement.init();

            document.querySelectorAll('#page-manage-attributes [data-bs-toggle="tooltip"]').forEach(function(element) {
                new bootstrap.Tooltip(element);
            });
        });
    </script>
</div>
{include file='globalfooter.tpl'}
