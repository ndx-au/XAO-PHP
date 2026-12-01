<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Xao\DomDoc;
use Xao\Exceptions\TransformException;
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

// 1. Unreachable sidecar must fail closed with HTTP 502
$downDriver = new SaxonHttpDriver('http://127.0.0.1:19999/transform', 1, 2);
$downTransformer = new Transformer($downDriver, $fixturesRoot);

$doc = new DomDoc('page');
$doc->ndAppendToRoot('title', 'XSLT 3.0 Parity');
$items = $doc->ndAppendToRoot('items');
$doc->ndAppendToNode($items, 'item', 'First', ['id' => '1']);
$doc->ndAppendToNode($items, 'item', 'Second', ['id' => '2']);

$unreachableThrew = false;
$unreachableStatus = 0;
try {
    $downTransformer->transform($doc, 'page.xsl', ['siteTitle' => 'XAO-PHP']);
} catch (TransformException $e) {
    $unreachableThrew = true;
    $unreachableStatus = $e->getHttpStatus();
}
assertTrue($unreachableThrew, 'Unreachable sidecar must throw TransformException');
assertTrue($unreachableStatus === 502, 'Unreachable sidecar must map to HTTP 502, got ' . $unreachableStatus);

// 2. Path traversal must be rejected before hitting the sidecar
$travThrew = false;
$travStatus = 0;
try {
    $downTransformer->transform($doc, '../../etc/passwd');
} catch (TransformException $e) {
    $travThrew = true;
    $travStatus = $e->getHttpStatus();
}
assertTrue($travThrew, 'Path traversal must throw TransformException');
assertTrue($travStatus === 403, 'Path traversal must map to HTTP 403, got ' . $travStatus);

// 3. Live XSLT 3.0 transformation when XAO_XSLT_SIDECAR_URL is configured
$liveUrl = getenv('XAO_XSLT_SIDECAR_URL');
if (is_string($liveUrl) && $liveUrl !== '') {
    $liveDriver = new SaxonHttpDriver($liveUrl, 2, 5);
    $liveTransformer = new Transformer($liveDriver, $fixturesRoot);

    $html = $liveTransformer->transform($doc, 'page.xsl', ['siteTitle' => 'XAO Live']);
    assertTrue(str_contains($html, '<title>XAO Live — XSLT 3.0 Parity</title>'), 'Live XSLT 3.0 output missing title');
    assertTrue(str_contains($html, '<p class="item" data-id="1">First</p>'), 'Live XSLT 3.0 output missing item 1');
    assertTrue(str_contains($html, '<p class="item" data-id="2">Second</p>'), 'Live XSLT 3.0 output missing item 2');
    echo "saxon_http_driver_test (live): ok\n";
} else {
    echo "saxon_http_driver_test: ok\n";
}
