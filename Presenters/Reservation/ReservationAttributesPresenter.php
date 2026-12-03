<?php

require_once(ROOT_DIR . 'Pages/Ajax/ReservationAttributesPage.php');

require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Authorization/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/namespace.php');

class ReservationAttributesPresenter
{
    /**
     * @var IReservationAttributesPage
     */
    private $page;

    /**
     * @var IAttributeService
     */
    private $attributeService;

    /**
     * @var IAuthorizationService
     */
    private $authorizationService;

    /**
     * @var IPrivacyFilter
     */
    private $privacyFilter;

    /**
     * @var IReservationViewRepository
     */
    private $reservationViewRepository;

    private IReservationVisibility $reservationVisibility;

    private IReservationAuthorization $reservationAuthorization;

    public function __construct(
        IReservationAttributesPage $page,
        IAttributeService $attributeService,
        IAuthorizationService $authorizationService,
        IPrivacyFilter $privacyFilter,
        IReservationViewRepository $reservationViewRepository,
        IReservationVisibility $reservationVisibility,
        IReservationAuthorization $reservationAuthorization
    ) {
        $this->reservationAuthorization = $reservationAuthorization;
        $this->page = $page;
        $this->attributeService = $attributeService;
        $this->authorizationService = $authorizationService;
        $this->privacyFilter = $privacyFilter;
        $this->reservationViewRepository = $reservationViewRepository;
        $this->reservationVisibility = $reservationVisibility;
    }

    public function PageLoad(UserSession $userSession)
    {
        $hideReservations = !Configuration::Instance()->GetKey(ConfigKeys::PRIVACY_VIEW_RESERVATIONS, new BooleanConverter());
        $hideDetails = Configuration::Instance()->GetKey(ConfigKeys::PRIVACY_HIDE_RESERVATION_DETAILS, new BooleanConverter());
        if (($hideReservations || $hideDetails) && !$userSession->IsLoggedIn()) {
            return;
        }
        $requestedUserId = $this->page->GetRequestedUserId();
        $requestedReferenceNumber = $this->page->GetRequestedReferenceNumber();
        $resourceIds = $this->page->GetRequestedResourceIds();

        $reservationView = new ReservationView();
        $canViewDetails = true;

        if (!empty($requestedReferenceNumber)) {
            $reservationView = $this->reservationViewRepository->GetReservationForEditing($requestedReferenceNumber);
            // The owner comes from the reservation: the request must not be
            // able to name the viewer as the owner.
            $ownerId = $reservationView->OwnerId;
            // The privacy settings do not cover resource permissions.
            $canViewDetails = $this->reservationVisibility->CanView(reservation: $reservationView, user: $userSession)
                && $this->privacyFilter->CanViewDetails(
                    currentUser: $userSession,
                    reservationView: $reservationView,
                    ownerId: $ownerId
                );

            // The edit form asks again when the owner or the resources are
            // changed. Only someone who can edit the reservation may ask for
            // the attributes of other resources, and of another user only if
            // they can also book for the owner.
            $canEdit = $canViewDetails && $this->CanEdit(reservationView: $reservationView, userSession: $userSession);
            if (!$canEdit) {
                $resourceIds = [];
            }
            if (!$canEdit || !$this->CanReserveFor(userSession: $userSession, requestedUserId: $ownerId)) {
                $requestedUserId = $ownerId;
            }
        }

        $attributes = [];

        if ($canViewDetails) {
            $attributes = $this->attributeService->GetReservationAttributes($userSession, $reservationView, $requestedUserId, $resourceIds);
        }

        $this->page->SetAttributes($attributes);
    }

    private function CanEdit(ReservationView $reservationView, UserSession $userSession): bool
    {
        return (bool)$this->reservationAuthorization->CanEdit(
            reservationView: $reservationView,
            currentUser: $userSession
        );
    }

    /**
     * @param UserSession $userSession
     * @param $requestedUserId
     * @return bool
     */
    private function CanReserveFor(UserSession $userSession, $requestedUserId)
    {
        return $userSession->UserId == $requestedUserId || $this->authorizationService->CanReserveFor($userSession, $requestedUserId);
    }
}
