<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Xao\DomDoc;
use Xao\Exceptions\TransformException;
use Xao\Exceptions\XsltTransformException;
use Xao\Xslt\PhcNativeXsltDriver;
use Xao\Xslt\Transformer;
use Xao\Xslt\XsltDriverInterface;

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$tmpRoot = sys_get_temp_dir() . '/xao_native_xslt_test_' . uniqid('', true);
$subDir = $tmpRoot . '/sub';
mkdir($subDir, 0700, true);

// Portable stylesheet (works on both PHC xee-xslt 3.0 and PHP 8.4 libxslt 1.0)
$xslPortable = <<<'XSL'
<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="3.0"
    xmlns:xsl="http://www.w3.org/1999/XSL/Transform">
  <xsl:output method="html" encoding="UTF-8"/>
  <xsl:param name="heading" select="'Default'"/>
  <xsl:param name="count" select="'0'"/>
  <xsl:template match="/page">
    <section data-count="{$count}">
      <h1><xsl:value-of select="$heading"/></h1>
      <p><xsl:value-of select="/page/title"/></p>
    </section>
  </xsl:template>
</xsl:stylesheet>
XSL;

// XSLT 3.0 stylesheet using expand-text="yes" (TVTs) and xsl:param
$xsl30 = <<<'XSL'
<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="3.0"
    xmlns:xsl="http://www.w3.org/1999/XSL/Transform"
    expand-text="yes">
  <xsl:output method="html" encoding="UTF-8"/>
  <xsl:param name="heading" select="'Default'"/>
  <xsl:param name="count" select="'0'"/>
  <xsl:template match="/page">
    <section data-count="{$count}">
      <h1>{$heading}</h1>
      <p>{/page/title}</p>
    </section>
  </xsl:template>
</xsl:stylesheet>
XSL;

$malformedXsl = '<xsl:stylesheet version="3.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform"><broken></xsl:stylesheet>';

$includeOutsideXsl = <<<'XSL'
<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="3.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform">
  <xsl:include href="/etc/passwd"/>
  <xsl:template match="/">
    <out>should-not-render</out>
  </xsl:template>
</xsl:stylesheet>
XSL;

file_put_contents($tmpRoot . '/page.xsl', $xslPortable);
file_put_contents($tmpRoot . '/page30.xsl', $xsl30);
file_put_contents($tmpRoot . '/malformed.xsl', $malformedXsl);
file_put_contents($tmpRoot . '/include-outside.xsl', $includeOutsideXsl);
file_put_contents($subDir . '/nested.xsl', $xslPortable);

