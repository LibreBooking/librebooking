<?php

require_once(ROOT_DIR . 'Domain/Access/namespace.php');

use LibreBooking\Domain\Attribute\AttributeCategory;

class AdminCheckInOnlyValidation implements IReservationValidationService
{
    /**
     * @var IReservationValidationService
     */
    private $serviceToDecorate;

    /**
     * @var UserSession
     */
    private $userSession;


    public function __construct(
        IReservationValidationService $serviceToDecorate,
        UserSession $userSession
    ) {
        $this->serviceToDecorate = $serviceToDecorate;
        $this->userSession = $userSession;
    }

    public function Validate($series, $retryParameters = null)
    {
        $result = $this->serviceToDecorate->Validate($series, $retryParameters);

        if (!$result->CanBeSaved()) {
            return $result;
        }



        return $this->EvaluateCustomRule($series);
    }

    private function EvaluateCustomRule($series)
    {
        $configFile = Configuration::Instance()->File(AdminCheckOnlyConfigKeys::CONFIG_ID); // Gets config file
        $customAttributeId = $configFile->GetKey(AdminCheckOnlyConfigKeys::ATTRIBUTE_CHECKIN_ID); //Gets ID from AdminCheckInOnly
        $resources = $series->AllResources();
        $adminChecks = 0; //Number of resources with AdminCheckInOnly
        $userChecks = 0;	//Number of resources without AdminCheckInOnly

        foreach ($resources as $key => $resource) {//Gets AdminCheckInOnly from all attributes

            $attributeRepository = new AttributeRepository();
            $values = $attributeRepository->GetEntityValues(AttributeCategory::Resource->value, $resource->GetId());
            $adminCheckOnly = ($values[(int) $resource->GetId()] ?? null)?->value(attributeId: (int) $customAttributeId); //Gets AdminCheckInOnly's value

            if ($adminCheckOnly !== null) {
                if ($adminCheckOnly) {
                    $adminChecks++;
                } else {
                    $userChecks++;
                }
            }
        }
        $isAdmin = ($this->userSession->IsAdmin || $this->userSession->IsResourceAdmin);
        Log::Debug('Validating AdminCheckInOnly resources, AdminChecks?:%s. UserChecks?:%s. Is Admin?:%s', $adminChecks, $userChecks, $isAdmin);

        //Changes message in case there is a conflict with other resources that don't have AdminCheckOnly
        if ($userChecks) {
            $customMessage = $configFile->GetKey(AdminCheckOnlyConfigKeys::MESSAGE_CHECKIN_RESOURCE_CONFLICT);
        } else {
            $customMessage = $configFile->GetKey(AdminCheckOnlyConfigKeys::MESSAGE_CHECKIN);
        }

        //If AdminCheckInOnly is on and user doesn't have priviliges,
        //validation fails, showing the custom message for the user
        if ($adminChecks && (!$isAdmin)) {
            return new ReservationValidationResult(false, $customMessage);
        }

        // Returns valid result if there's nothing wrong
        return new ReservationValidationResult();
    }
}
