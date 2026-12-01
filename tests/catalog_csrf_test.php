<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Xao\App\CatalogRepository;
use Xao\App\CsrfGuard;
use Xao\App\SlugValidator;
use Xao\Exceptions\InvalidSlugException;

function assertTrue(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "ASSERTION FAILED: {$msg}\n");
        exit(1);
    }
}

// 1. Deterministic SQLite catalog initialization and DbToXml serialization
$repo = CatalogRepository::open(':memory:');
$listDoc = $repo->listItems();
$items = $listDoc->arrGetByXpath('/catalog/item');
assertTrue(count($items) === 4, 'Expected 4 seeded catalog items');

$coreDoc = $repo->listItems('core');
$coreItems = $coreDoc->arrGetByXpath('/catalog/item');
assertTrue(count($coreItems) === 1, 'Expected 1 core catalog item');

$detailDoc = $repo->getItemBySlug('xao-domdoc');
assertTrue($detailDoc !== null, 'Expected xao-domdoc detail document');
assertTrue($detailDoc->ndGetOneByXpath('/catalog_detail/items/item/slug')?->textContent === 'xao-domdoc', 'Slug mismatch in detail XML');
assertTrue(count($detailDoc->arrGetByXpath('/catalog_detail/notes/note')) === 0, 'Expected 0 notes initially');

$noteId = $repo->addNote('xao-domdoc', 'Tester', 'Verified under PHC');
assertTrue($noteId > 0, 'Expected positive note ID');

$detailWithNote = $repo->getItemBySlug('xao-domdoc');
assertTrue($detailWithNote !== null, 'Expected detail document after adding note');
assertTrue(count($detailWithNote->arrGetByXpath('/catalog_detail/notes/note')) === 1, 'Expected 1 note after insert');

$missing = $repo->getItemBySlug('does-not-exist');
assertTrue($missing === null, 'Expected null for non-existent valid slug');

// 2. Known-bad slug rejection
$badSlugs = [
    '' => 400,
    '../etc/passwd' => 403,
    'foo/bar' => 403,
    'foo\\bar' => 403,
    'UPPERCASE' => 400,
    'bad_slug' => 400,
    'has space' => 400,
    'a--b' => 400,
];
foreach ($badSlugs as $bad => $expectedStatus) {
    $caught = false;
    try {
        SlugValidator::validate($bad);
    } catch (InvalidSlugException $e) {
        $caught = true;
        assertTrue($e->getHttpStatus() === $expectedStatus, "Expected HTTP {$expectedStatus} for slug '{$bad}', got {$e->getHttpStatus()}");
    }
    assertTrue($caught, "Expected InvalidSlugException for slug '{$bad}'");
}

// 3. CSRF token generation and constant-time validation
$session = [];
$token = CsrfGuard::token($session);
assertTrue(strlen($token) === 64, 'Expected 64-char hex CSRF token');
assertTrue(CsrfGuard::token($session) === $token, 'Expected stable CSRF token within same session');
assertTrue(CsrfGuard::verify($session, $token), 'Expected valid CSRF token to pass');
assertTrue(!CsrfGuard::verify($session, null), 'Expected null CSRF token to fail');
assertTrue(!CsrfGuard::verify($session, ''), 'Expected empty CSRF token to fail');
assertTrue(!CsrfGuard::verify($session, str_repeat('a', 64)), 'Expected mismatched CSRF token to fail');
assertTrue(!CsrfGuard::verify([], $token), 'Expected empty session to fail CSRF verification');

echo "catalog_csrf_test: OK\n";
