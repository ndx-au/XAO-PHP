<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Xao\DomDoc;
use Xao\Exceptions\DomDocException;
use Xao\Exceptions\XmlParseException;

function assert_true(bool $condition, string $message): void
{
    if (!$condition) {
        echo "ASSERTION FAILED: $message\n";
        exit(1);
    }
}

// 1. Construct from root tag and append elements/attributes/text
$doc = new DomDoc('page');
$doc->ndAppendToRoot('title', 'XAO-PHP Core', ['lang' => 'en']);
$items = $doc->ndAppendToRoot('items');
$doc->ndAppendToNode($items, 'item', 'Alpha & Beta', ['id' => 1]);
$doc->ndAppendToNode($items, 'item', 'Gamma <Delta>', ['id' => 2]);

$xml = $doc->toXml();
assert_true($xml === $doc->xmlGetDoc(), 'xmlGetDoc alias matches toXml');
assert_true(str_contains($xml, '<title lang="en">XAO-PHP Core</title>'), 'title element serialized');
assert_true(str_contains($xml, 'Alpha &amp; Beta'), 'ampersand escaped');
assert_true(str_contains($xml, 'Gamma &lt;Delta&gt;'), 'angle brackets escaped');

// 2. Consume another DomDoc
$child = new DomDoc('sidebar');
$child->ndAppendToRoot('link', 'Docs', ['href' => '/docs']);
$doc->ndConsumeDoc($child);

// 3. Consume an XML fragment string
$doc->ndConsumeXml('<footer version="1"><copy>NDX</copy></footer>');

// 4. Consume an XML file with baseDir containment
$tmpDir = sys_get_temp_dir() . '/xao_domdoc_test_' . getmypid();
if (!is_dir($tmpDir)) {
    mkdir($tmpDir, 0700, true);
}
$tmpFile = $tmpDir . '/snippet.xml';
file_put_contents($tmpFile, '<?xml version="1.0" encoding="UTF-8"?><meta><author>NDX</author></meta>');
$doc->ndConsumeFile($tmpFile, null, $tmpDir);
unlink($tmpFile);
rmdir($tmpDir);

// 5. XPath queries
$titleNode = $doc->ndGetOneByXpath('/page/title');
assert_true($titleNode !== null && $titleNode->textContent === 'XAO-PHP Core', 'XPath title query');

$itemNodes = $doc->arrGetByXpath('/page/items/item');
assert_true(count($itemNodes) === 2, 'XPath returns 2 items');
assert_true($itemNodes[0]->textContent === 'Alpha & Beta', 'first item text');
assert_true($itemNodes[1]->textContent === 'Gamma <Delta>', 'second item text');

$authorNode = $doc->ndGetOneByXpath('/page/meta/author');
assert_true($authorNode !== null && $authorNode->textContent === 'NDX', 'consumed file XPath');

$footerCopy = $doc->ndGetOneByXpath('/page/footer/copy');
assert_true($footerCopy !== null && $footerCopy->textContent === 'NDX', 'consumed XML XPath');

// 6. Structured error node appending and XPath querying
$doc->ndAppendError('Something went wrong', 'TEST_ERR', ['field' => 'email', 'line' => 12]);
assert_true($doc->hasErrors(), 'error recorded on XaoRoot');
$errCodeNode = $doc->ndGetOneByXpath('/page/error[@code="TEST_ERR"]/message');
assert_true($errCodeNode !== null && $errCodeNode->textContent === 'Something went wrong', 'error message via XPath');
$errCtxNode = $doc->ndGetOneByXpath('/page/error[@code="TEST_ERR"]/context/item[@key="field"]');
assert_true($errCtxNode !== null && $errCtxNode->textContent === 'email', 'error context via XPath');

// 7. Malformed XML consumption throws XmlParseException
$caughtMalformed = false;
try {
    $doc->ndConsumeXml('<broken><unclosed></broken>');
} catch (XmlParseException $e) {
    $caughtMalformed = true;
    assert_true($e->getErrorCode() === 'XML_PARSE_ERROR', 'malformed XML error code');
}
assert_true($caughtMalformed, 'ndConsumeXml throws XmlParseException on malformed XML');

// 8. Empty root name throws DomDocException
$caughtEmptyRoot = false;
try {
    new DomDoc('   ');
} catch (DomDocException $e) {
    $caughtEmptyRoot = true;
    assert_true($e->getErrorCode() === 'DOMDOC_INVALID_ROOT', 'empty root error code');
}
assert_true($caughtEmptyRoot, 'empty root throws DomDocException');

echo "dom_doc_test: ok\n";
