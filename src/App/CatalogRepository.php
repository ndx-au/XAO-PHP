<?php

declare(strict_types=1);

namespace Xao\App;

use PDO;
use Xao\DbToXml;
use Xao\DomDoc;
use Xao\Exceptions\XaoException;

/**
 * Self-contained SQLite PDO catalog & documentation repository backed by Xao\DbToXml.
 */
final class CatalogRepository
{
    private PDO $pdo;
    private DbToXml $dbToXml;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->dbToXml = new DbToXml();
    }

    /**
     * Open (and deterministically initialize/seed) a SQLite catalog database.
     */
    public static function open(string $dbPath): self
    {
        if ($dbPath !== ':memory:') {
            $dir = dirname($dbPath);
            if ($dir !== '' && !is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
        }

        $pdo = new PDO('sqlite:' . $dbPath);
        $repo = new self($pdo);
        $repo->initializeSchema();
        $repo->seedIfEmpty();
        return $repo;
    }

    public function initializeSchema(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS catalog_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                slug TEXT NOT NULL UNIQUE,
                title TEXT NOT NULL,
                category TEXT NOT NULL,
                summary TEXT NOT NULL,
                body TEXT NOT NULL,
                created_at TEXT NOT NULL
            )'
        );

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS catalog_notes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                item_slug TEXT NOT NULL,
                author TEXT NOT NULL,
                note TEXT NOT NULL,
                created_at TEXT NOT NULL
            )'
        );
    }

    public function seedIfEmpty(): void
    {
        $stmt = $this->pdo->query('SELECT COUNT(*) AS cnt FROM catalog_items');
        $row = $stmt !== false ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        $count = is_array($row) && isset($row['cnt']) ? (int) $row['cnt'] : 0;
        if ($count > 0) {
            return;
        }

        $items = [
            [
                'slug' => 'xao-domdoc',
                'title' => 'XAO DomDoc Core',
                'category' => 'core',
                'summary' => 'Strict PHP 8 DOMDocument and DOMXPath wrapper with deterministic XML serialization.',
                'body' => 'DomDoc encapsulates XML document construction, XPath querying, and safe node consumption across PHC and PHP 8.4.',
                'created_at' => '2026-01-10T00:00:00Z',
            ],
            [
                'slug' => 'xao-dbtoxml',
                'title' => 'PDO DbToXml Serializer',
                'category' => 'data',
                'summary' => 'Converts PDO queries, PDOStatements, and iterables into well-formed XML documents.',
                'body' => 'DbToXml replaces legacy PEAR DB fetchers with native PDO and SQLite support while keeping XML output deterministic.',
                'created_at' => '2026-01-11T00:00:00Z',
            ],
            [
                'slug' => 'xao-xslt3',
                'title' => 'XSLT 3.0 Sidecar Pipeline',
                'category' => 'presentation',
                'summary' => 'Server-side XSLT 3.0 transformation via SaxonHttpDriver over loopback curl_exec().',
                'body' => 'Supports XSLT 3.0 features including expand-text, xsl:mode, and typed parameters with compiled stylesheet caching.',
                'created_at' => '2026-01-12T00:00:00Z',
            ],
            [
                'slug' => 'phc-worker-mode',
                'title' => 'PHC Worker Mode Safety',
                'category' => 'runtime',
                'summary' => 'Stateless front controller design for zero leaked state across persistent PHC workers.',
                'body' => 'AppDoc holds zero mutable per-request state so consecutive requests in phc serve worker mode remain isolated.',
                'created_at' => '2026-01-13T00:00:00Z',
            ],
        ];

        $insert = $this->pdo->prepare(
            'INSERT INTO catalog_items (slug, title, category, summary, body, created_at)
             VALUES (:slug, :title, :category, :summary, :body, :created_at)'
        );
        foreach ($items as $item) {
            $insert->execute($item);
        }
    }

    /**
     * Serialize catalog items to a DomDoc (<catalog><item>...</item></catalog>).
     */
    public function listItems(?string $category = null): DomDoc
    {
        if ($category !== null && $category !== '') {
            $validCat = SlugValidator::validate($category);
            return $this->dbToXml->fromQuery(
                $this->pdo,
                'SELECT id, slug, title, category, summary, created_at FROM catalog_items WHERE category = :category ORDER BY id ASC',
                [':category' => $validCat],
                'catalog',
                'item'
            );
        }

        return $this->dbToXml->fromQuery(
            $this->pdo,
            'SELECT id, slug, title, category, summary, created_at FROM catalog_items ORDER BY id ASC',
            [],
            'catalog',
            'item'
        );
    }

    /**
     * Serialize a single catalog item and its notes to a DomDoc, or return null if not found.
     */
    public function getItemBySlug(string $slug): ?DomDoc
    {
        $validSlug = SlugValidator::validate($slug);

        $itemDoc = $this->dbToXml->fromQuery(
            $this->pdo,
            'SELECT id, slug, title, category, summary, body, created_at FROM catalog_items WHERE slug = :slug LIMIT 1',
            [':slug' => $validSlug],
            'items',
            'item'
        );

        $itemNodes = $itemDoc->arrGetByXpath('/items/item');
        if (count($itemNodes) === 0) {
            return null;
        }

        $notesDoc = $this->dbToXml->fromQuery(
            $this->pdo,
            'SELECT id, item_slug, author, note, created_at FROM catalog_notes WHERE item_slug = :slug ORDER BY id ASC',
            [':slug' => $validSlug],
            'notes',
            'note'
        );

        $detail = new DomDoc('catalog_detail');
        $detail->ndConsumeDoc($itemDoc);
        $detail->ndConsumeDoc($notesDoc);
        return $detail;
    }

    /**
     * Append a note to an existing catalog item.
     */
    public function addNote(string $slug, string $author, string $note): int
    {
        $validSlug = SlugValidator::validate($slug);

        $cleanAuthor = trim($author);
        $cleanNote = trim($note);
        if ($cleanAuthor === '' || $cleanNote === '') {
            throw new XaoException('Author and note text are required.', 'NOTE_INVALID_INPUT');
        }

        $check = $this->pdo->prepare('SELECT id FROM catalog_items WHERE slug = :slug LIMIT 1');
        $check->execute([':slug' => $validSlug]);
        if ($check->fetch(PDO::FETCH_ASSOC) === false) {
            throw new XaoException('Catalog item not found.', 'ITEM_NOT_FOUND', ['slug' => $validSlug]);
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO catalog_notes (item_slug, author, note, created_at)
             VALUES (:slug, :author, :note, :created_at)'
        );
        $stmt->execute([
            ':slug' => $validSlug,
            ':author' => substr($cleanAuthor, 0, 80),
            ':note' => substr($cleanNote, 0, 500),
            ':created_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }
}
