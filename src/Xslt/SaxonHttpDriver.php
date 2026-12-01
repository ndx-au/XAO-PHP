<?php

declare(strict_types=1);

namespace Xao\Xslt;

use JsonException;
use Xao\Exceptions\TransformException;

/**
 * Server-side XSLT 3.0 driver communicating with the local loopback saxonche
 * sidecar over PHC-native curl_exec().
 */
class SaxonHttpDriver implements XsltDriverInterface
{
    private string $endpointUrl;
    private int $connectTimeoutSeconds;
    private int $timeoutSeconds;

    public function __construct(
        string $endpointUrl = 'http://127.0.0.1:8090/transform',
        int $connectTimeoutSeconds = 2,
        int $timeoutSeconds = 10
    ) {
        $this->endpointUrl = $endpointUrl;
        $this->connectTimeoutSeconds = $connectTimeoutSeconds;
        $this->timeoutSeconds = $timeoutSeconds;
    }

    public function getEndpointUrl(): string
    {
        return $this->endpointUrl;
    }

    /**
     * @param array<string, mixed> $params
     */
    public function transform(string $xml, string $stylesheetPath, array $params = []): string
    {
        try {
            $payload = json_encode(
                [
                    'xml' => $xml,
                    'stylesheet' => $stylesheetPath,
                    'params' => $params === [] ? (object) [] : $params,
                ],
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException $e) {
            throw new TransformException(
                'Failed to encode XSLT transform request payload.',
                'XSLT_ENCODE_ERROR',
                400,
                [],
                0,
                $e
            );
        }

        $ch = curl_init($this->endpointUrl);
        if ($ch === false) {
            throw new TransformException(
                'Failed to initialize HTTP client for XSLT sidecar.',
                'XSLT_SIDECAR_UNREACHABLE',
                502
            );
        }

        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json; charset=utf-8',
            'Accept: text/plain, text/html, application/xml',
        ]);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $this->connectTimeoutSeconds);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeoutSeconds);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($response === false || $httpCode === 0) {
            throw new TransformException(
                'XSLT transformation sidecar is unreachable.',
                'XSLT_SIDECAR_UNREACHABLE',
                502,
                ['curl_error' => $curlErr !== '' ? 'transport_error' : 'empty_response']
            );
        }

        if ($httpCode >= 400) {
            $mappedStatus = ($httpCode === 400 || $httpCode === 403 || $httpCode === 404) ? $httpCode : 502;
            $errorCode = match ($mappedStatus) {
                400 => 'XSLT_BAD_REQUEST',
                403 => 'XSLT_FORBIDDEN',
                404 => 'XSLT_STYLESHEET_NOT_FOUND',
                default => 'XSLT_SIDECAR_ERROR',
            };

            throw new TransformException(
                'XSLT transformation failed with upstream status ' . $httpCode . '.',
                $errorCode,
                $mappedStatus,
                ['upstream_status' => $httpCode]
            );
        }

        return (string) $response;
    }
}
