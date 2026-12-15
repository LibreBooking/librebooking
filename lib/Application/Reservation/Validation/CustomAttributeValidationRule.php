<?php

use LibreBooking\Domain\Attribute\SubmittedAttributeValues;
use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeSubject;

class CustomAttributeValidationRule implements IReservationValidationRule
{
    /**
     * @var IAttributeService
     */
    private $attributeService;

    /**
     * @var IUserRepository
     */
    private $userRepository;

    public function __construct(IAttributeService $attributeService, IUserRepository $userRepository)
    {
        $this->attributeService = $attributeService;
        $this->userRepository = $userRepository;
    }

    public function Validate($reservationSeries, $retryParameters)
    {
        $user = $this->userRepository->LoadById($reservationSeries->UserId());
        $bookedBy = $this->userRepository->LoadById($reservationSeries->BookedBy()->UserId);
        // Repository roles must not restore privileges removed from the booking context.
        $isAdminUser = false;
        if ($reservationSeries->BookedBy()->AllowAdminPrivileges) {
            $isAdminUser = $bookedBy->IsAdminFor($user)
                || $bookedBy->IsResourceAdminForOneOf($reservationSeries->AllResources());
        }

        $resources = $reservationSeries->AllResources();
        $subject = AttributeSubject::forReservation(
            ownerId: (int) $reservationSeries->UserId(),
            resourceIds: array_map(callback: static fn (BookableResource $resource): int => (int) $resource->GetId(), array: $resources),
            resourceTypeIds: array_values(array_map(
                callback: static fn (BookableResource $resource): int => (int) $resource->GetResourceTypeId(),
                array: array_filter(array: $resources, callback: static fn (BookableResource $resource): bool => !empty($resource->GetResourceTypeId())),
            )),
            scheduleIds: array_map(callback: static fn (BookableResource $resource): int => (int) $resource->GetScheduleId(), array: $resources),
        );

        $submitted = [];
        foreach ($reservationSeries->AttributeValues() as $value) {
            $submitted[(int) $value->AttributeId] = $value->Value;
        }

        // The booker is the owner or may book for the owner: earlier rules reject anyone else.
        $result = $this->attributeService->Check(
            category: CustomAttributeCategory::RESERVATION,
            subject: $subject,
            access: new AccessContext(isOwner: true, isAdmin: $isAdminUser),
            submitted: SubmittedAttributeValues::fromArray(values: $submitted),
            unchanged: $this->UnchangedIds(reservationSeries: $reservationSeries, submitted: $submitted),
        );

        if ($result->IsValid()) {
            return new ReservationRuleResult(isValid: true, errorMessage: '');
        }

        $errorMessage = new StringBuilder();
        foreach ($result->Errors() as $error) {
            $errorMessage->Append($error);
        }
        $errorMessage->PrependLine(Resources::GetInstance()->GetString('CustomAttributeErrors'));

        return new ReservationRuleResult(isValid: false, errorMessage: $errorMessage->ToString());
    }

    /**
     * The attributes of an existing reservation whose value was not added or
     * changed, so that a stored value that no longer fits does not block an
     * unrelated change such as moving the reservation.
     *
     * @param array<int, string|null> $submitted
     * @return list<int>
     */
    private function UnchangedIds(ReservationSeries $reservationSeries, array $submitted): array
    {
        if (!$reservationSeries instanceof ExistingReservationSeries) {
            return [];
        }

        $changed = [];
        foreach ($reservationSeries->GetEvents() as $event) {
            if ($event instanceof AttributeAddedEvent) {
                $changed[] = (int) $event->AttributeId();
            }
        }

        return array_values(array_diff(array_keys($submitted), $changed));
    }
}
