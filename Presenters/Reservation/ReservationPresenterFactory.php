<?php

require_once(ROOT_DIR . 'Presenters/Reservation/ReservationSavePresenter.php');
require_once(ROOT_DIR . 'Presenters/Reservation/ReservationUpdatePresenter.php');
require_once(ROOT_DIR . 'Presenters/Reservation/ReservationDeletePresenter.php');
require_once(ROOT_DIR . 'Presenters/Reservation/ReservationCheckinPresenter.php');
require_once(ROOT_DIR . 'Presenters/Reservation/ReservationWaitlistPresenter.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');

use LibreBooking\Application\Attribute\ReservationAttributeAccess;

interface IReservationPresenterFactory
{
    /**
     * @param IReservationSavePage $savePage
     * @param UserSession $userSession
     * @return ReservationSavePresenter
     */
    public function Create(IReservationSavePage $savePage, UserSession $userSession);

    /**
     * @param IReservationUpdatePage $updatePage
     * @param UserSession $userSession
     * @return ReservationUpdatePresenter
     */
    public function Update(IReservationUpdatePage $updatePage, UserSession $userSession);

    /**
     * @param IReservationDeletePage $deletePage
     * @param UserSession $userSession
     * @return ReservationDeletePresenter
     */
    public function Delete(IReservationDeletePage $deletePage, UserSession $userSession);

    /**
     * @param IReservationApprovalPage $approvePage
     * @param UserSession $userSession
     * @return ReservationApprovalPresenter
     */
    public function Approve(IReservationApprovalPage $approvePage, UserSession $userSession);

    /**
     * @param IReservationWaitlistPage $page
     * @param UserSession $userSession
     * @return ReservationWaitlistPresenter
     */
    public function JoinWaitlist(IReservationWaitlistPage $page, UserSession $userSession);

    /**
     * @param IReservationCheckinPage $page
     * @param UserSession $userSession
     * @return ReservationCheckinPresenter
     */
    public function Checkin(IReservationCheckinPage $page, UserSession $userSession);
}

class ReservationPresenterFactory implements IReservationPresenterFactory
{
    public function Create(IReservationSavePage $savePage, UserSession $userSession)
    {
        $persistenceFactory = new ReservationPersistenceFactory();
        $resourceRepository = new ResourceRepository();
        $scheduleRepository = new ScheduleRepository();
        $reservationAction = ReservationAction::Create;
        $persistenceService = $persistenceFactory->CreateAddService();
        $handler = ReservationHandler::Create(
            reservationAction: $reservationAction,
            persistenceService: $persistenceService,
            session: $userSession
        );

        return new ReservationSavePresenter(
            page: $savePage,
            handler: $handler,
            resourceRepository: $resourceRepository,
            scheduleRepository: $scheduleRepository,
            userSession: $userSession,
            attributeService: new AttributeService(new AttributeRepository()),
            attributeAccess: new ReservationAttributeAccess(userRepository: new UserRepository()),
        );
    }

    public function Update(IReservationUpdatePage $updatePage, UserSession $userSession)
    {
        $persistenceFactory = new ReservationPersistenceFactory();
        $resourceRepository = new ResourceRepository();
        $scheduleRepository = new ScheduleRepository();
        $reservationAction = ReservationAction::Update;
        $persistenceService = $persistenceFactory->CreateUpdateService();
        $handler = ReservationHandler::Create(
            reservationAction: $reservationAction,
            persistenceService: $persistenceService,
            session: $userSession
        );

        return new ReservationUpdatePresenter(
            page: $updatePage,
            persistenceService: $persistenceService,
            handler: $handler,
            resourceRepository: $resourceRepository,
            scheduleRepository: $scheduleRepository,
            userSession: $userSession,
            attributeService: new AttributeService(new AttributeRepository()),
            attributeAccess: new ReservationAttributeAccess(userRepository: new UserRepository()),
        );
    }

    public function Delete(IReservationDeletePage $deletePage, UserSession $userSession)
    {
        $persistenceFactory = new ReservationPersistenceFactory();

        $deleteAction = ReservationAction::Delete;

        $persistenceService = $persistenceFactory->CreateDeleteService();
        $handler = ReservationHandler::Create(
            reservationAction: $deleteAction,
            persistenceService: $persistenceService,
            session: $userSession
        );
        return new ReservationDeletePresenter(
            $deletePage,
            $persistenceService,
            $handler,
            $userSession
        );
    }

    public function Approve(IReservationApprovalPage $approvePage, UserSession $userSession)
    {
        $persistenceFactory = new ReservationPersistenceFactory();

        $approveAction = ReservationAction::Approve;

        $persistenceService = $persistenceFactory->CreateUpdateService();
        $handler = ReservationHandler::Create(
            reservationAction: $approveAction,
            persistenceService: $persistenceService,
            session: $userSession
        );

        $auth = new ReservationAuthorization(PluginManager::Instance()->LoadAuthorization());

        return new ReservationApprovalPresenter(
            $approvePage,
            $persistenceService,
            $handler,
            $auth,
            $userSession
        );
    }

    public function Checkin(IReservationCheckinPage $page, UserSession $userSession)
    {
        $persistenceFactory = new ReservationPersistenceFactory();

        $action = ReservationAction::Checkout;
        if ($page->GetAction() == ReservationAction::Checkin) {
            $action = ReservationAction::Checkin;
        }

        $persistenceService = $persistenceFactory->CreateUpdateService();
        $handler = ReservationHandler::Create(
            reservationAction: $action,
            persistenceService: $persistenceService,
            session: $userSession
        );

        return new ReservationCheckinPresenter(
            $page,
            $persistenceService,
            $handler,
            $userSession
        );
    }

    public function JoinWaitlist(IReservationWaitlistPage $page, UserSession $userSession)
    {
        return new ReservationWaitlistPresenter($page, $userSession, new ReservationWaitlistRepository());
    }
}
