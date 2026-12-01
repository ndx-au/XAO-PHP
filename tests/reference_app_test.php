<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Xao\App\CatalogRepository;
use Xao\App\CsrfGuard;
use Xao\App\ReferenceApp;
use Xao\Xslt\ClientSideXslDriver;
use Xao\Xslt\Transformer;
use Xao\Xslt\XsltDriverInterface;

function assertTrue(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "ASSERTION FAILED: {$msg}\n");
        exit(1);
    }
}

/**
 * Deterministic stub XSLT driver for parity unit tests (no sidecar required).
 */
final class StubHtmlDriver implements XsltDriverInterface
{
    public function transform(string $xml, string $stylesheetPath, array $params = []): string
    {
        $tag = isset($params['requestTag']) ? (string) $params['requestTag'] : '';
        $csrf = isset($params['csrfToken']) ? (string) $params['csrfToken'] : '';
        $flash = isset($params['flashMessage']) ? (string) $params['flashMessage'] : '';
        return "<html><body data-xsl=\"" . basename($stylesheetPath) . "\" data-tag=\"{$tag}\" data-csrf=\"{$csrf}\" data-flash=\"{$flash}\">{$xml}</body></html>";
    }
}

$repo = CatalogRepository::open(':memory:');
$stylesheets = dirname(__DIR__) . '/stylesheets';
$app = new ReferenceApp($repo, new Transformer(new StubHtmlDriver(), $stylesheets), false);

// 1. Health endpoint
$session = [];
$health = $app->handle('GET', '/health', [], [], $session);
assertTrue($health->getStatus() === 200, 'Expected 200 for /health');
assertTrue(str_contains($health->getContentType(), 'application/json'), 'Expected JSON for /health');

// 2. HTML catalog index + worker-mode isolation across consecutive requests
$r1 = $app->handle('GET', '/catalog', ['tag' => 'req-alpha'], [], $session);
$r2 = $app->handle('GET', '/catalog', ['tag' => 'req-beta'], [], $session);
assertTrue($r1->getStatus() === 200 && str_contains($r1->getBody(), 'data-tag="req-alpha"'), 'Expected req-alpha tag');
assertTrue($r2->getStatus() === 200 && str_contains($r2->getBody(), 'data-tag="req-beta"'), 'Expected req-beta tag');
assertTrue(!str_contains($r2->getBody(), 'req-alpha'), 'Worker state leaked from req-alpha into req-beta');

// 3. Raw XML catalog endpoint (distinct from gated ?xao:XML)
$xmlResp = $app->handle('GET', '/catalog.xml', [], [], $session);
assertTrue($xmlResp->getStatus() === 200, 'Expected 200 for /catalog.xml');
assertTrue(str_contains($xmlResp->getContentType(), 'application/xml'), 'Expected application/xml for /catalog.xml');
assertTrue(str_contains($xmlResp->getBody(), '<slug>xao-domdoc</slug>'), 'Expected xao-domdoc in XML feed');

// 4. ?xao:XML=1 blocked when debug disabled
$debugBlocked = $app->handle('GET', '/catalog', ['xao:XML' => '1'], [], $session);
assertTrue($debugBlocked->getStatus() === 403, 'Expected 403 for ?xao:XML=1 when debug disabled');

// 5. Item detail + CSRF-protected POST
$detailSession = [];
$detail = $app->handle('GET', '/catalog/xao-domdoc', [], [], $detailSession);
assertTrue($detail->getStatus() === 200, 'Expected 200 for /catalog/xao-domdoc');
$csrf = CsrfGuard::token($detailSession);
assertTrue(str_contains($detail->getBody(), 'data-csrf="' . $csrf . '"'), 'Expected CSRF token in detail response');

// Missing CSRF -> 403
$badPost = $app->handle('POST', '/catalog/xao-domdoc/notes', [], ['author' => 'A', 'note' => 'B'], $detailSession);
assertTrue($badPost->getStatus() === 403, 'Expected 403 for missing CSRF token');

// Invalid CSRF -> 403
$badPost2 = $app->handle('POST', '/catalog/xao-domdoc/notes', [], ['csrf_token' => 'wrong', 'author' => 'A', 'note' => 'B'], $detailSession);
assertTrue($badPost2->getStatus() === 403, 'Expected 403 for invalid CSRF token');

// Valid CSRF -> 201
$goodPost = $app->handle('POST', '/catalog/xao-domdoc/notes', [], ['csrf_token' => $csrf, 'author' => 'Alice', 'note' => 'Works on PHC'], $detailSession);
assertTrue($goodPost->getStatus() === 201, 'Expected 201 for valid CSRF POST');
assertTrue(str_contains($goodPost->getBody(), 'Works on PHC'), 'Expected saved note in response');

// 6. Invalid/traversal slugs and unknown routes
$trav = $app->handle('GET', '/catalog/..%2Fetc%2Fpasswd', [], [], $session);
assertTrue($trav->getStatus() === 403, 'Expected 403 for traversal slug');

$badSlug = $app->handle('GET', '/catalog/BAD_SLUG!', [], [], $session);
assertTrue($badSlug->getStatus() === 400, 'Expected 400 for invalid slug');

$notFound = $app->handle('GET', '/does-not-exist', [], [], $session);
assertTrue($notFound->getStatus() === 404, 'Expected 404 for unknown route');

// 7. ClientSideXslDriver fallback content-type check
$fallbackApp = new ReferenceApp($repo, new Transformer(new ClientSideXslDriver(), $stylesheets), false);
$fallbackResp = $fallbackApp->handle('GET', '/catalog', [], [], $session);
assertTrue($fallbackResp->getStatus() === 200, 'Expected 200 for ClientSideXslDriver');
assertTrue(str_contains($fallbackResp->getContentType(), 'application/xml'), 'Expected application/xml for ClientSideXslDriver');

echo "reference_app_test: OK\n";
