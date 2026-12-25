<?php

require_once(ROOT_DIR . 'lib/WebService/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');
require_once(ROOT_DIR . 'WebServices/Controllers/AttributeSaveController.php');
require_once(ROOT_DIR . 'WebServices/Responses/CustomAttributes/CustomAttributeCreatedResponse.php');
require_once(ROOT_DIR . 'WebServices/Requests/CustomAttributes/CustomAttributeRequest.php');

class AttributesWriteWebService
{
    /**
     * @var IRestServer
     */
    private $server;

    public function __construct(IRestServer $server, private readonly IAttributeSaveController $attributeController)
    {
        $this->server = $server;
    }

    /**
     * @name CreateCustomAttribute
     * @description Creates a new custom attribute.
     * Allowed values for type: 1 (single line), 2 (multi line), 3 (select list), 4 (checkbox), 5 (datetime)
     * Allowed values for categoryId: 1 (reservation), 2 (user), 4 (resource), 5 (resource type)
     * scope is a list of cases, each a list of conditions {dimension, ids}. The attribute applies when any case does, and a case applies when all its conditions do. A list of conditions is read as one case, an empty list means everywhere.
     * Dimensions are user, group, resource, resource_type and schedule. A category allows: user (user, group), resource (resource, resource_type, schedule), resource type (resource_type), reservation (user, group, resource, resource_type, schedule). A case has at most one condition per dimension.
     * viewLevel (everyone, owner or admin) is who sees the value and editLevel (owner or admin) is who changes it. The edit level is never less strict than the view level.
     * The old fields appliesToIds, adminOnly, isPrivate, secondaryCategoryId and secondaryEntityIds still work, but cannot be sent together with scope, viewLevel or editLevel. appliesToIds is for category 2, 4 and 5, secondaryCategoryId and secondaryEntityIds for category 1. They replace the whole scope with one case.
     * @request CustomAttributeRequest
     * @response CustomAttributeCreatedResponse
     * @return void
     */
    public function Create()
    {
        /** @var CustomAttributeRequest $request */
        $request = $this->server->GetRequest();

        Log::Debug('AttributesWriteWebService.Create() User=%s, Request=%s', $this->server->GetSession()->UserId, json_encode($request));

        $result = $this->attributeController->Create($request, $this->server->GetSession());

        if ($result->WasSuccessful()) {
            Log::Debug('AttributesWriteWebService.Create() - Attribute Created. AttributeId=%s', $result->AttributeId());

            $this->server->WriteResponse(new CustomAttributeCreatedResponse($this->server, $result->AttributeId()), RestResponse::CREATED_CODE);
        } else {
            Log::Debug('AttributesWriteWebService.Create() - Create Failed.');

            $this->server->WriteResponse(new FailedResponse($result->Errors()), RestResponse::BAD_REQUEST_CODE);
        }
    }

    /**
     * @name UpdateCustomAttribute
     * @description Updates an existing custom attribute.
     * Only the fields in the request change, the others keep their stored value. The type and the category cannot change: leave them out or send the stored values.
     * An empty list or text clears a field. The scope, and the levels with the old fields, are described below.
     * Allowed values for type: 1 (single line), 2 (multi line), 3 (select list), 4 (checkbox), 5 (datetime)
     * Allowed values for categoryId: 1 (reservation), 2 (user), 4 (resource), 5 (resource type)
     * scope is a list of cases, each a list of conditions {dimension, ids}. The attribute applies when any case does, and a case applies when all its conditions do. A list of conditions is read as one case, an empty list means everywhere.
     * Dimensions are user, group, resource, resource_type and schedule. A category allows: user (user, group), resource (resource, resource_type, schedule), resource type (resource_type), reservation (user, group, resource, resource_type, schedule). A case has at most one condition per dimension.
     * viewLevel (everyone, owner or admin) is who sees the value and editLevel (owner or admin) is who changes it. The edit level is never less strict than the view level.
     * The old fields appliesToIds, adminOnly, isPrivate, secondaryCategoryId and secondaryEntityIds still work, but cannot be sent together with scope, viewLevel or editLevel. appliesToIds is for category 2, 4 and 5, secondaryCategoryId and secondaryEntityIds for category 1. They replace the whole scope with one case. An old field sent with the value the attribute already has changes nothing. Old scope fields cannot change a scope they cannot express (several cases, or other conditions): send scope instead.
     * @request CustomAttributeRequest
     * @response CustomAttributeUpdatedResponse
     * @param int $attributeId
     * @return void
     */
    public function Update(int $attributeId)
    {
        /** @var CustomAttributeRequest $request */
        $request = $this->server->GetRequest();

        Log::Debug('AttributesWriteWebService.Update() User=%s, AttributeId=%s, Request=%s', $this->server->GetSession()->UserId, $attributeId, json_encode($request));

        $result = $this->attributeController->Update($attributeId, $request, $this->server->GetSession());

        if ($result->WasSuccessful()) {
            Log::Debug('AttributesWriteWebService.Update() - Attribute Updated. AttributeId=%s', $result->AttributeId());

            $this->server->WriteResponse(new CustomAttributeUpdatedResponse($this->server, $result->AttributeId()), RestResponse::CREATED_CODE);
        } else {
            Log::Debug('AttributesWriteWebService.Update() - Update Failed.');

            if ($result->IsNotFound()) {
                $this->server->WriteResponse(RestResponse::NotFound(), RestResponse::NOT_FOUND_CODE);

                return;
            }

            $this->server->WriteResponse(new FailedResponse($result->Errors()), RestResponse::BAD_REQUEST_CODE);
        }
    }

    /**
     * @name DeleteCustomAttribute
     * @description Deletes an existing custom attribute
     * @response DeletedResponse
     * @param int $attributeId
     * @return void
     */
    public function Delete(int $attributeId)
    {
        Log::Debug('AttributesWriteWebService.Delete() AttributeId=%s, UserId=%s', $attributeId, $this->server->GetSession()->UserId);

        $result = $this->attributeController->Delete($attributeId, $this->server->GetSession());

        if ($result->WasSuccessful()) {
            Log::Debug('AttributesWriteWebService.Delete() - Attribute Deleted. AttributeId=%s', $result->AttributeId());

            $this->server->WriteResponse(new DeletedResponse(), RestResponse::OK_CODE);
        } else {
            Log::Debug('AttributesWriteWebService.Delete() - Attribute Delete Failed.');

            $this->server->WriteResponse(new FailedResponse($result->Errors()), RestResponse::BAD_REQUEST_CODE);
        }
    }
}
