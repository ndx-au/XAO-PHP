<?php

declare(strict_types=1);

namespace Xao;

use PDO;
use PDOException;
use PDOStatement;
use Throwable;
use Xao\Exceptions\DbToXmlException;

/**
 * Serializes PDO queries, PDOStatement objects, and PHP iterables into
 * well-formed Xao\DomDoc XML documents with deterministic output across
 * both PHC and PHP 8.4.
 */
class DbToXml extends XaoRoot
{
    /**
     * Execute a parameterized SQL query on a PDO connection and serialize rows to a DomDoc.
     *
     * @param array<int|string, mixed> $params
     */
    public function fromQuery(
        PDO $pdo,
        string $sql,
        array $params = [],
        string $rootTag = 'resultset',
        string $rowTag = 'row'
    ): DomDoc {
        if (trim($sql) === '') {
            $ex = new DbToXmlException('SQL query cannot be empty.', 'DB_EMPTY_SQL');
            $this->addException($ex);
            throw $ex;
        }

        try {
            $stmt = $pdo->prepare($sql);
            if ($stmt === false) {
                $errInfo = $pdo->errorInfo();
                $msg = isset($errInfo[2]) && is_string($errInfo[2]) && $errInfo[2] !== ''
                    ? $errInfo[2]
                    : 'PDO::prepare() failed.';
                throw new DbToXmlException($msg, 'DB_PREPARE_ERROR', ['sql' => $sql]);
            }

            $ok = $stmt->execute($params);
            if ($ok === false) {
                $errInfo = $stmt->errorInfo();
                $msg = isset($errInfo[2]) && is_string($errInfo[2]) && $errInfo[2] !== ''
                    ? $errInfo[2]
                    : 'PDOStatement::execute() failed.';
                throw new DbToXmlException($msg, 'DB_EXECUTE_ERROR', ['sql' => $sql]);
            }

            return $this->fromStatement($stmt, $rootTag, $rowTag);
        } catch (DbToXmlException $e) {
            $this->addException($e);
            throw $e;
        } catch (PDOException $e) {
            $ex = new DbToXmlException(
                'PDO query failed: ' . $e->getMessage(),
                'DB_PDO_ERROR',
                ['sql' => $sql],
                0,
                $e
            );
            $this->addException($ex);
            throw $ex;
        } catch (Throwable $e) {
            $ex = new DbToXmlException(
                'Database query failed: ' . $e->getMessage(),
                'DB_QUERY_ERROR',
                ['sql' => $sql],
                0,
                $e
            );
            $this->addException($ex);
            throw $ex;
        }
    }

    /**
     * Serialize an executed PDOStatement into a DomDoc.
     */
    public function fromStatement(
        PDOStatement $stmt,
        string $rootTag = 'resultset',
        string $rowTag = 'row'
    ): DomDoc {
        try {
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $ex = new DbToXmlException(
                'Failed to fetch rows from PDOStatement: ' . $e->getMessage(),
                'DB_FETCH_ERROR',
                [],
                0,
                $e
            );
            $this->addException($ex);
            throw $ex;
        }

        if (!is_array($rows)) {
            $ex = new DbToXmlException('PDOStatement::fetchAll() did not return an array.', 'DB_FETCH_ERROR');
            $this->addException($ex);
            throw $ex;
        }

        return $this->fromIterable($rows, $rootTag, $rowTag);
    }

    /**
     * Serialize any iterable of associative row arrays into a DomDoc.
     *
     * @param iterable<mixed, mixed> $rows
     */
    public function fromIterable(
        iterable $rows,
        string $rootTag = 'resultset',
        string $rowTag = 'row'
    ): DomDoc {
        try {
            $doc = new DomDoc($rootTag);
        } catch (Throwable $e) {
            $ex = new DbToXmlException(
                'Invalid root tag for DbToXml: ' . $rootTag,
                'DB_INVALID_ROOT_TAG',
                ['root_tag' => $rootTag],
                0,
                $e
            );
            $this->addException($ex);
            throw $ex;
        }

        $rowIndex = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                $ex = new DbToXmlException(
                    'Each row must be an associative array.',
                    'DB_INVALID_ROW_SHAPE',
                    ['row_index' => $rowIndex]
                );
                $this->addException($ex);
                throw $ex;
            }

            try {
                $rowEl = $doc->ndAppendToRoot($rowTag);
            } catch (Throwable $e) {
                $ex = new DbToXmlException(
                    'Invalid row tag for DbToXml: ' . $rowTag,
                    'DB_INVALID_ROW_TAG',
                    ['row_tag' => $rowTag],
                    0,
                    $e
                );
                $this->addException($ex);
                throw $ex;
            }

            foreach ($row as $col => $val) {
                $colName = self::sanitizeColumnTag((string) $col);
                if ($val === null) {
                    $doc->ndAppendToNode($rowEl, $colName, null, ['null' => 'true']);
                } elseif (is_bool($val)) {
                    $doc->ndAppendToNode($rowEl, $colName, $val ? 'true' : 'false');
                } elseif (is_scalar($val)) {
                    $doc->ndAppendToNode($rowEl, $colName, (string) $val);
                } else {
                    $encoded = json_encode($val);
                    $doc->ndAppendToNode($rowEl, $colName, $encoded === false ? '' : $encoded);
                }
            }

            $rowIndex++;
        }

        return $doc;
    }

    /**
     * Sanitize a column name into a valid XML element tag name.
     */
    private static function sanitizeColumnTag(string $name): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_.:-]/', '_', $name);
        if ($clean === null || $clean === '') {
            return 'col';
        }
        if (preg_match('/^[A-Za-z_]/', $clean) !== 1) {
            $clean = 'col_' . $clean;
        }
        return $clean;
    }
}
