<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'plugins/Authentication/Saml/namespace.php');

class SamlTest extends TestBase
{
    private const ASSERTED_USERNAME = 'asserted-username';
    private const POSTED_USERNAME = 'posted-username';
    private const POSTED_PASSWORD = 'posted-password';

    /**
     * @var FakeAuth
     */
    private $fakeAuth;

    /**
     * @var FakeSamlOptions
     */
    private $fakeSamlOptions;

    /**
     * @var FakeSamlWrapper
     */
    private $fakeSaml;

    /**
     * @var FakeRegistration
     */
    private $fakeRegistration;

    private ILoginContext&\PHPUnit\Framework\MockObject\Stub $loginContext;

    /**
     * @var Saml
     */
    private $auth;

    public function setUp(): void
    {
        parent::setup();

        $this->fakeAuth = new FakeAuth();
        $this->fakeSamlOptions = new FakeSamlOptions();
        $this->fakeSaml = new FakeSamlWrapper();
        $this->fakeSaml->_ExpectedSamlUser = $this->CreateSamlUser(
            attributes: [
                'uid' => [self::ASSERTED_USERNAME],
                'mail' => ['asserted@example.org'],
                'givenName' => ['Asserted'],
                'sn' => ['User'],
            ]
        );
        $this->fakeRegistration = new FakeRegistration();
        $this->loginContext = $this->createStub(ILoginContext::class);

        $this->auth = new Saml(
            authentication: $this->fakeAuth,
            samlImplementation: $this->fakeSaml,
            samlOptions: $this->fakeSamlOptions
        );
        $this->auth->SetRegistration(registration: $this->fakeRegistration);
    }

    public function testLoginUsesTheAssertedUsernameNotThePostedUsername()
    {
        $isValid = $this->auth->Validate(self::POSTED_USERNAME, self::POSTED_PASSWORD);
        $this->auth->Login(self::POSTED_USERNAME, $this->loginContext);

        $this->assertTrue($isValid);
        $this->assertSame(self::ASSERTED_USERNAME, $this->fakeAuth->_LastLogin);
        $this->assertSame($this->loginContext, $this->fakeAuth->_LastLoginContext);
        $this->assertSame(self::ASSERTED_USERNAME, $this->fakeRegistration->_LastSynchronizedUser->UserName());
        $this->assertSame('asserted@example.org', $this->fakeRegistration->_LastSynchronizedUser->Email());
    }

    public function testLoginUsesTheAssertedUsernameWhenNoUsernameIsPosted()
    {
        $isValid = $this->auth->Validate('', '');
        $this->auth->Login('', $this->loginContext);

        $this->assertTrue($isValid);
        $this->assertSame(self::ASSERTED_USERNAME, $this->fakeAuth->_LastLogin);
        $this->assertSame(self::ASSERTED_USERNAME, $this->fakeRegistration->_LastSynchronizedUser->UserName());
    }

    public function testValidateFailsWhenTheAssertionHasNoUsername()
    {
        $this->fakeSaml->_ExpectedSamlUser = $this->CreateSamlUser(
            attributes: ['mail' => ['asserted@example.org']]
        );

        $isValid = $this->auth->Validate(self::POSTED_USERNAME, self::POSTED_PASSWORD);

        $this->assertFalse($isValid);
    }

    public function testValidateFailsWhenTheIdentityProviderDoesNotAuthenticate()
    {
        $this->fakeSaml->_ExpectedAuthenticate = false;

        $isValid = $this->auth->Validate(self::POSTED_USERNAME, self::POSTED_PASSWORD);

        $this->assertFalse($isValid);
        $this->assertTrue($this->fakeSaml->_ConnectCalled);
    }

    public function testLoginWithoutSamlValidationPassesTheUsernameThrough()
    {
        $this->auth->Login(self::POSTED_USERNAME, $this->loginContext);

        $this->assertSame(self::POSTED_USERNAME, $this->fakeAuth->_LastLogin);
        $this->assertFalse($this->fakeRegistration->_SynchronizeCalled);
    }

    public function testFailedValidationDiscardsAPreviouslyAssertedUser()
    {
        $this->auth->Validate('', '');
        $this->fakeSaml->_ExpectedAuthenticate = false;

        $isValid = $this->auth->Validate('', '');
        $this->auth->Login(self::POSTED_USERNAME, $this->loginContext);

        $this->assertFalse($isValid);
        $this->assertSame(self::POSTED_USERNAME, $this->fakeAuth->_LastLogin);
        $this->assertFalse($this->fakeRegistration->_SynchronizeCalled);
    }

    /**
     * @param array<string, string[]> $attributes
     */
    private function CreateSamlUser(array $attributes): SamlUser
    {
        return new SamlUser(saml_attributes: $attributes, samlOptions: $this->fakeSamlOptions);
    }
}

class FakeSamlOptions extends SamlOptions
{
    public function __construct()
    {
    }

    public function AdSamlOptions()
    {
        return [
            'ssphp_username' => 'uid',
            'ssphp_firstname' => 'givenName',
            'ssphp_lastname' => 'sn',
            'ssphp_email' => 'mail',
            'ssphp_phone' => 'telephoneNumber',
            'ssphp_organization' => 'department',
            'ssphp_position' => 'title',
            'ssphp_groups' => 'groups',
        ];
    }

    public function SyncGroups()
    {
        return false;
    }
}

class FakeSamlWrapper implements ISaml
{
    public $_ExpectedAuthenticate = true;

    /**
     * @var SamlUser
     */
    public $_ExpectedSamlUser;

    public $_ConnectCalled = false;

    public function Connect()
    {
        $this->_ConnectCalled = true;

        return true;
    }

    public function Authenticate()
    {
        return $this->_ExpectedAuthenticate;
    }

    public function GetSamlUser()
    {
        return $this->_ExpectedSamlUser;
    }

    public function Logout()
    {
    }

    public function Cleanup()
    {
    }
}
