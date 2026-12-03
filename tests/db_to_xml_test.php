<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Xao\DbToXml;
use Xao\Exceptions\DbToXmlException;

function assert_true(bool $condition, string $message): void
{
    if (!$condition) {
        echo "ASSERTION FAILED: $message\n";
        exit(1);
    }
}

// 1. Setup SQLite in-memory PDO database
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE articles (id INTEGER PRIMARY KEY, title TEXT NOT NULL, summary TEXT)');
$pdo->exec("INSERT INTO articles (id, title, summary) VALUES (1, 'Xao & PHC', 'Zero-dep <XML>')");
$pdo->exec("INSERT INTO articles (id, title, summary) VALUES (2, 'Second', NULL)");

$converter = new DbToXml();

// 2. fromQuery with parameterized SQL
$doc = $converter->fromQuery(
    $pdo,
    'SELECT id, title, summary FROM articles WHERE id >= ? ORDER BY id ASC',
    [1],
    'articles',
    'article'
);

$xml = $doc->toXml();
assert_true(str_contains($xml, '<articles>'), 'root tag articles');
assert_true(str_contains($xml, '<title>Xao &amp; PHC</title>'), 'XML entity escaping in title');
assert_true(str_contains($xml, '<summary>Zero-dep &lt;XML&gt;</summary>'), 'XML entity escaping in summary');
assert_true(str_contains($xml, '<summary null="true"/>'), 'NULL column serialized with null="true"');

$titles = $doc->arrGetByXpath('/articles/article/title');
assert_true(count($titles) === 2, '2 article titles via XPath');
assert_true($titles[0]->textContent === 'Xao & PHC', 'first article title');
assert_true($titles[1]->textContent === 'Second', 'second article title');

// 3. fromStatement directly
$stmt = $pdo->prepare('SELECT id, title FROM articles WHERE id = ?');
$stmt->execute([2]);
$stmtDoc = $converter->fromStatement($stmt, 'items', 'item');
$itemTitle = $stmtDoc->ndGetOneByXpath('/items/item/title');
assert_true($itemTitle !== null && $itemTitle->textContent === 'Second', 'fromStatement serializes row');

// 4. fromIterable with array + empty result set
$iterDoc = $converter->fromIterable([
    ['code' => 'A1', 'active' => true],
    ['code' => 'B2', 'active' => false],
], 'records', 'record');
$records = $iterDoc->arrGetByXpath('/records/record');
assert_true(count($records) === 2, 'fromIterable 2 records');

$emptyDoc = $converter->fromIterable([], 'empty_set', 'row');
assert_true($emptyDoc->toXml() === "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<empty_set/>\n", 'empty iterable XML');

// 5. Known-bad control: invalid SQL query throws DbToXmlException
$caughtBadSql = false;
try {
    $converter->fromQuery($pdo, 'SELECT * FROM nonexistent_table_xyz');
} catch (DbToXmlException $e) {
    $caughtBadSql = true;
    assert_true($e->getErrorCode() !== '', 'invalid SQL has errorCode');
    assert_true($e->getMessage() !== '', 'invalid SQL has message');
}
assert_true($caughtBadSql, 'known-bad control: invalid SQL throws DbToXmlException');
assert_true($converter->hasErrors(), 'converter recorded error on XaoRoot');

// 6. Known-bad control: invalid row shape in fromIterable throws DbToXmlException
$caughtBadRow = false;
try {
    $converter->fromIterable(['not-an-array']);
} catch (DbToXmlException $e) {
    $caughtBadRow = true;
    assert_true($e->getErrorCode() === 'DB_INVALID_ROW_SHAPE', 'invalid row shape errorCode');
}
assert_true($caughtBadRow, 'invalid row shape throws DbToXmlException');

echo "db_to_xml_test: ok\n";
