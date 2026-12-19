<?php

use LibreBooking\Domain\Reservation\InsufficientCreditsException;

require_once(ROOT_DIR . 'lib/Config/namespace.php');
require_once(ROOT_DIR . 'lib/Server/namespace.php');
require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Domain/namespace.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/Persistence/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/Validation/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/Notification/namespace.php');

interface IReservationHandler
{
    /**
     * @param ReservationSeries|ExistingReservationSeries $reservationSeries
     * @param IReservationSaveResultsView $view
     * @return bool if the reservation was handled or not
     */
    public function Handle($reservationSeries, IReservationSaveResultsView $view);
}

class ReservationHandler implements IReservationHandler
{
    /**
     * @var IReservationPersistenceService
     */
    private $persistenceService;

    /**
     * @var IReservationValidationService
     */
    private $validationService;

    /**
     * @var IReservationNotificationService
     */
    private $notificationService;

    /**
     * @var IReservationRetryOptions
     */
    private $retryOptions;

    public function __construct(
        IReservationPersistenceService $persistenceService,
        IReservationValidationService $validationService,
        IReservationNotificationService $notificationService,
        IReservationRetryOptions $retryOptions,
        private readonly ?IReservationNotificationService $cancellationNotificationService = null
    ) {
        $this->persistenceService = $persistenceService;
        $this->validationService = $validationService;
        $this->notificationService = $notificationService;
        $this->retryOptions = $retryOptions;
    }

    /**
     * @static
     * @param string $reservationAction one of the ReservationAction constants
     * @param UserSession $session
     * @return IReservationHandler
     */
    public static function Create($reservationAction, IReservationPersistenceService $persistenceService, UserSession $session)
    {
        $validationFactory = new ReservationValidationFactory();
        $validationService = $validationFactory->Create($reservationAction, $session);

        $notificationFactory = new ReservationNotificationFactory();
        $notificationService = $notificationFactory->Create($reservationAction, $session);

        $scheduleRepository = new ScheduleRepository();
        $retryOptions = new ReservationRetryOptions(new ReservationConflictIdentifier(new ResourceAvailability(new ReservationViewRepository())), $scheduleRepository);

        return new ReservationHandler(
            persistenceService: $persistenceService,
            validationService: $validationService,
            notificationService: $notificationService,
            retryOptions: $retryOptions,
            cancellationNotificationService: $reservationAction === ReservationAction::Update
                ? $notificationFactory->Create(reservationAction: ReservationAction::Delete, userSession: $session)
                : null
        );
    }

    /**
     * @param ReservationSeries|ExistingReservationSeries $reservationSeries
     * @param IReservationSaveResultsView $view
     * @return bool if the reservation was handled or not
     * @throws Exception
     */
    public function Handle($reservationSeries, IReservationSaveResultsView $view)
    {
        $this->retryOptions->AdjustReservation($reservationSeries, $view->GetRetryParameters());
        $validationResult = $this->validationService->Validate($reservationSeries, $view->GetRetryParameters());
        $result = $validationResult->CanBeSaved();

        if ($validationResult->CanBeSaved()) {
            try {
                $cancellationNotices = $this->persistenceService->Persist($reservationSeries);
            } catch (InsufficientCreditsException $exception) {
                $view->SetSaveSuccessfulMessage(false);
                $view->SetErrors([$exception->getMessage()]);
                return false;
            } catch (Exception $ex) {
                Log::Error('Error saving reservation: %s', $ex);
                throw($ex);
            }

            $isUpdate = $this->persistenceService instanceof IUpdateReservationPersistenceService
                && $reservationSeries instanceof ExistingReservationSeries;
            if ($isUpdate && $this->cancellationNotificationService !== null) {
                foreach ($cancellationNotices ?? [] as $notice) {
                    try {
                        $this->cancellationNotificationService->Notify($notice);
                    } catch (Throwable $exception) {
                        Log::Error(message: 'Error notifying users about a skipped reservation: %s', args: $exception);
                    }
                }
            }
            if (!$isUpdate || $reservationSeries->SelectSavedOccurrence()) {
                $this->notificationService->Notify($reservationSeries);
            }

            $view->SetSaveSuccessfulMessage($result);
        } else {
            $view->SetSaveSuccessfulMessage($result);
            $view->SetErrors($validationResult->GetErrors());

            $view->SetCanBeRetried($validationResult->CanBeRetried());
            $view->SetRetryParameters($validationResult->GetRetryParameters());
            $view->SetRetryMessages($validationResult->GetRetryMessages());
            $view->SetCanJoinWaitList($validationResult->CanJoinWaitList() && Configuration::Instance()->GetKey(
                ConfigKeys::RESERVATION_ALLOW_WAITLIST,
                new BooleanConverter()
            ));
        }

        $warnings = $validationResult->GetWarnings();
        if ($result && $reservationSeries->AttachmentChangesIncomplete()) {
            $warnings[] = Resources::GetInstance()->GetString('ReservationAttachmentChangesIncomplete');
        }
        $view->SetWarnings($warnings);

        return $result;
    }
}
