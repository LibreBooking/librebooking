<?php

use LibreBooking\Application\Attribute\AttributeViewerAccess;
use LibreBooking\Domain\Attribute\AccessContext;

require_once(ROOT_DIR . 'lib/Email/Messages/ReservationEmailMessage.php');

// TODO: Need a way to unit test this
class ReservationCreatedEmail extends ReservationEmailMessage
{
    protected function RecipientAccess(): AccessContext
    {
        return AttributeViewerAccess::forOwner();
    }

    public function Subject()
    {
        return $this->Translate('ReservationCreatedSubjectWithResource', [$this->primaryResource->GetName()]);
    }

    protected function GetTemplateName()
    {
        return 'ReservationCreated.tpl';
    }
}
