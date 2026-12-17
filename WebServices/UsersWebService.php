<?php

require_once(ROOT_DIR . 'lib/WebService/namespace.php');
require_once(ROOT_DIR . 'lib/Application/User/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');
require_once(ROOT_DIR . 'WebServices/Responses/UsersResponse.php');
require_once(ROOT_DIR . 'WebServices/Responses/UserResponse.php');

use LibreBooking\Application\Attribute\AttributeViewerAccess;
use LibreBooking\Domain\Attribute\AttributeCategory;

class UsersWebService
{
    /**
     * @var IRestServer
     */
    private $server;

    /**
     * @var IUserRepositoryFactory
     */
    private $repositoryFactory;

    /**
     * @var IAttributeService
     */
    private $attributeService;

    public function __construct(
        IRestServer $server,
        IUserRepositoryFactory $repositoryFactory,
        IAttributeService $attributeService
    ) {
        $this->server = $server;
        $this->repositoryFactory = $repositoryFactory;
        $this->attributeService = $attributeService;
    }

    /**
     * @name GetAllUsers
     * @description Loads all users that the current user can see.
     * Optional query string parameters: username, email, firstName, lastName, phone, organization, position and any custom attributes.
     * If searching on custom attributes, the query string parameter has to be in the format att#=value.
     * For example, Users/?att1=ExpectedAttribute1Value
     * @response UsersResponse
     * @return void
     */
    public function GetUsers()
    {
        $attributes = $this->attributeService->GetByCategory(AttributeCategory::User->value);
        $filter = $this->GetUserFilter($attributes);

        $repository = $this->repositoryFactory->Create($this->server->GetSession());
        $data = $repository->GetList(null, null, null, null, $filter->GetFilter(), AccountStatus::ACTIVE);

        $usersResponse = new UsersResponse(
            server: $this->server,
            users: $data->Results(),
            attributes: $attributes,
            viewer: $this->server->GetSession(),
        );

        unset($data);


        $this->server->WriteResponse($usersResponse);
    }

    /**
     * @name GetUser
     * @description Loads the requested user by Id
     * @response UserResponse
     * @param int $userId
     * @return void
     */
    public function GetUser(int $userId)
    {
        $responseCode = RestResponse::OK_CODE;

        $hideUsers = Configuration::Instance()->GetKey(
            ConfigKeys::PRIVACY_HIDE_USER_DETAILS,
            new BooleanConverter()
        );
        $userSession = $this->server->GetSession();

        $repository = $this->repositoryFactory->Create($userSession);
        $user = $repository->LoadById($userId);

        $loadedUserId = $user->Id();
        if (empty($loadedUserId)) {
            $this->server->WriteResponse(RestResponse::NotFound(), RestResponse::NOT_FOUND_CODE);
            return;
        }

        $attributes = $this->attributeService->GetAttributes(AttributeCategory::User->value, [$userId]);
        $viewer = (new AttributeViewerAccess())->forUser(viewer: $userSession, userId: $userId);

        if ($userId == $userSession->UserId || !$hideUsers || $userSession->IsAdmin) {
            $response = new UserResponse(server: $this->server, user: $user, attributes: $attributes, viewer: $viewer);
        } else {
            $me = $repository->LoadById($userSession->UserId);

            if ($me->IsAdminFor($user)) {
                $response = new UserResponse(server: $this->server, user: $user, attributes: $attributes, viewer: $viewer);
            } else {
                $response = RestResponse::Unauthorized();
                $responseCode = RestResponse::UNAUTHORIZED_CODE;
            }
        }

        $this->server->WriteResponse($response, $responseCode);
    }

    /**
     * A filter on an attribute whose values the caller may not see for every
     * user is ignored, so that such values cannot be probed.
     *
     * @param CustomAttribute[] $attributes
     * @return UserFilter
     */
    private function GetUserFilter($attributes)
    {
        $offered = AttributeFilter::Offered(definitions: $attributes, viewer: AttributeViewerAccess::forEveryEntity(viewer: $this->server->GetSession()));
        $attributeValues = [];
        foreach ($offered as $attribute) {
            $attributeValue = $this->server->GetQueryString(WebServiceQueryStringKeys::ATTRIBUTE_PREFIX . $attribute->Id());
            if (is_string($attributeValue)) {
                $attributeValues[(int) $attribute->Id()] = $attributeValue;
            }
        }

        $filter = new UserFilter(
            username: $this->server->GetQueryString(WebServiceQueryStringKeys::USERNAME),
            email: $this->server->GetQueryString(WebServiceQueryStringKeys::EMAIL),
            firstName: $this->server->GetQueryString(WebServiceQueryStringKeys::FIRST_NAME),
            lastName: $this->server->GetQueryString(WebServiceQueryStringKeys::LAST_NAME),
            phone: $this->server->GetQueryString(WebServiceQueryStringKeys::PHONE),
            organization: $this->server->GetQueryString(WebServiceQueryStringKeys::ORGANIZATION),
            position: $this->server->GetQueryString(WebServiceQueryStringKeys::POSITION),
            attributeValues: $attributeValues,
            attributeDefinitions: $offered
        );

        return $filter;
    }
}
