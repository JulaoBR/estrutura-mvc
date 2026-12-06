<?php

// Entrada da API. O frontend (index.html + assets/) é servido direto pelo Apache.

use config\Config;
use core\Request;
use core\Router;
use core\Session;

ini_set('display_errors', '0');
error_reporting(E_ALL);

require dirname(__DIR__) . '/vendor/autoload.php';

ErrorHandling::register();
date_default_timezone_set(Config::get('APP_TIMEZONE', 'America/Sao_Paulo'));

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

Session::start();

$router = new Router();
require dirname(__DIR__) . '/routes/api.php';
$router->dispatch(new Request());
