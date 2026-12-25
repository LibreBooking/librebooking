<?php

require_once(ROOT_DIR . 'lib/WebService/namespace.php');
require_once(ROOT_DIR . 'WebServices/Responses/CustomAttributes/CustomAttributeResponse.php');

use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeSubject;

class AccountResponse extends RestResponse
{
    public $userId;
    public $firstName;
    public $lastName;
    public $emailAddress;
    public $userName;
    public $language;
    public $timezone;
    public $phone;
    public $organization;
    public $position;
    /** @var array|CustomAttributeResponse[] */
    public $customAttributes = [];
    public $icsUrl;

    /**
     * @param AccessContext $viewer who asks, for this account
     */
    public function __construct(IRestServer $server, User $user, IEntityAttributeList $attributeList, AccessContext $viewer)
    {
        $this->userId = $user->Id();
        $this->firstName = $user->FirstName();
        $this->lastName = $user->LastName();
        $this->userName = $user->Username();
        $this->phone = $user->GetAttribute(UserAttribute::Phone);
        $this->organization = $user->GetAttribute(UserAttribute::Organization);
        $this->position = $user->GetAttribute(UserAttribute::Position);
        $this->timezone = $user->Timezone();
        $this->language = $user->Language();
        $this->emailAddress = $user->EmailAddress();
        $attributeValues = $attributeList->GetAttributes(
            entityId: $this->userId,
            viewer: $viewer,
            subject: $user->AttributeSubject()
        );

        $i = 0;
        foreach ($attributeValues as $av) {
            $this->customAttributes[] = new CustomAttributeResponse(server: $server, id: $av['definition']->Id(), label: $av['definition']->Label(), value: $av['value']);
            $i++;
        }

        if ($user->GetIsCalendarSubscriptionAllowed()) {
            $url = new CalendarSubscriptionUrl($user->GetPublicId(), null, null);
            $this->icsUrl = $url->__toString();
        }

        $this->AddService(
            server: $server,
            serviceName: WebServices::GetAccount,
            params: [WebServiceParams::UserId => $this->userId]
        );
        $this->AddService(
            server: $server,
            serviceName: WebServices::UpdateAccount,
            params: [WebServiceParams::UserId => $this->userId]
        );
        $this->AddService(
            server: $server,
            serviceName: WebServices::UpdateAccountPassword,
            params: [WebServiceParams::UserId => $this->userId]
        );
    }

    public static function Example()
    {
        return new ExampleAccountResponse();
    }
}

class ExampleAccountResponse extends AccountResponse
{
    public function __construct()
    {
        $this->emailAddress = 'email@address.com';
        $this->timezone = Configuration::Instance()->GetDefaultTimezone();
        $this->language = Configuration::Instance()->GetKey(ConfigKeys::DEFAULT_LANGUAGE);
        $this->userId = 1;
        $this->position = 'position';
        $this->organization = 'organization';
        $this->phone = 'phone';
        $this->lastName = 'last';
        $this->firstName = 'first';
        $this->userName = 'username';
        $this->customAttributes = [CustomAttributeResponse::Example()];
        $this->icsUrl = 'webcal://path-to-calendar';
    }
}
