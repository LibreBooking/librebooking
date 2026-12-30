<?php

use LibreBooking\Application\Attribute\AttributeViewerAccess;
use LibreBooking\Domain\Attribute\AccessContext;

require_once(ROOT_DIR . 'lib/Email/Messages/ReservationEmailMessage.php');

class ReservationUpdatedEmail extends ReservationEmailMessage
{
    protected function RecipientAccess(): AccessContext
    {
        return AttributeViewerAccess::forOwner();
    }

    public function Subject()
    {
        return $this->Translate(
            key: 'ReservationUpdatedSubjectWithResource',
            args: [$this->primaryResource->GetName()],
        );
    }

    protected function GetTemplateName()
    {
        return 'ReservationCreated.tpl';
    }
}
