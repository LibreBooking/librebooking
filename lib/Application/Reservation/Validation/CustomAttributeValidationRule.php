<?php

use LibreBooking\Application\Attribute\ReservationAttributeAccess;
use LibreBooking\Domain\Attribute\SubmittedAttributeValues;
use LibreBooking\Domain\Attribute\AttributeCategory;

class CustomAttributeValidationRule implements IReservationValidationRule
{
    /**
     * @var IAttributeService
     */
    private $attributeService;

    private ReservationAttributeAccess $attributeAccess;

    public function __construct(IAttributeService $attributeService, IUserRepository $userRepository)
    {
        $this->attributeService = $attributeService;
        $this->attributeAccess = new ReservationAttributeAccess(userRepository: $userRepository);
    }

    public function Validate($reservationSeries, $retryParameters)
    {
        $submitted = [];
        foreach ($reservationSeries->AttributeValues()->all() as $value) {
            $submitted[$value->attributeId] = $value->value;
        }

        $result = $this->attributeService->Check(
            category: AttributeCategory::Reservation->value,
            subject: $this->attributeAccess->subject(series: $reservationSeries),
            access: $this->attributeAccess->access(series: $reservationSeries),
            submitted: SubmittedAttributeValues::fromArray(values: $submitted),
            stored: $reservationSeries->StoredAttributeValues(),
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

}
