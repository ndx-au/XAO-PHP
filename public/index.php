<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Xao\AppDoc;
use Xao\DomDoc;
use Xao\Runtime;
use Xao\Xslt\SaxonHttpDriver;
use Xao\Xslt\Transformer;

$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($requestUri, PHP_URL_PATH);
$pathStr = is_string($path) ? $path : '/';

if ($pathStr === '/' || $pathStr === '/health') {
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(Runtime::health(), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    return;
}

$sidecarUrl = getenv('XAO_XSLT_SIDECAR_URL');
if (!is_string($sidecarUrl) || $sidecarUrl === '') {
    $sidecarUrl = 'http://127.0.0.1:8090/transform';
}

$debugFlag = getenv('XAO_DEBUG') === '1';
$fixturesRoot = dirname(__DIR__) . '/tools/xslt-sidecar/fixtures';

$driver = new SaxonHttpDriver($sidecarUrl, 2, 5);
$transformer = new Transformer($driver, $fixturesRoot);
$app = new AppDoc($transformer, $debugFlag);

$app->registerRoute('/page', static function (string $routePath, array $query): array {
    $doc = new DomDoc('page');
    $doc->ndAppendToRoot('title', 'XAO-PHP XSLT 3.0');
    $items = $doc->ndAppendToRoot('items');
    $doc->ndAppendToNode($items, 'item', 'Stateless AppDoc', ['id' => '1']);
    $doc->ndAppendToNode($items, 'item', 'PHC Native Runtime', ['id' => '2']);
    return [
        'doc' => $doc,
        'params' => ['siteTitle' => 'XAO-PHP'],
    ];
}, 'page.xsl');

$response = $app->handle($requestUri, $_GET);
$response->emit();
