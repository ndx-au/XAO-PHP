<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Xao\App\CatalogRepository;
use Xao\App\ReferenceApp;
use Xao\App\SessionManager;
use Xao\Xslt\Transformer;

$defaultUri = PHP_SAPI === 'cli' ? '/health' : '/';
$requestUri = $_SERVER['REQUEST_URI'] ?? $defaultUri;
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$sidecarUrl = getenv('XAO_XSLT_SIDECAR_URL');
if (!is_string($sidecarUrl) || $sidecarUrl === '') {
    $sidecarUrl = 'http://127.0.0.1:8090/transform';
}

$forcedDriver = getenv('XAO_XSLT_DRIVER');
$forcedDriverArg = (is_string($forcedDriver) && $forcedDriver !== '') ? $forcedDriver : null;

$stylesheetRoot = getenv('XAO_STYLESHEET_ROOT');
if (!is_string($stylesheetRoot) || $stylesheetRoot === '') {
    $stylesheetRoot = dirname(__DIR__) . '/stylesheets';
}

$dbPath = getenv('XAO_DB_PATH');
if (!is_string($dbPath) || $dbPath === '') {
    $dbPath = dirname(__DIR__) . '/data/catalog.sqlite';
}

$debugFlag = getenv('XAO_DEBUG') === '1';

SessionManager::start();

$repository = CatalogRepository::open($dbPath);
$transformer = Transformer::createDefault($stylesheetRoot, $sidecarUrl, $forcedDriverArg);
$app = new ReferenceApp($repository, $transformer, $debugFlag);

$response = $app->handle($requestMethod, $requestUri, $_GET, $_POST, $_SESSION);
SessionManager::close();
$response->emit();
