<?php

require_once(ROOT_DIR . 'lib/WebService/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');
require_once(ROOT_DIR . 'WebServices/Responses/CustomAttributes/CustomAttributesResponse.php');

use LibreBooking\Domain\Attribute\AttributeCategory;

class AttributesWebService
{
    /**
     * @var IRestServer
     */
    private $server;

    /**
     * @var IAttributeService
     */
    private $attributeService;

    public function __construct(IRestServer $server, IAttributeService $attributeService)
    {
        $this->server = $server;
        $this->attributeService = $attributeService;
    }

    /**
     * @name GetCategoryAttributes
     * @description Gets all custom attribute definitions for the requested category
     * Categories are RESERVATION = 1, USER = 2, RESOURCE = 4, RESOURCE_TYPE = 5
     * Each definition has a type (1 single line, 2 multi line, 3 select list, 4 checkbox, 5 datetime), a description,
     * a viewLevel and an editLevel (everyone, owner or admin) and a scope: a list of cases, each a list of {dimension, ids} conditions.
     * An empty scope means everywhere. The old fields appliesToIds, adminOnly, isPrivate, secondaryCategoryId and secondaryEntityIds
     * are still returned, but the scope fields among them are only filled when the scope is a single case.
     * @response CustomAttributesResponse
     * @return void
     * @param int $categoryId
     */
    public function GetAttributes(int $categoryId)
    {
        $category = AttributeCategory::tryFrom($categoryId);
        $attributes = $category === null ? [] : $this->attributeService->GetByCategory($category);

        $this->server->WriteResponse(new CustomAttributesResponse($this->server, $attributes));
    }

    /**
     * @name GetAttribute
     * @description Gets the custom attribute definition for the requested attribute
     * Types are 1 (single line), 2 (multi line), 3 (select list), 4 (checkbox), 5 (datetime) and categories 1 (reservation), 2 (user), 4 (resource), 5 (resource type).
     * The definition has a description, a viewLevel and an editLevel (everyone, owner or admin) and a scope: a list of cases, each a list of {dimension, ids} conditions.
     * An empty scope means everywhere. The old fields appliesToIds, adminOnly, isPrivate, secondaryCategoryId and secondaryEntityIds
     * are still returned, but the scope fields among them are only filled when the scope is a single case.
     * @response CustomAttributeDefinitionResponse
     * @return void
     * @param int $attributeId
     */
    public function GetAttribute(int $attributeId)
    {
        $attribute = $this->attributeService->GetById($attributeId);

        if ($attribute != null) {
            $this->server->WriteResponse(new CustomAttributeDefinitionResponse($this->server, $attribute));
        } else {
            $this->server->WriteResponse(RestResponse::NotFound(), RestResponse::NOT_FOUND_CODE);
        }
    }
}