try {
    // 1. Interface contract
    $driver = new PhcNativeXsltDriver($tmpRoot);
    assertTrue($driver instanceof XsltDriverInterface, 'PhcNativeXsltDriver must implement XsltDriverInterface');

    // 2. Invalid root rejected
    $caughtInvalidRoot = false;
    try {
        new PhcNativeXsltDriver($tmpRoot . '/does-not-exist');
    } catch (XsltTransformException $e) {
        $caughtInvalidRoot = true;
        assertTrue($e instanceof TransformException, 'XsltTransformException must extend TransformException');
        assertTrue($e->getErrorCode() === 'XSLT_INVALID_ROOT', 'Expected XSLT_INVALID_ROOT');
    }
    assertTrue($caughtInvalidRoot, 'Non-existent stylesheet root must throw XsltTransformException');

    // 3. Path traversal & invalid path rejection (known-bad controls)
    $badPaths = [
        ['../../etc/passwd', 403],
        ['/etc/passwd', 403],
        ['sub/../page.xsl', 403],
        ["page.xsl\0.txt", 400],
        ['sub\\nested.xsl', 403],
        ['missing.xsl', 404],
    ];
    foreach ($badPaths as [$badPath, $expectedStatus]) {
        $threw = false;
        $actualStatus = 0;
        try {
            $driver->resolveStylesheet($badPath);
        } catch (XsltTransformException $e) {
            $threw = true;
            $actualStatus = $e->getHttpStatus();
        }
        assertTrue($threw, "PhcNativeXsltDriver must reject bad path: {$badPath}");
        assertTrue($actualStatus === $expectedStatus, "Expected status {$expectedStatus} for {$badPath}, got {$actualStatus}");
    }

    // 4. Live in-process XSLT 3.0 transformation tests when ext-xsl / PHC --features xsl3 is loaded
    if (PhcNativeXsltDriver::isAvailable()) {
        $doc = new DomDoc('page');
        $doc->ndAppendToRoot('title', 'Native PHC XSLT 3.0');

        $transformer = new Transformer($driver, $tmpRoot);
        $html = $transformer->transform($doc, 'page.xsl', [
            'heading' => 'Zero Sidecar',
            'count' => 42,
        ]);

        assertTrue(str_contains($html, 'Zero Sidecar'), 'Transformed output must contain xsl:param heading');
        assertTrue(str_contains($html, 'Native PHC XSLT 3.0'), 'Transformed output must contain XML title');
        assertTrue(str_contains($html, 'data-count="42"'), 'Transformed output must contain scalar xsl:param count');

        // XSLT 3.0 TVT (expand-text="yes") and reference app error.xsl on PHC xee-xslt
        $isPhc = defined('PHC_VERSION') || str_contains(strtolower((string) PHP_VERSION), 'phc');
        if ($isPhc) {
            $html30 = $transformer->transform($doc, 'page30.xsl', [
                'heading' => 'XSLT 3.0 TVT',
                'count' => 99,
            ]);
            assertTrue(str_contains($html30, 'XSLT 3.0 TVT'), 'XSLT 3.0 TVT must expand {$heading}');
            assertTrue(str_contains($html30, 'Native PHC XSLT 3.0'), 'XSLT 3.0 TVT must expand {/page/title}');

            $refRoot = dirname(__DIR__) . '/stylesheets';
            $refDriver = new PhcNativeXsltDriver($refRoot);
            $refTransformer = new Transformer($refDriver, $refRoot);
            $errDoc = new DomDoc('error');
            $errDoc->ndAppendToRoot('status', '404');
            $errDoc->ndAppendToRoot('code', 'NOT_FOUND');
            $errDoc->ndAppendToRoot('message', 'Resource missing');
            $errHtml = $refTransformer->transform($errDoc, 'error.xsl');
            assertTrue(str_contains($errHtml, 'Resource missing'), 'error.xsl should render message');
        }

        // 5. Known-bad control: traversal via transform()
        $caughtTraversal = false;
        try {
            $driver->transform($doc->toXml(), '../../etc/passwd');
        } catch (XsltTransformException $e) {
            $caughtTraversal = true;
            assertTrue($e->getHttpStatus() === 403, 'Traversal transform() must return 403');
        }
        assertTrue($caughtTraversal, 'transform() must reject ../../etc/passwd');

        // 6. Known-bad control: malformed XML
        $caughtBadXml = false;
        try {
            $driver->transform('<page><unclosed></page>', 'page.xsl');
        } catch (XsltTransformException $e) {
            $caughtBadXml = true;
            assertTrue($e->getErrorCode() === 'XSLT_XML_PARSE_ERROR', 'Malformed XML should raise XSLT_XML_PARSE_ERROR');
        }
        assertTrue($caughtBadXml, 'Malformed XML must throw XsltTransformException');

        // 7. Known-bad control: malformed stylesheet
        $caughtBadXsl = false;
        try {
            $driver->transform($doc->toXml(), 'malformed.xsl');
        } catch (XsltTransformException $e) {
            $caughtBadXsl = true;
        }
        assertTrue($caughtBadXsl, 'Malformed XSLT stylesheet must throw XsltTransformException');

        // 8. Known-bad control: xsl:include outside sandbox must fail closed
        $caughtIncludeOutside = false;
        try {
            $out = $driver->transform($doc->toXml(), 'include-outside.xsl');
            assertTrue(!str_contains($out, 'root:'), 'Must never leak /etc/passwd');
        } catch (XsltTransformException $e) {
            $caughtIncludeOutside = true;
        }
        assertTrue($caughtIncludeOutside, 'xsl:include of /etc/passwd must fail closed with XsltTransformException');
    }
} finally {
    @unlink($subDir . '/nested.xsl');
    @unlink($tmpRoot . '/page.xsl');
    @unlink($tmpRoot . '/page30.xsl');
    @unlink($tmpRoot . '/malformed.xsl');
    @unlink($tmpRoot . '/include-outside.xsl');
    @rmdir($subDir);
    @rmdir($tmpRoot);
}

echo "phc_native_xslt_driver_test: ok\n";
