<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// The application lives in a private "lms" folder outside the website folder. Look for it in the folders above.
for ($base = dirname(__DIR__); ! is_file("$base/lms/bootstrap/app.php"); $base = dirname($base)) {
    if ($base === dirname($base)) {
        http_response_code(500);
        exit('The "lms" folder was not found. Extract it in your home folder, next to public_html.');
    }
}
$base .= '/lms';

if (file_exists($maintenance = "$base/storage/framework/maintenance.php")) {
    require $maintenance;
}

require "$base/vendor/autoload.php";

/** @var Application $app */
$app = require_once "$base/bootstrap/app.php";
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
