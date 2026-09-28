<?php

require_once(ROOT_DIR . 'Pages/SecurePage.php');
require_once(ROOT_DIR . 'lib/Application/Admin/namespace.php');
require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');

class SwitchBackPage extends SecurePage
{
    protected IImpersonationService $impersonationService;

    public function __construct()
    {
        parent::__construct(titleKey: '', pageDepth: 0);

        $this->impersonationService = new ImpersonationService(
            roleService: PluginManager::Instance()->LoadAuthorization(),
            userRepository: new UserRepository()
        );
    }

    public function PageLoad(): void
    {
        // EnforceCSRFCheck() only validates POSTs, so reject everything else.
        if (!$this->IsPostBack()) {
            header(header: 'Allow: POST');
            http_response_code(response_code: 405);
            return;
        }

        $this->EnforceCSRFCheck();

        $this->impersonationService->StopImpersonation();

        $this->SetJson(objectToSerialize: ['success' => true, 'redirect' => $this->GetRedirectUrl()]);
    }

    /**
     * Admin pages would bounce a user whose admin role was removed meanwhile
     * back to login, and login straight back again.
     */
    private function GetRedirectUrl(): string
    {
        $session = $this->server->GetUserSession();
        if (!$session->IsLoggedIn()) {
            return Pages::LOGIN;
        }
        if ($session->IsAdmin) {
            return 'admin/manage_users.php';
        }

        return Pages::UrlFromId(pageId: $session->HomepageId) ?: Pages::UrlFromId(pageId: Pages::DEFAULT_HOMEPAGE_ID);
    }
}
