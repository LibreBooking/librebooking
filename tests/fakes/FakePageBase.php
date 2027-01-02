<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/IPage.php');
require_once(ROOT_DIR . 'Pages/ActionPage.php');

class FakePageBase implements IPage
{
    public $_RedirectCalled = false;
    public $_RedirectDestination = '';
    public $_IsPostBack = false;
    public $_IsValid = true;
    public $_Validators = [];
    public $_LastPage = '';
    public $_InlineEditValidators = [];

    public function Redirect($url)
    {
        $this->_RedirectCalled = true;
        $this->_RedirectDestination = $url;
    }

    public function RedirectToError($errorMessageId = ErrorMessages::UNKNOWN_ERROR, $lastPage = '')
    {
        // implement me?
    }

    public function IsPostBack()
    {
        return $this->_IsPostBack;
    }

    public function IsValid()
    {
        return $this->_IsValid;
    }

    public function RegisterValidator($validatorId, $validator)
    {
        $this->_Validators[$validatorId] = $validator;
    }

    public function RegisterInlineEditValidator($validatorId, $validator)
    {
        $this->_InlineEditValidators[$validatorId] = $validator;
    }

    public function GetLastPage($defaultPage = '')
    {
        return $this->_LastPage;
    }

    public function PageLoad()
    {
    }

    public function EnforceCSRFCheck()
    {
    }

    public function GetSortField()
    {
    }

    public function GetSortDirection()
    {
    }
}

class FakeActionPageBase extends FakePageBase implements IActionPage
{
    public function TakingAction()
    {
    }

    public function GetAction()
    {
    }

    public function RequestingData()
    {
    }

    public function GetDataRequest()
    {
    }

    public function EnforceCSRFCheck()
    {
    }
}
