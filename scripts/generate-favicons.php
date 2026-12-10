<?php

declare(strict_types=1);

use LibreBooking\Common\ThemedFaviconGenerator;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script must be run from the command line.');
}

require_once(dirname(__DIR__) . '/vendor/autoload.php');

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    exit(ThemedFaviconGenerator::main(argv: $_SERVER['argv']));
}
