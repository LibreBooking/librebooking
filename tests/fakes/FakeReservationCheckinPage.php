<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Ajax/ReservationCheckinPage.php');

class FakeReservationCheckinPage implements IReservationCheckinPage
{
    public $_ReferenceNumber;
    public $_Action;
    public $_RetryParameters = [];

    /**
     * @param bool $succeeded
     */
    public function SetSaveSuccessfulMessage($succeeded)
    {
    }

    /**
     * @param array|string[] $errors
     */
    public function SetErrors($errors)
    {
    }

    /**
     * @param array|string[] $warnings
     */
    public function SetWarnings($warnings)
    {
    }

    /**
     * @param array|string[] $messages
     */
    public function SetRetryMessages($messages)
    {
    }

    /**
     * @param bool $canBeRetried
     */
    public function SetCanBeRetried($canBeRetried)
    {
    }

    /**
     * @param ReservationRetryParameter[] $retryParameters
     */
    public function SetRetryParameters($retryParameters)
    {
        $this->_RetryParameters = $retryParameters;
    }

    /**
     * @return ReservationRetryParameter[]
     */
    public function GetRetryParameters()
    {
        return $this->_RetryParameters;
    }

    /**
     * @return string
     */
    public function GetReferenceNumber()
    {
        return $this->_ReferenceNumber;
    }

    /**
     * @return string
     */
    public function GetAction()
    {
        return $this->_Action;
    }

    /**
     * @param bool $canJoinWaitlist
     */
    public function SetCanJoinWaitList($canJoinWaitlist)
    {
    }
}
