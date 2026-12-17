<?php

require_once(ROOT_DIR . 'Presenters/Reservation/ReservationAttributesPrintPresenter.php');

use LibreBooking\Domain\Attribute\AttributeType;

interface IReservationAttributesPrintPage
{
    /**
     * @return int
     */
    public function GetRequestedUserId();

    /**
     * @return string
     */
    public function GetRequestedReferenceNumber();

    /**
     * @param list<array{definition: CustomAttribute, value: ?string}> $attributes
     */
    public function SetAttributes($attributes);

    /**
     * @return int[]
     */
    public function GetRequestedResourceIds();
}

class ReservationAttributesPrintPage extends Page implements IReservationAttributesPrintPage
{
    /**
     * @var ReservationAttributesPrintPresenter
     */
    private $presenter;

    public function __construct()
    {
        parent::__construct();

        // the configured plugin, as on the reservation page and the calendar export
        $authorizationService = PluginManager::Instance()->LoadAuthorization();
        $reservationAuthorization = new ReservationAuthorization(authorizationService: $authorizationService);
        $this->presenter = new ReservationAttributesPrintPresenter(
            page: $this,
            attributeService: new AttributeService(attributeRepository: new AttributeRepository()),
            authorizationService: $authorizationService,
            privacyFilter: new PrivacyFilter(reservationAuthorization: $reservationAuthorization),
            reservationViewRepository: new ReservationViewRepository(),
            reservationVisibility: new ReservationVisibility(reservationAuthorization: $reservationAuthorization),
            reservationAuthorization: $reservationAuthorization
        );
    }

    public function PageLoad()
    {
        $userSession = ServiceLocator::GetServer()->GetUserSession();
        $this->presenter->PageLoad($userSession);
        $this->Set('ReadOnly', BooleanConverter::ConvertValue($this->GetIsReadOnly()));
        $this->Set('CustomAttributeTypeDateTime', AttributeType::DateTime->value);
        header('Content-Type: application/json');
        $this->Display('Ajax/reservation/reservation_attributes_print.tpl');
    }

    /**
     * @param list<array{definition: CustomAttribute, value: ?string}> $attributes
     */
    public function SetAttributes($attributes)
    {
        $this->Set('Attributes', $attributes);
    }

    /**
     * @return int
     */
    public function GetRequestedUserId()
    {
        return (int)$this->GetQuerystring(QueryStringKeys::USER_ID);
    }

    /**
     * @return int[]
     */
    public function GetRequestedResourceIds()
    {
        $resourceIds = $this->GetQuerystring(QueryStringKeys::RESOURCE_ID);
        if (is_array($resourceIds)) {
            return $resourceIds;
        }

        return [];
    }

    /**
     * @return string
     */
    public function GetRequestedReferenceNumber()
    {
        return $this->GetQuerystring(QueryStringKeys::REFERENCE_NUMBER);
    }

    private function GetIsReadOnly()
    {
        return $this->GetQuerystring(QueryStringKeys::READ_ONLY);
    }
}
