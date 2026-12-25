<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/RegistrationPresenter.php');
require_once(ROOT_DIR . 'Pages/RegistrationPage.php');
require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Authentication/namespace.php');

use LibreBooking\Domain\Attribute\SubmittedAttributeValues;
use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeSubject;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;

class RegisterPresenterTest extends TestBase
{
    /**
     * @var FakeRegistrationPage
     */
    private $page;

    /**
     * @var RegistrationPresenter
     */
    private $presenter;

    /**
     * @var FakeRegistration
     */
    private $fakeReg;

    private ICaptchaService&\PHPUnit\Framework\MockObject\MockObject $captcha;

    private IAttributeService&\PHPUnit\Framework\MockObject\MockObject $attributeService;

    // Intentionally concrete fake in setUp(), not a PHPUnit mock.
    private ITermsOfServiceRepository $termsOfServiceRepository;

    private $login = 'testlogin';
    private $email = 'test@test.com';
    private $fname = 'First';
    private $lname = 'Last';
    private $phone = '123.123.1234';
    private $password = 'password';
    private $confirm = 'password';
    private $timezone = 'America/New_York';
    private $homepageId = '1';
    private $acknowledgedTerms = true;

    public function setUp(): void
    {
        parent::setup();

        $this->page = new FakeRegistrationPage();
        $this->fakeReg = new FakeRegistration();
        $this->captcha = $this->createMock('ICaptchaService');
        $this->attributeService = $this->createMock('IAttributeService');
        $this->attributeService->method('NewUserSubject')->willReturn(AttributeSubject::forUser(userId: null));
        $this->termsOfServiceRepository = new FakeTermsOfServiceRepository();

        $this->presenter = new RegistrationPresenter(
            $this->page,
            $this->fakeReg,
            $this->captcha,
            $this->attributeService,
            $this->termsOfServiceRepository
        );
    }

    public function teardown(): void
    {
        parent::teardown();
    }

    public function testSetsSelectedTimezoneToServerDefault()
    {
        $expectedTimezone = 'America/Chicago';

        $this->fakeConfig->SetKey(ConfigKeys::DEFAULT_TIMEZONE, $expectedTimezone);
        $this->page->_IsPostBack = false;

        $this->ExpectAttributeServiceCalled();

        $this->presenter->PageLoad();

        $this->assertEquals($this->page->_Timezone, $expectedTimezone);
    }

    public function testSetsSelectedTimezoneToServerSubmitted()
    {
        $expectedTimezone = 'America/New_York';
        $this->page->SetTimezone($expectedTimezone);
        $this->page->_IsPostBack = true;

        $this->ExpectAttributeServiceCalled();

        $this->presenter->PageLoad();

        $this->assertEquals($this->page->_Timezone, $expectedTimezone);
    }

    public function testLoadsAllTimezones()
    {
        $numberOfTimezones = count($GLOBALS[GlobalKeys::TIMEZONES]);

        $this->ExpectAttributeServiceCalled();

        $this->presenter->PageLoad();

        $this->assertEquals($numberOfTimezones, count($this->page->_TimezoneValues));
        $this->assertEquals($numberOfTimezones, count($this->page->_TimezoneOutput));
    }

    public function testLoadsAllHomepages()
    {
        $pages = Pages::GetAvailablePages();
        $numberOfPages = count($pages);

        $this->ExpectAttributeServiceCalled();

        $this->presenter->PageLoad();

        $this->assertEquals($numberOfPages, count($this->page->_HomepageValues));
        $this->assertEquals(1, $this->page->_HomepageValues[0]);
        $this->assertEquals($numberOfPages, count($this->page->_HomepageOutput));
        $this->assertEquals($pages[1]['name'], $this->page->_HomepageOutput[0]);
    }

    public function testSetsSelectedHomepageToDefault()
    {
        $expectedHomepage = 1;
        $this->fakeConfig->SetKey(ConfigKeys::DEFAULT_HOMEPAGE, $expectedHomepage);

        $this->page->_IsPostBack = false;

        $this->ExpectAttributeServiceCalled();

        $this->presenter->PageLoad();

        $this->assertEquals($expectedHomepage, $this->page->_Homepage);
    }

    public function testSetsSelectedHomepageToServerSubmitted()
    {
        $expectedHomepage = 2;
        $this->page->SetHomepage($expectedHomepage);
        $this->page->_IsPostBack = true;

        $this->ExpectAttributeServiceCalled();

        $this->presenter->PageLoad();

        $this->assertEquals($expectedHomepage, $this->page->_Homepage);
    }

