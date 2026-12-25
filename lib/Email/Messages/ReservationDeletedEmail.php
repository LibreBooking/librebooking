<?php

use LibreBooking\Application\Attribute\AttributeViewerAccess;
use LibreBooking\Calendar\IcsMethod;
use LibreBooking\Domain\Attribute\AccessContext;

require_once(ROOT_DIR . 'lib/Email/Messages/ReservationEmailMessage.php');

class ReservationDeletedEmail extends ReservationEmailMessage
{
    protected function RecipientAccess(): AccessContext
    {
        return AttributeViewerAccess::forOwner();
    }

    /**
     * @return string
     */
    public function Subject()
    {
        return $this->Translate('ReservationDeletedSubjectWithResource', [$this->primaryResource->GetName()]);
    }

    public function PopulateTemplate()
    {
        parent::PopulateTemplate();
        if (method_exists($this->reservationSeries, 'GetDeleteReason')) {
            $this->Set('DeleteReason', $this->reservationSeries->GetDeleteReason());
        }
        $this->Set('Deleted', true);
    }

    protected function GetTemplateName()
    {
        return 'ReservationDeleted.tpl';
    }

    protected function GetIcsMethod(): IcsMethod
    {
        return IcsMethod::CANCEL;
    }
}
