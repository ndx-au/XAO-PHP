<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Xao\DomDoc;
use Xao\Exceptions\TransformException;
use Xao\Xslt\ClientSideXslDriver;
use Xao\Xslt\PhcNativeXsltDriver;
use Xao\Xslt\SaxonHttpDriver;
use Xao\Xslt\Transformer;
use Xao\Xslt\XsltDriverInterface;

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

final class StubXsltDriver implements XsltDriverInterface
{
    public string $lastXml = '';
    public string $lastStylesheet = '';

    /** @var array<string, mixed> */
    public array $lastParams = [];

    public function transform(string $xml, string $stylesheetPath, array $params = []): string
    {
        $this->lastXml = $xml;
        $this->lastStylesheet = $stylesheetPath;
        $this->lastParams = $params;
        return '<result stylesheet="' . $stylesheetPath . '" title="' . (string) ($params['title'] ?? '') . '"/>';
    }
}

$tmpRoot = sys_get_temp_dir() . '/xao_xslt_test_' . uniqid('', true);
$subDir = $tmpRoot . '/sub';
mkdir($subDir, 0700, true);
file_put_contents($tmpRoot . '/page.xsl', '<xsl:stylesheet version="3.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform"/>');
file_put_contents($subDir . '/nested.xsl', '<xsl:stylesheet version="3.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform"/>');

try {
    // 1. ClientSideXslDriver PI injection on a DomDoc payload
    $doc = new DomDoc('page');
    $doc->ndAppendToRoot('title', 'Hello XAO');

    $clientDriver = new ClientSideXslDriver('/xsl');
    $transformer = new Transformer($clientDriver, $tmpRoot);
    $clientOut = $transformer->transform($doc, 'page.xsl');
    assertTrue(
        str_contains($clientOut, '<?xml-stylesheet type="text/xsl" href="/xsl/page.xsl"?>'),
        'ClientSideXslDriver should inject xml-stylesheet PI'
    );
    assertTrue(
        str_contains($clientOut, '<title>Hello XAO</title>'),
        'ClientSideXslDriver should preserve XML payload'
    );

    // 2. ClientSideXslDriver rejects unsafe hrefs
    $unsafeHrefs = [
        'bad"?>inject',
        "line\nbreak.xsl",
        '../../etc/passwd',
        "null\0byte.xsl",
    ];
    foreach ($unsafeHrefs as $badHref) {
        $threw = false;
        try {
            $clientDriver->transform('<root/>', $badHref);
        } catch (TransformException $e) {
            $threw = true;
        }
        assertTrue($threw, 'ClientSideXslDriver must reject unsafe href: ' . $badHref);
    }

    // 3. Transformer delegates to stub driver with params
    $stub = new StubXsltDriver();
    $stubTransformer = new Transformer($stub, $tmpRoot);
    $stubOut = $stubTransformer->transform($doc, 'sub/nested.xsl', ['title' => 'XAO 3.0']);
    assertTrue($stub->lastStylesheet === 'sub/nested.xsl', 'Transformer should pass canonical relative stylesheet path');
    assertTrue(($stub->lastParams['title'] ?? null) === 'XAO 3.0', 'Transformer should forward params');
    assertTrue($stubOut === '<result stylesheet="sub/nested.xsl" title="XAO 3.0"/>', 'Transformer should return driver output');

    // 4. Known-bad stylesheet paths: traversal, null byte, absolute path, missing file
    $badCases = [
        ['../../etc/passwd', 403],
        ["page.xsl\0.txt", 400],
        ['/etc/passwd', 403],
        ['does-not-exist.xsl', 404],
        ['sub/../page.xsl', 403],
    ];
    foreach ($badCases as [$badPath, $expectedStatus]) {
        $threw = false;
        $actualStatus = 0;
        try {
            $stubTransformer->transform($doc, $badPath);
        } catch (TransformException $e) {
            $threw = true;
            $actualStatus = $e->getHttpStatus();
        }
        assertTrue($threw, "Transformer must throw TransformException for: {$badPath}");
        assertTrue($actualStatus === $expectedStatus, "Expected HTTP {$expectedStatus} for {$badPath}, got {$actualStatus}");
    }

    // 5. Transformer::createDefault() auto-selection & explicit overrides
    $defaultTransformer = Transformer::createDefault($tmpRoot, 'http://127.0.0.1:8090/transform');
    if (PhcNativeXsltDriver::isAvailable()) {
        assertTrue(
            $defaultTransformer->getDriver() instanceof PhcNativeXsltDriver,
            'createDefault() must auto-select PhcNativeXsltDriver when ext-xsl is loaded'
        );
    }
    $saxonOverride = Transformer::createDefault($tmpRoot, 'http://127.0.0.1:8090/transform', 'saxon');
    assertTrue(
        $saxonOverride->getDriver() instanceof SaxonHttpDriver,
        'createDefault() must honor explicit saxon override'
    );
    $clientOverride = Transformer::createDefault($tmpRoot, 'http://127.0.0.1:8090/transform', 'client');
    assertTrue(
        $clientOverride->getDriver() instanceof ClientSideXslDriver,
        'createDefault() must honor explicit client override'
    );
} finally {
    @unlink($subDir . '/nested.xsl');
    @unlink($tmpRoot . '/page.xsl');
    @rmdir($subDir);
    @rmdir($tmpRoot);
}

echo "xslt_transformer_test: ok\n";