    public function testSetsCaptchaUrl()
    {
        $url = 'http://blah/blah/blah';

        $this->captcha->expects($this->once())
            ->method('GetImageUrl')
            ->willReturn($url);

        $this->ExpectAttributeServiceCalled();

        $this->presenter->PageLoad();

        $this->assertEquals($url, $this->page->_CaptchaUrl);
    }

    public function testPresenterRegistersIfAllFieldsAreValid()
    {
        $this->LoadPageValues();

        $additionalFields = [
            'phone' => $this->phone,
            'instituntion' => '',
            'position' => ''
        ];

        $this->page->_Action = RegisterActions::Register;

        $this->presenter->ProcessAction();

        $expectedAttributeValues = SubmittedAttributeValues::fromArray(values: [1 => '2']);
        $this->assertTrue($this->fakeReg->_RegisterCalled);
        $this->assertEquals($this->login, $this->fakeReg->_Login);
        $this->assertEquals($this->email, $this->fakeReg->_Email);
        $this->assertEquals($this->fname, $this->fakeReg->_First);
        $this->assertEquals($this->lname, $this->fakeReg->_Last);
        $this->assertEquals($this->password, $this->fakeReg->_Password);
        $this->assertEquals($this->timezone, $this->fakeReg->_Timezone);
        $this->assertEquals(intval($this->homepageId), $this->fakeReg->_HomepageId);
        $this->assertEquals($expectedAttributeValues, $this->fakeReg->_AttributeValues);
        $this->assertEquals(true, $this->fakeReg->_TermsAccepted);

        $this->assertEquals($additionalFields['phone'], $this->fakeReg->_AdditionalFields['phone']);

        $v = $this->page->_Validators;

        $this->assertEquals(12, count($v));
        $this->assertEquals($v['fname'], new RequiredValidator($this->fname));
        $this->assertEquals($v['lname'], new RequiredValidator($this->lname));
        $this->assertEquals($v['username'], new RequiredValidator($this->login));
        $this->assertEquals($v['passwordmatch'], new EqualValidator($this->password, $this->confirm));
        $this->assertEquals($v['passwordcomplexity'], new PasswordComplexityValidator($this->password));
        $this->assertEquals($v['emailformat'], new EmailValidator($this->email));
        $this->assertEquals($v['uniqueemail'], new UniqueEmailValidator(new UserRepository(), $this->email));
        $this->assertEquals($v['uniqueusername'], new UniqueUserNameValidator(new UserRepository(), $this->login));
        $this->assertEquals($v['additionalattributes'], new AttributeValidator($this->attributeService, AttributeCategory::User->value, [1 => '2']));
        $this->assertEquals($v['requiredEmailDomain'], new RequiredEmailDomainValidator($this->email));
        $this->assertEquals($v['termsOfService'], new TermsOfServiceValidator($this->termsOfServiceRepository, $this->acknowledgedTerms));
    }

    public function testDoesNotRegisterIfPageIsNotValid()
    {
        $this->page->_IsValid = false;
        $this->page->_Action = RegisterActions::Register;

        $this->presenter->ProcessAction();

        $this->assertFalse($this->fakeReg->_RegisterCalled);
    }

    public function testAuthorizesUserAfterRegister()
    {
        $this->LoadPageValues();
        $this->page->_IsValid = true;
        $this->page->_Email = $this->email;
        $this->page->_Homepage = 2;

        $this->presenter->Register();

        $this->assertTrue($this->fakeReg->_RegisterCalled);

        $this->assertTrue($this->fakePluginManager->_LoadedRegistration);
        $this->assertEquals($this->fakeReg->_RegisteredUser, $this->fakePluginManager->_RegistrationUser);
        $this->assertEquals($this->page, $this->fakePluginManager->_RegistrationPage);
    }

    public function testRedirectsToLoginIfAllowSelfRegistrationIsOff()
    {
        $this->fakeConfig->SetKey(ConfigKeys::REGISTRATION_ALLOW_SELF, 'false');

        $this->presenter = new RegistrationPresenter($this->page, $this->fakeReg);
        $this->presenter->PageLoad();

        $this->assertEquals(Pages::LOGIN, $this->page->_RedirectDestination);
    }

