<?php

define('ROOT_DIR', '../../../');

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Authentication/namespace.php');

// A new challenge for the ALTCHA widget, kept in this session until it is used.
header('Cache-Control: no-store');

$captcha = CaptchaService::Create();
if (!$captcha instanceof AltchaCaptchaService) {
    http_response_code(response_code: 404);
    return;
}

try {
    $challenge = $captcha->CreateChallenge();
} catch (Throwable $ex) {
    Log::Error('Error creating an ALTCHA challenge: %s', $ex->getMessage());
    http_response_code(response_code: 500);
    return;
}

header('Content-Type: application/json');
echo json_encode(value: $challenge, flags: JSON_UNESCAPED_SLASHES);
