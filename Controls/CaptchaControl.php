<?php

if (file_exists(ROOT_DIR . 'vendor/autoload.php')) {
    require_once ROOT_DIR . 'vendor/autoload.php';
}

require_once(ROOT_DIR . 'Controls/Control.php');
require_once(ROOT_DIR . 'lib/Common/namespace.php');

class CaptchaControl extends Control
{
    public function PageLoad()
    {
        if (Configuration::Instance()->GetKey(
            ConfigKeys::RECAPTCHA_ENABLED,
            new BooleanConverter()
        )
        ) {
            $this->showRecaptcha();
        } else {
            $this->showAltcha();
        }
    }

    private function showRecaptcha()
    {
        Log::Debug('CaptchaControl using Recaptcha');

        $publicKey = Configuration::Instance()->GetKey(ConfigKeys::RECAPTCHA_PUBLIC_KEY);

        echo <<<ReCaptcha
        <script src="https://www.google.com/recaptcha/api.js?onload=ReCaptchaCallbackV3&render=$publicKey"></script>
        <input type="hidden" name="g-recaptcha-response" value="" id="g-recaptcha-response">
        <script>
            var ReCaptchaCallbackV3 = function()
            {
                grecaptcha.ready(function ()
                {
                    grecaptcha.public_key = '$publicKey';
                    grecaptcha.execute(grecaptcha.public_key, { action: 'submit' }).then(function (token)
                       {
                           var captcha = document.getElementById('g-recaptcha-response');
                           captcha.value = token;
                       })
                });
            };
        </script>
        ReCaptcha;
    }

    /**
     * ALTCHA widget languages for the LibreBooking language codes that differ
     * from them; any other code uses the part before "_", or English.
     */
    private const ALTCHA_LANGUAGES = [
        'cz' => 'cs',
        'du_be' => 'nl',
        'du_nl' => 'nl',
        'ee_ee' => 'et',
        'es' => 'es-es',
        'fr_fr' => 'fr-fr',
        'no_no' => 'nb',
        'pt_br' => 'pt-br',
        'pt_pt' => 'pt-pt',
        'si_si' => 'sl',
        'vn_vn' => 'vi',
        'zh_cn' => 'zh-cn',
        'zh_tw' => 'zh-tw',
    ];

    private function showAltcha()
    {
        $languageCode = (string)Resources::GetInstance()->CurrentLanguage;
        $language = self::ALTCHA_LANGUAGES[$languageCode] ?? strtok($languageCode, token: '_') ?: 'en';

        $this->Set(var: 'AltchaConfiguration', value: json_encode(['auto' => 'onload', 'language' => $language, 'hideFooter' => true, 'hideLogo' => true]));
        $this->Set(var: 'Version', value: Configuration::VERSION);
        $this->Display(templateName: 'Controls/Captcha.tpl');
    }
}
