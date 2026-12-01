<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Xao\Exceptions\DbToXmlException;
use Xao\Exceptions\DomDocException;
use Xao\Exceptions\XaoException;
use Xao\Exceptions\XmlParseException;
use Xao\XaoRoot;

function assert_true(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "ASSERTION FAILED: $message\n");
        exit(1);
    }
}

// 1. XaoException and typed subclasses
$base = new XaoException('Generic failure', 'CUSTOM_ERR', ['key' => 'val'], 42);
assert_true($base->getMessage() === 'Generic failure', 'base message');
assert_true($base->getErrorCode() === 'CUSTOM_ERR', 'base errorCode');
assert_true($base->getCode() === 42, 'base int code');
assert_true($base->getContext() === ['key' => 'val'], 'base context');
assert_true($base->toErrorArray() === [
    'code' => 'CUSTOM_ERR',
    'message' => 'Generic failure',
    'context' => ['key' => 'val'],
], 'base toErrorArray');

$xmlEx = new XmlParseException('Malformed XML', 'XML_PARSE_ERROR', ['line' => 3]);
assert_true($xmlEx instanceof XaoException, 'XmlParseException extends XaoException');
assert_true($xmlEx->getErrorCode() === 'XML_PARSE_ERROR', 'XmlParseException default code');
assert_true($xmlEx->toErrorArray()['context']['line'] === 3, 'XmlParseException context');

$domEx = new DomDocException('Invalid XPath');
assert_true($domEx instanceof XaoException, 'DomDocException extends XaoException');
assert_true($domEx->getErrorCode() === 'DOMDOC_ERROR', 'DomDocException default code');

$dbEx = new DbToXmlException('Bad SQL', 'DB_QUERY_ERROR', ['sql' => 'SELECT *']);
assert_true($dbEx instanceof XaoException, 'DbToXmlException extends XaoException');
assert_true($dbEx->getErrorCode() === 'DB_QUERY_ERROR', 'DbToXmlException custom code');

// 2. XaoRoot error collection and throwError
$root = new XaoRoot();
assert_true(!$root->hasErrors(), 'initially no errors');
assert_true($root->getLastError() === null, 'initially null last error');

$root->addError('First error', 'ERR_ONE', ['step' => 1]);
$root->addException($xmlEx);
assert_true($root->hasErrors(), 'hasErrors after additions');
assert_true(count($root->getErrors()) === 2, 'two errors recorded');
assert_true($root->getLastError()['code'] === 'XML_PARSE_ERROR', 'last error is xmlEx');

$caught = false;
try {
    $root->throwError('Fatal step', 'ERR_FATAL', ['id' => 99]);
} catch (XaoException $e) {
    $caught = true;
    assert_true($e->getErrorCode() === 'ERR_FATAL', 'thrown errorCode');
    assert_true($e->getContext()['id'] === 99, 'thrown context');
}
assert_true($caught, 'throwError threw XaoException');
assert_true(count($root->getErrors()) === 3, 'throwError recorded error before throwing');

$root->clearErrors();
assert_true(!$root->hasErrors(), 'clearErrors empties errors');

echo "xao_root_exceptions_test: ok\n";
