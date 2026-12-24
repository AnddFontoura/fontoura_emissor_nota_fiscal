<?php

/*
 * Front controller para a Hostinger (hospedagem compartilhada).
 *
 * Neste layout o conteúdo de public/ fica na RAIZ do projeto (public_html),
 * junto com app/, vendor/, etc. Por isso os caminhos usam __DIR__ direto
 * (sem o "/..") e o public path do Laravel é apontado para esta pasta,
 * para que o Vite encontre build/manifest.json.
 *
 * Arquivo gerado por deploy/build-hostinger.sh — não usar no ambiente local.
 */

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/bootstrap/app.php';

// O "public" agora é a própria raiz.
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
