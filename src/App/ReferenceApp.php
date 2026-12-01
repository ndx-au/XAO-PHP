<?php

declare(strict_types=1);

namespace Xao\App;

use Xao\DomDoc;
use Xao\Exceptions\InvalidSlugException;
use Xao\Exceptions\TransformException;
use Xao\Exceptions\XaoException;
use Xao\Http\Response;
use Xao\Runtime;
use Xao\Xslt\ClientSideXslDriver;
use Xao\Xslt\Transformer;

/**
 * Stateless, worker-mode-safe XAO-PHP reference application.
 *
 * Holds zero mutable per-request state so repeated requests in `phc serve`
 * worker mode cannot leak data across requests.
 */
final class ReferenceApp
{
    private CatalogRepository $repository;
    private Transformer $transformer;
    private bool $debug;
    private string $siteTitle;

    public function __construct(
        CatalogRepository $repository,
        Transformer $transformer,
        bool $debug = false,
        string $siteTitle = 'XAO-PHP Reference Catalog'
    ) {
        $this->repository = $repository;
        $this->transformer = $transformer;
        $this->debug = $debug;
        $this->siteTitle = $siteTitle;
    }

    /**
     * Dispatch an HTTP request without mutating any instance or static state.
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $session
     */
    public function handle(
        string $method,
        string $rawUri,
        array $query = [],
        array $post = [],
        array &$session = []
    ): Response {
        $upperMethod = strtoupper($method);
        $pathOnly = $rawUri;
        $qPos = strpos($pathOnly, '?');
        if ($qPos !== false) {
            $pathOnly = substr($pathOnly, 0, $qPos);
        }

        $decoded = rawurldecode($pathOnly);
        if (str_contains($decoded, "\0") || str_contains($decoded, '\\')) {
            return $this->renderError(400, 'BAD_REQUEST', 'Malformed request path.');
        }

        foreach (explode('/', $decoded) as $segment) {
            if ($segment === '..') {
                return $this->renderError(403, 'FORBIDDEN', 'Path traversal is not allowed.');
            }
        }

        // Gated debug mode (?xao:XML / ?xao:Text disabled in production)
        $wantsXmlDebug = array_key_exists('xao:XML', $query) || array_key_exists('xao_XML', $query);
        $wantsTextDebug = array_key_exists('xao:Text', $query) || array_key_exists('xao_Text', $query);
        if (($wantsXmlDebug || $wantsTextDebug) && !$this->debug) {
            return $this->renderError(403, 'DEBUG_DISABLED', 'Debug mode is disabled.');
        }

        $normalized = self::normalizePath($decoded);

        if ($upperMethod === 'GET' && $normalized === '/health') {
            return new Response(
                200,
                'application/json; charset=utf-8',
                json_encode(Runtime::health(), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n"
            );
        }

        if ($upperMethod === 'GET' && ($normalized === '/' || $normalized === '/catalog')) {
            return $this->handleCatalogIndex($query, $wantsXmlDebug, $wantsTextDebug);
        }

        if ($upperMethod === 'GET' && $normalized === '/catalog.xml') {
            return $this->handleCatalogXml($query);
        }

        if (str_starts_with($normalized, '/catalog/')) {
            $rest = substr($normalized, strlen('/catalog/'));
            if (str_ends_with($rest, '/notes')) {
                $slug = substr($rest, 0, -strlen('/notes'));
                if ($upperMethod !== 'POST') {
                    return $this->renderError(405, 'METHOD_NOT_ALLOWED', 'POST required for adding notes.');
                }
                return $this->handleAddNote($slug, $post, $session);
            }

            if ($upperMethod === 'GET') {
                return $this->handleCatalogDetail($rest, $session, $wantsXmlDebug, $wantsTextDebug);
            }
        }

        return $this->renderError(404, 'NOT_FOUND', 'Route not found.');
    }

    /**
     * @param array<string, mixed> $query
     */
    private function handleCatalogIndex(array $query, bool $wantsXmlDebug, bool $wantsTextDebug): Response
    {
        $category = isset($query['category']) && is_string($query['category']) ? $query['category'] : null;
        $requestTag = isset($query['tag']) && is_string($query['tag']) ? substr($query['tag'], 0, 64) : '';

        try {
            $doc = $this->repository->listItems($category);
        } catch (InvalidSlugException $e) {
            return $this->renderError($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage());
        }

        return $this->renderDoc(
            $doc,
            'catalog-index.xsl',
            [
                'siteTitle' => $this->siteTitle,
                'activeCategory' => $category ?? '',
                'requestTag' => $requestTag,
            ],
            $wantsXmlDebug,
            $wantsTextDebug
        );
    }

    /**
     * @param array<string, mixed> $query
     */
    private function handleCatalogXml(array $query): Response
    {
        $category = isset($query['category']) && is_string($query['category']) ? $query['category'] : null;

        try {
            $doc = $this->repository->listItems($category);
        } catch (InvalidSlugException $e) {
            return $this->renderError($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage());
        }

        return new Response(200, 'application/xml; charset=utf-8', $doc->toXml(true));
    }

    /**
     * @param array<string, mixed> $session
     */
    private function handleCatalogDetail(
        string $slug,
        array &$session,
        bool $wantsXmlDebug,
        bool $wantsTextDebug,
        string $flashMessage = '',
        int $status = 200
    ): Response {
        try {
            $doc = $this->repository->getItemBySlug($slug);
        } catch (InvalidSlugException $e) {
            return $this->renderError($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage());
        }

        if ($doc === null) {
            return $this->renderError(404, 'ITEM_NOT_FOUND', 'Catalog item not found.');
        }

        $csrfToken = CsrfGuard::token($session);

        return $this->renderDoc(
            $doc,
            'catalog-detail.xsl',
            [
                'siteTitle' => $this->siteTitle,
                'csrfToken' => $csrfToken,
                'flashMessage' => $flashMessage,
            ],
            $wantsXmlDebug,
            $wantsTextDebug,
            $status
        );
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $session
     */
    private function handleAddNote(string $slug, array $post, array &$session): Response
    {
        try {
            $validSlug = SlugValidator::validate($slug);
        } catch (InvalidSlugException $e) {
            return $this->renderError($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage());
        }

        $submittedToken = isset($post['csrf_token']) && is_string($post['csrf_token']) ? $post['csrf_token'] : null;
        if (!CsrfGuard::verify($session, $submittedToken)) {
            return $this->renderError(403, 'CSRF_INVALID', 'Missing or invalid CSRF token.');
        }

        $author = isset($post['author']) && is_string($post['author']) ? $post['author'] : '';
        $note = isset($post['note']) && is_string($post['note']) ? $post['note'] : '';

        try {
            $this->repository->addNote($validSlug, $author, $note);
        } catch (XaoException $e) {
            $status = $e->getErrorCode() === 'ITEM_NOT_FOUND' ? 404 : 400;
            return $this->renderError($status, $e->getErrorCode(), $e->getMessage());
        }

        return $this->handleCatalogDetail($validSlug, $session, false, false, 'Note saved.', 201);
    }

    /**
     * @param array<string, string> $params
     */
    private function renderDoc(
        DomDoc $doc,
        string $stylesheet,
        array $params,
        bool $wantsXmlDebug,
        bool $wantsTextDebug,
        int $status = 200
    ): Response {
        if ($this->debug && $wantsXmlDebug) {
            return new Response($status, 'application/xml; charset=utf-8', $doc->toXml(true));
        }
        if ($this->debug && $wantsTextDebug) {
            return new Response($status, 'text/plain; charset=utf-8', $doc->toXml(true));
        }

        try {
            $rendered = $this->transformer->transform($doc, $stylesheet, $params);
            $contentType = $this->transformer->getDriver() instanceof ClientSideXslDriver
                ? 'application/xml; charset=utf-8'
                : 'text/html; charset=utf-8';
            return new Response($status, $contentType, $rendered);
        } catch (TransformException $e) {
            return new Response(
                $e->getHttpStatus(),
                'text/plain; charset=utf-8',
                'Transform Error (' . $e->getErrorCode() . ")\n"
            );
        }
    }

    private function renderError(int $status, string $code, string $message): Response
    {
        $doc = new DomDoc('error');
        $doc->ndAppendToRoot('status', (string) $status);
        $doc->ndAppendToRoot('code', $code);
        $doc->ndAppendToRoot('message', $message);

        try {
            $rendered = $this->transformer->transform($doc, 'error.xsl', ['siteTitle' => $this->siteTitle]);
            $contentType = $this->transformer->getDriver() instanceof ClientSideXslDriver
                ? 'application/xml; charset=utf-8'
                : 'text/html; charset=utf-8';
            return new Response($status, $contentType, $rendered);
        } catch (TransformException) {
            return new Response($status, 'text/plain; charset=utf-8', "{$code}: {$message}\n");
        }
    }

    private static function normalizePath(string $path): string
    {
        $trimmed = trim($path, '/');
        return $trimmed === '' ? '/' : '/' . $trimmed;
    }
}
