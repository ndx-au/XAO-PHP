<?php

declare(strict_types=1);

namespace Xao;

use Xao\Exceptions\TransformException;
use Xao\Exceptions\XaoException;
use Xao\Http\Response;
use Xao\Xslt\ClientSideXslDriver;
use Xao\Xslt\Transformer;

/**
 * Stateless, worker-mode-safe XAO-PHP front controller.
 *
 * Holds zero mutable per-request state so consecutive requests in `phc serve`
 * worker mode cannot leak data across requests.
 */
class AppDoc
{
    private Transformer $transformer;
    private bool $debug;

    /**
     * @var array<string, array{handler: callable, stylesheet: string, contentType: string}>
     */
    private array $routes = [];

    public function __construct(Transformer $transformer, bool $debug = false)
    {
        $this->transformer = $transformer;
        $this->debug = $debug;
    }

    public function isDebugEnabled(): bool
    {
        return $this->debug;
    }

    public function registerRoute(
        string $path,
        callable $handler,
        string $stylesheet,
        string $contentType = 'text/html; charset=utf-8'
    ): void {
        $normalized = self::normalizeRoutePath($path);
        $this->routes[$normalized] = [
            'handler' => $handler,
            'stylesheet' => $stylesheet,
            'contentType' => $contentType,
        ];
    }

    /**
     * Handle an incoming request without mutating any instance or static state.
     *
     * @param array<string, mixed> $query
     */
    public function handle(string $rawPath, array $query = []): Response
    {
        // 1. Validate raw path (decode once to catch %2e%2e traversal)
        $pathOnly = $rawPath;
        $qPos = strpos($pathOnly, '?');
        if ($qPos !== false) {
            $pathOnly = substr($pathOnly, 0, $qPos);
        }

        $decoded = rawurldecode($pathOnly);
        if (str_contains($decoded, "\0") || str_contains($decoded, '\\')) {
            return new Response(400, 'text/plain; charset=utf-8', "Bad Request\n");
        }

        foreach (explode('/', $decoded) as $segment) {
            if ($segment === '..') {
                return new Response(403, 'text/plain; charset=utf-8', "Forbidden\n");
            }
        }

        if ($decoded !== '' && preg_match('/^[a-zA-Z0-9\/_-]+$/', $decoded) !== 1) {
            return new Response(400, 'text/plain; charset=utf-8', "Bad Request\n");
        }

        // 2. Gated debug mode (?xao:XML / ?xao:Text disabled by default)
        $wantsXmlDebug = array_key_exists('xao:XML', $query) || array_key_exists('xao_XML', $query);
        $wantsTextDebug = array_key_exists('xao:Text', $query) || array_key_exists('xao_Text', $query);
        if (($wantsXmlDebug || $wantsTextDebug) && !$this->debug) {
            return new Response(403, 'text/plain; charset=utf-8', "Forbidden: debug mode is disabled.\n");
        }

        // 3. Route lookup
        $normalized = self::normalizeRoutePath($decoded);
        if (!isset($this->routes[$normalized])) {
            return new Response(404, 'text/plain; charset=utf-8', "Not Found\n");
        }

        $route = $this->routes[$normalized];

        try {
            $result = ($route['handler'])($normalized, $query);
            if ($result instanceof DomDoc) {
                $doc = $result;
                $params = [];
                $stylesheet = $route['stylesheet'];
            } elseif (is_array($result) && isset($result['doc']) && $result['doc'] instanceof DomDoc) {
                $doc = $result['doc'];
                $params = is_array($result['params'] ?? null) ? $result['params'] : [];
                $stylesheet = is_string($result['stylesheet'] ?? null) ? $result['stylesheet'] : $route['stylesheet'];
            } else {
                return new Response(500, 'text/plain; charset=utf-8', "Internal Server Error\n");
            }

            if ($this->debug && $wantsXmlDebug) {
                return new Response(200, 'application/xml; charset=utf-8', $doc->toXml(true));
            }
            if ($this->debug && $wantsTextDebug) {
                return new Response(200, 'text/plain; charset=utf-8', $doc->toXml(true));
            }

            $rendered = $this->transformer->transform($doc, $stylesheet, $params);
            $contentType = $this->transformer->getDriver() instanceof ClientSideXslDriver
                ? 'application/xml; charset=utf-8'
                : $route['contentType'];

            return new Response(200, $contentType, $rendered);
        } catch (TransformException $e) {
            $status = $e->getHttpStatus();
            return new Response(
                $status,
                'text/plain; charset=utf-8',
                'Transform Error (' . $e->getErrorCode() . ")\n"
            );
        } catch (XaoException $e) {
            return new Response(
                500,
                'text/plain; charset=utf-8',
                'Application Error (' . $e->getErrorCode() . ")\n"
            );
        }
    }

    private static function normalizeRoutePath(string $path): string
    {
        $trimmed = trim($path, '/');
        return $trimmed === '' ? '/' : '/' . $trimmed;
    }
}
