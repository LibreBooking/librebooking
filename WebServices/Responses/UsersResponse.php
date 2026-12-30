<?php

require_once(ROOT_DIR . 'lib/WebService/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');
require_once(ROOT_DIR . 'WebServices/Responses/UserItemResponse.php');

use LibreBooking\Application\Attribute\AttributeViewerAccess;

class UsersResponse extends RestResponse
{
    /**
     * @var array|UserItemResponse[]
     */
    public $users = [];

    /**
     * @param IRestServer $server
     * @param array|UserItemView[] $users
     * @param CustomAttribute[] $attributes the user attributes
     * @param UserSession|null $viewer who asks
     */
    public function __construct(IRestServer $server, $users, array $attributes, ?UserSession $viewer)
    {
        $viewerAccess = new AttributeViewerAccess();
        foreach ($users as $user) {
            $this->users[] = new UserItemResponse(
                server: $server,
                user: $user,
                attributes: $attributes,
                viewer: $viewerAccess->forListedUser(viewer: $viewer, userId: (int) $user->Id, groupIds: array_map(callback: intval(...), array: $user->GroupIds)),
            );
        }
    }

    public static function Example()
    {
        return new ExampleUsersResponse();
    }
}

class ExampleUsersResponse extends UsersResponse
{
    public function __construct()
    {
        $this->users = [UserItemResponse::Example()];
    }
}
