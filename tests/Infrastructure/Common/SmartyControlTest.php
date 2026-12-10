<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Common/SmartyControls/namespace.php');

class SmartyControlTest extends TestBase
{
    private $_server;
    private $_attributes = 'style="font-size:12px;" class="something"';
    private $_templateVar = 'something';
    private $_formKey = 'FIRST_NAME';
    private $_smarty;
    private $_expectedValue = 'expected___value';
    private $_expectedName;
    private $_id = 'id';

    public function setUp(): void
    {
        $this->_expectedName = FormKeys::FIRST_NAME;
        $this->_server = new FakeServer();
        ServiceLocator::SetServer($this->_server);
        $this->_smarty = new FakeSmarty();
        $this->_smarty->_Value = $this->_expectedValue;
    }

    public function teardown(): void
    {
        $this->_server = null;
        $this->_smarty = null;
    }

    public function testSmartyTextboxWithoutPostback()
    {
        $textbox = new SmartyTextbox($this->_formKey, null, $this->_id, $this->_templateVar, $this->_attributes, false, $this->_smarty);
        $expectedHtml = $this->BuildExpectedSmartyTextbox();

        $this->assertEquals($expectedHtml, $textbox->Html());
    }

    public function testSmartyTextboxWithPostback()
    {
        $this->_server->SetForm($this->_expectedName, $this->_expectedValue);
        $this->_smarty->_Value = 'somewrongvalue';

        $textbox = new SmartyTextbox($this->_formKey, null, $this->_id, $this->_templateVar, $this->_attributes, false, $this->_smarty);
        $expectedHtml = $this->BuildExpectedSmartyTextbox();

        $this->assertEquals($expectedHtml, $textbox->Html());
    }

    public function testSmartyTextboxIgnoresAnArrayPostback()
    {
        $this->_server->SetForm(name: $this->_expectedName, value: ['posted as an array']);

        $textbox = new SmartyTextbox(
            formKey: $this->_formKey,
            type: null,
            id: $this->_id,
            smartyVariable: $this->_templateVar,
            attributes: $this->_attributes,
            required: false,
            smarty: $this->_smarty,
        );

        $this->assertEquals($this->BuildExpectedSmartyTextbox(), $textbox->Html());
    }

    public function testSmartyTextboxForPassword()
    {
        $textbox = new SmartyPasswordbox($this->_formKey, null, $this->_id, $this->_templateVar, $this->_attributes, false, $this->_smarty);
        $expectedHtml = $this->BuildExpectedSmartyTextbox('password');

        $this->assertEquals($expectedHtml, $textbox->Html());
    }

    public function testSmartyTextboxEscapesRawValue()
    {
        $this->_smarty->_Value = '"><script>alert(1)</script>';

        $textbox = new SmartyTextbox($this->_formKey, null, $this->_id, $this->_templateVar, $this->_attributes, false, $this->_smarty);

        $this->assertEquals($this->BuildExpectedSmartyTextbox('text', '&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;'), $textbox->Html());
    }

    public function testSmartyTextboxDoesNotDoubleEncodeStoredValue()
    {
        $this->_smarty->_Value = 'Smith &amp; O&#039;Brien';

        $textbox = new SmartyTextbox($this->_formKey, null, $this->_id, $this->_templateVar, $this->_attributes, false, $this->_smarty);

        $this->assertEquals($this->BuildExpectedSmartyTextbox('text', 'Smith &amp; O&#039;Brien'), $textbox->Html());
    }

    public function testSmartyTextboxSubstitutesInvalidUtf8()
    {
        $this->_smarty->_Value = "Jos\xE9";

        $textbox = new SmartyTextbox($this->_formKey, null, $this->_id, $this->_templateVar, $this->_attributes, false, $this->_smarty);

        $this->assertEquals($this->BuildExpectedSmartyTextbox('text', "Jos\u{FFFD}"), $textbox->Html());
    }

    private function BuildExpectedSmartyTextbox($type = 'text', $expectedValue = null)
    {
        $expectedName = $this->_expectedName;
        $expectedValue = $expectedValue ?? $this->_expectedValue;
        return "<input type=\"$type\" name=\"$expectedName\" id=\"{$this->_id}\" value=\"$expectedValue\" style=\"font-size:12px;\" class=\"something\" />";
    }
}
