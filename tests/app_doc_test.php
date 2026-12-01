<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Xao\AppDoc;
use Xao\DomDoc;
use Xao\Xslt\ClientSideXslDriver;
use Xao\Xslt\SaxonHttpDriver;
use Xao\Xslt\Transformer;

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$fixturesRoot = dirname(__DIR__) . '/tools/xslt-sidecar/fixtures';

// 1. AppDoc with ClientSideXslDriver (debug disabled by default)
$clientTransformer = new Transformer(new ClientSideXslDriver('/xsl'), $fixturesRoot);
$app = new AppDoc($clientTransformer, false);

$app->registerRoute('/page', static function (string $path, array $query): DomDoc {
    $doc = new DomDoc('page');
    $doc->ndAppendToRoot('title', 'Page ' . (string) ($query['name'] ?? 'Default'));
    return $doc;
}, 'page.xsl');

$app->registerRoute('/bad-xsl', static function (): DomDoc {
    return new DomDoc('page');
}, '../../etc/passwd');

// Valid route
$res1 = $app->handle('/page', ['name' => 'Alpha']);
assertTrue($res1->getStatus() === 200, 'Expected HTTP 200 for /page');
assertTrue($res1->getContentType() === 'application/xml; charset=utf-8', 'Expected XML content-type for ClientSideXslDriver');
assertTrue(str_contains($res1->getBody(), '<title>Page Alpha</title>'), 'Expected Alpha in body');

// Statelessness across consecutive calls (worker-mode safety)
$res2 = $app->handle('/page', ['name' => 'Beta']);
assertTrue($res2->getStatus() === 200, 'Expected HTTP 200 for second /page');
assertTrue(str_contains($res2->getBody(), '<title>Page Beta</title>'), 'Expected Beta in body');
assertTrue(!str_contains($res2->getBody(), 'Alpha'), 'No state leak from previous request');

// 2. Known-bad: ?xao:XML=1 and ?xao:Text=1 with debug disabled -> 403, no raw XML
$xmlDenied = $app->handle('/page', ['xao:XML' => '1']);
assertTrue($xmlDenied->getStatus() === 403, 'Expected 403 for ?xao:XML=1 with debug disabled');
assertTrue(!str_contains($xmlDenied->getBody(), '<page>'), 'Must not leak raw XML when debug disabled');

$textDenied = $app->handle('/page', ['xao:Text' => '1']);
assertTrue($textDenied->getStatus() === 403, 'Expected 403 for ?xao:Text=1 with debug disabled');
assertTrue(!str_contains($textDenied->getBody(), '<page>'), 'Must not leak raw XML on ?xao:Text=1 when debug disabled');

// 3. Debug explicitly enabled -> returns raw XML/Text
$debugApp = new AppDoc($clientTransformer, true);
$debugApp->registerRoute('/page', static function (): DomDoc {
    $doc = new DomDoc('page');
    $doc->ndAppendToRoot('title', 'Debug OK');
    return $doc;
}, 'page.xsl');

$xmlAllowed = $debugApp->handle('/page', ['xao:XML' => '1']);
assertTrue($xmlAllowed->getStatus() === 200, 'Expected 200 for ?xao:XML=1 when debug enabled');
assertTrue($xmlAllowed->getContentType() === 'application/xml; charset=utf-8', 'Expected application/xml for ?xao:XML=1');
assertTrue(str_contains($xmlAllowed->getBody(), '<title>Debug OK</title>'), 'Expected raw XML when debug enabled');

// 4. Known-bad: path traversal route and stylesheet -> 403, no host file leak
$travRoute = $app->handle('/../../etc/passwd');
assertTrue($travRoute->getStatus() === 403, 'Expected 403 for traversal route');
assertTrue(!str_contains($travRoute->getBody(), 'root:'), 'Must not leak /etc/passwd');

$encodedTrav = $app->handle('/%2e%2e/%2e%2e/etc/passwd');
assertTrue($encodedTrav->getStatus() === 403, 'Expected 403 for URL-encoded traversal route');

$travXsl = $app->handle('/bad-xsl');
assertTrue($travXsl->getStatus() === 403, 'Expected 403 for traversal stylesheet');
assertTrue(!str_contains($travXsl->getBody(), 'root:'), 'Must not leak /etc/passwd on traversal stylesheet');

// 5. Missing route -> 404
$missing = $app->handle('/does-not-exist');
assertTrue($missing->getStatus() === 404, 'Expected 404 for unknown route');

// 6. Known-bad: stopped/unreachable sidecar -> 502
$downTransformer = new Transformer(new SaxonHttpDriver('http://127.0.0.1:19999/transform', 1, 2), $fixturesRoot);
$downApp = new AppDoc($downTransformer, false);
$downApp->registerRoute('/page', static function (): DomDoc {
    $doc = new DomDoc('page');
    $doc->ndAppendToRoot('title', 'Down');
    return $doc;
}, 'page.xsl');

$downRes = $downApp->handle('/page');
assertTrue($downRes->getStatus() === 502, 'Expected 502 when sidecar is down, got ' . $downRes->getStatus());

echo "app_doc_test: ok\n";
