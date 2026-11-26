<?php

use LibreBooking\Common\Security\SvgSanitizer;

/**
 * Rejects an uploaded SVG that SvgSanitizer cannot turn into a usable image.
 * Other file types pass; FileTypeValidator checks those.
 */
class SvgImageValidator extends ValidatorBase implements IValidator
{
    /**
     * @param UploadedFile|null $file
     */
    public function __construct(private $file)
    {
    }

    public function Validate()
    {
        if ($this->file == null || $this->file->Extension() !== 'svg') {
            return;
        }

        $contents = file_get_contents(filename: $this->file->TemporaryName());
        $this->isValid = $contents !== false && SvgSanitizer::sanitize(svg: $contents) !== null;
        if (!$this->IsValid()) {
            $this->AddMessage(Resources::GetInstance()->GetString(key: 'InvalidSvgImage'));
        }
    }
}
