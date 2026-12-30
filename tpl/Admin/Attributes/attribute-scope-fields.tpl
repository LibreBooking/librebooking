{* Who sees and changes the attribute and when it is collected; attributes.js fills the cases and level options. *}
<div class="row g-3 mt-0">
    <div class="col-lg-6 form-group">
        <label class="fw-bold" for="{$prefix}AttributeViewLevel">{translate key=AttributeWhoCanSee}</label>
        <select {formname key=ATTRIBUTE_VIEW_LEVEL} id="{$prefix}AttributeViewLevel" class="attributeViewLevel form-select form-select-sm"></select>
    </div>

    <div class="col-lg-6 form-group">
        <label class="fw-bold" for="{$prefix}AttributeEditLevel">{translate key=AttributeWhoCanChange}</label>
        <select {formname key=ATTRIBUTE_EDIT_LEVEL} id="{$prefix}AttributeEditLevel" class="attributeEditLevel form-select form-select-sm"></select>
    </div>

    <div class="attributeScope col-12 form-group">
        <label class="fw-bold" for="{$prefix}AttributeAsk">{translate key=AttributeCollectThisField}</label>
        <select {formname key=ATTRIBUTE_ASK} id="{$prefix}AttributeAsk" class="attributeAsk form-select form-select-sm">
            <option value="always">{translate key=AttributeCollectAlways}</option>
            <option value="when">{translate key=AttributeCollectOnlyWhen}</option>
        </select>
        <div class="scopeCases mt-2"></div>
        <button type="button" class="addCase btn btn-link btn-sm px-0">{translate key=AttributeAddCase}</button>
    </div>

    <div class="col-12">
        <p class="attributeScopeSummary form-text mb-0" aria-live="polite"></p>
    </div>
</div>

<div class="validationSummary alert alert-danger d-none mt-3">
    <ul></ul>
</div>