    public function testLoadsCustomAttributes()
    {
        $attributes = [new FakeCustomAttribute(1), new FakeCustomAttribute(2)];
        $expectedAttributes = [['definition' => $attributes[0], 'value' => null, 'readonly' => false], ['definition' => $attributes[1], 'value' => null, 'readonly' => false]];

        $this->ExpectAttributeServiceCalled($expectedAttributes);

        $this->presenter->PageLoad();

        $this->assertEquals($expectedAttributes, $this->page->_Attributes);
    }

    public function testShowsWhatTheFutureOwnerMaySee(): void
    {
        $list = new AttributeList();
        foreach (AttributeAccessLevel::cases() as $i => $viewLevel) {
            $list->AddDefinition(CustomAttribute::FromDefinition(definition: new AttributeDefinition(
                id: $i + 1,
                label: $viewLevel->value,
                type: AttributeType::SingleLineText,
                category: AttributeCategory::User,
                access: new AttributeAccess(viewLevel: $viewLevel, editLevel: AttributeAccessLevel::Admin),
            )));
        }
        $this->attributeService->method('GetAttributes')->willReturn($list);

        $this->presenter->PageLoad();

        $this->assertSame(['everyone', 'owner'], array_map(callback: static fn (array $a): string => $a['definition']->Label(), array: $this->page->_Attributes));
    }

    public function testAValueTheRegistrantMayNotChangeIsShownReadOnly(): void
    {
        $list = new AttributeList();
        foreach ([AttributeAccessLevel::Owner, AttributeAccessLevel::Admin] as $i => $editLevel) {
            $list->addDefinition(CustomAttribute::FromDefinition(definition: new AttributeDefinition(
                id: $i + 1,
                label: $editLevel->value,
                type: AttributeType::SingleLineText,
                category: AttributeCategory::User,
                required: true,
                access: new AttributeAccess(viewLevel: AttributeAccessLevel::Everyone, editLevel: $editLevel),
            )));
        }
        $this->attributeService->method('GetAttributes')->willReturn($list);

        $this->presenter->PageLoad();

        $this->assertSame([false, true], array_column(array: $this->page->_Attributes, column_key: 'readonly'));
    }

    public function testRegistersAttributeValuesAsTheOwner(): void
    {
        $this->LoadPageValues();

        $this->presenter->Register();

        $this->assertEquals(SubmittedAttributeValues::fromArray(values: [1 => '2']), $this->fakeReg->_AttributeValues);
        $this->assertEquals(AccessContext::owner(), $this->fakeReg->_AttributeAccess);
    }

    public function testSignUpAsksAndRequiresAnAttributeOfADefaultGroup(): void
    {
        $forDefaultGroup = CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 3,
            label: 'default group',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::User,
            required: true,
            scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [7])]),
        ));
        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [$forDefaultGroup];
        $attributeRepository->_EntityValues = [];
        $groupRepository = new FakeGroupViewRepository();
        $groupRepository->_AddGroup(new GroupItemView(groupId: 7, groupName: 'default', adminGroupName: null, isDefault: 1));
        $attributeService = new AttributeService(attributeRepository: $attributeRepository, groupRepository: $groupRepository);
        $presenter = new RegistrationPresenter($this->page, $this->fakeReg, $this->captcha, $attributeService, $this->termsOfServiceRepository);

        $presenter->PageLoad();
        $this->assertEquals([['definition' => $forDefaultGroup, 'value' => null, 'readonly' => false]], $this->page->_Attributes);

        $this->page->_AttributeValues = [3 => ''];
        $this->page->_Action = RegisterActions::Register;
        $presenter->ProcessAction();
        $validator = $this->page->_Validators['additionalattributes'];
        $validator->Validate();
        $this->assertFalse($validator->IsValid());
    }

    private function ExpectAttributeServiceCalled($attributes = [])
    {
        $list = new FakeAttributeList($attributes);
        $this->attributeService->expects($this->once())
            ->method('GetAttributes')
            ->with($this->equalTo(AttributeCategory::User->value))
            ->willReturn($list);
    }

    private function LoadPageValues()
    {
        $this->page->SetLoginName($this->login);
        $this->page->SetEmail($this->email);
        $this->page->SetFirstName($this->fname);
        $this->page->SetLastName($this->lname);
        $this->page->SetPhone($this->phone);
        $this->page->SetPassword($this->password);
        $this->page->SetPasswordConfirm($this->confirm);
        $this->page->SetTimezone($this->timezone);
        $this->page->SetHomepage($this->homepageId);
        $this->page->_Acknowledged = $this->acknowledgedTerms;
    }
}
