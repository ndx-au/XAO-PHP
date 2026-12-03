<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Xao\DomDoc;
use Xao\DomFactory;
use Xao\Exceptions\XmlParseException;

function assert_true(bool $condition, string $message): void
{
    if (!$condition) {
        echo "ASSERTION FAILED: $message\n";
        exit(1);
    }
}

// 1. DomFactory::fromRoot
$rootDoc = DomFactory::fromRoot('catalog');
assert_true($rootDoc instanceof DomDoc, 'fromRoot returns DomDoc');
assert_true($rootDoc->toXml() === "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<catalog/>\n", 'fromRoot deterministic XML');

// 2. DomFactory::fromXml (valid)
$xmlDoc = DomFactory::fromXml('<catalog><book id="1"><title>Xao</title></book></catalog>');
$title = $xmlDoc->ndGetOneByXpath('/catalog/book[@id="1"]/title');
assert_true($title !== null && $title->textContent === 'Xao', 'fromXml parses valid XML');

// 3. DomFactory::fromFile (valid + baseDir containment)
$baseDir = sys_get_temp_dir() . '/xao_factory_test_' . getmypid();
$subDir = $baseDir . '/allowed';
if (!is_dir($subDir)) {
    mkdir($subDir, 0700, true);
}
$validFile = $subDir . '/doc.xml';
$outsideFile = $baseDir . '/secret.xml';
file_put_contents($validFile, '<?xml version="1.0" encoding="UTF-8"?><note><body type="plain">Hello</body></note>');
file_put_contents($outsideFile, '<?xml version="1.0" encoding="UTF-8"?><secret>nope</secret>');

$fileDoc = DomFactory::fromFile($validFile, $subDir);
$body = $fileDoc->ndGetOneByXpath('/note/body[@type="plain"]');
assert_true($body !== null && $body->textContent === 'Hello', 'fromFile loads allowed file');

// 4. Known-bad control: malformed XML (unclosed tag, invalid markup, empty string)
$malformedInputs = [
    'empty' => '',
    'whitespace' => "   \n\t ",
    'unclosed' => '<root><child></root>',
    'garbage' => '<<<not xml at all>>>',
];
foreach ($malformedInputs as $label => $badXml) {
    $caught = false;
    try {
        DomFactory::fromXml($badXml);
    } catch (XmlParseException $e) {
        $caught = true;
        assert_true($e->getErrorCode() !== '', "malformed ($label) has non-empty errorCode");
        assert_true($e->getMessage() !== '', "malformed ($label) has non-empty message");
    }
    assert_true($caught, "known-bad control ($label) must throw XmlParseException");
}

// 5. Missing file throws XmlParseException
$caughtMissing = false;
try {
    DomFactory::fromFile($subDir . '/does_not_exist.xml', $subDir);
} catch (XmlParseException $e) {
    $caughtMissing = true;
    assert_true($e->getErrorCode() === 'XML_FILE_NOT_FOUND', 'missing file error code');
}
assert_true($caughtMissing, 'missing file throws XmlParseException');

// 6. Path traversal escaping baseDir throws XmlParseException
$caughtTraversal = false;
try {
    DomFactory::fromFile($subDir . '/../secret.xml', $subDir);
} catch (XmlParseException $e) {
    $caughtTraversal = true;
    assert_true($e->getErrorCode() === 'XML_PATH_TRAVERSAL', 'path traversal error code');
}
assert_true($caughtTraversal, 'path traversal throws XmlParseException');

// Cleanup temp fixtures
unlink($validFile);
unlink($outsideFile);
rmdir($subDir);
rmdir($baseDir);

echo "dom_factory_test: ok\n";
