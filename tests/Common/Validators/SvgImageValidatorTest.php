<?php

declare(strict_types=1);

class SvgImageValidatorTest extends TestBase
{
    private string $file;

    public function setUp(): void
    {
        parent::setUp();
        $this->file = tempnam(directory: sys_get_temp_dir(), prefix: 'svg-validator-');
    }

    public function teardown(): void
    {
        @unlink(filename: $this->file);
        parent::teardown();
    }

    public function testAcceptsValidSvg(): void
    {
        $validator = $this->ValidatorFor(extension: 'svg', contents: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"><rect width="1" height="1"/></svg>');

        $validator->Validate();

        $this->assertTrue($validator->IsValid());
    }

    public function testRejectsSvgTheSanitizerRejects(): void
    {
        $validator = $this->ValidatorFor(extension: 'svg', contents: '<html><body>hi</body></html>');

        $validator->Validate();

        $this->assertFalse($validator->IsValid());
    }

    public function testIgnoresOtherFileTypes(): void
    {
        $validator = $this->ValidatorFor(extension: 'png', contents: 'not an svg');

        $validator->Validate();

        $this->assertTrue($validator->IsValid());
    }

    private function ValidatorFor(string $extension, string $contents): SvgImageValidator
    {
        file_put_contents(filename: $this->file, data: $contents);
        $upload = new FakeUploadedFile();
        $upload->Extension = $extension;
        $upload->TemporaryName = $this->file;

        return new SvgImageValidator(file: $upload);
    }
}
