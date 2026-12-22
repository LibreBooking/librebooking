<?php

require_once(ROOT_DIR . 'lib/WebService/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');

use LibreBooking\Application\Attribute\AttributeViewerAccess;

class ResourcesResponse extends RestResponse
{
    /**
     * @var array|ResourceResponse[]
     */
    public $resources;

    /**
     * @param IRestServer $server
     * @param array|BookableResource[] $resources
     * @param IEntityAttributeList $attributes
     * @param UserSession|null $viewer who asks
     */
    public function __construct(IRestServer $server, $resources, $attributes, ?UserSession $viewer)
    {
        $viewerAccess = new AttributeViewerAccess();
        foreach ($resources as $resource) {
            $this->resources[] = new ResourceResponse(
                server: $server,
                resource: $resource,
                attributes: $attributes,
                viewer: $viewerAccess->forResource(viewer: $viewer, resource: $resource),
            );
        }
    }

    public static function Example()
    {
        return new ExampleResourcesResponse();
    }
}

class ExampleResourcesResponse extends ResourcesResponse
{
    public function __construct()
    {
        $this->resources = [ResourceResponse::Example()];
    }
}
