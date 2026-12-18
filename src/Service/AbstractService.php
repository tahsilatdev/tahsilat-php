<?php

declare(strict_types=1);

namespace Tahsilat\Service;

use Tahsilat\Exception\ApiErrorException;
use Tahsilat\Exception\InvalidRequestException;
use Tahsilat\Exception\NetworkException;
use Tahsilat\HttpClient\CurlClient;
use Tahsilat\HttpClient\HttpClientInterface;
use Tahsilat\TahsilatClient;
use Tahsilat\Util\ErrorCode;

/**
 * Abstract base class for all services
 *
 * @package Tahsilat\Service
 */
abstract class AbstractService
{
    /**
     * @var TahsilatClient The client instance
     */
    protected TahsilatClient $client;

    /**
     * @var HttpClientInterface HTTP client instance
     */
    protected HttpClientInterface $httpClient;

    /**
     * Constructor
     *
     * @param TahsilatClient $client The client instance
     * @param HttpClientInterface|null $httpClient Custom HTTP client (tests)
     */
    public function __construct(TahsilatClient $client, ?HttpClientInterface $httpClient = null)
    {
        $this->client = $client;
        $this->httpClient = $httpClient ?? new CurlClient($client);
    }

    /**
     * Make an API request
     *
     * @param string $method HTTP method
     * @param string $path API path
     * @param array<string, mixed> $params Request parameters
     * @param array<string, mixed> $opts Request options
     * @return array<string, mixed> Response data
     * @throws ApiErrorException When the API returns an error
     */
    protected function request(string $method, string $path, array $params = [], array $opts = []): array
    {
        $isTokenPath = strpos($path, 'token/get-token') !== false;

        // Instance-scoped base URL and Authorization: two clients (e.g. live
        // and sandbox) can coexist in one process without clobbering each
        // other through the global statics.
        $url = $this->client->getApiBase() . ltrim($path, '/');

        // Prepare headers
        $headers = [];
        if (isset($opts['headers']) && is_array($opts['headers'])) {
            $headers = $opts['headers'];
            unset($opts['headers']);
        }

        // Set content type for POST requests
        if (strtoupper($method) === 'POST' && !isset($headers['Content-Type'])) {
            $headers['Content-Type'] = 'application/x-www-form-urlencoded';
        }

        if ($isTokenPath) {
            $headers['Authorization'] = 'Bearer ' . $this->client->getApiKey();
        } else {
            // Lazily mint (or refresh a nearly-expired) access token.
            $this->acquireToken(function (): void {
                $this->client->ensureAccessToken();
            });
            $headers['Authorization'] = 'Bearer ' . $this->client->getAccessToken();
        }

        try {
            $response = $this->httpClient->request($method, $url, $headers, $params);
        } catch (ApiErrorException $exception) {
            if ($isTokenPath || !$this->isTokenRejected($exception)) {
                throw $exception;
            }

            // The token was revoked/expired server-side: mint a fresh one and
            // retry exactly once, then let any failure surface.
            $this->acquireToken(function (): void {
                $this->client->refreshAccessToken();
            });
            $headers['Authorization'] = 'Bearer ' . $this->client->getAccessToken();

            $response = $this->httpClient->request($method, $url, $headers, $params);
        }

        // Unwrap the {status, message, errors, error_code, data} envelope.
        // array_key_exists: a success with "data": null must yield an empty
        // resource, not a resource built from the envelope itself.
        if (array_key_exists('data', $response)) {
            return is_array($response['data']) ? $response['data'] : [];
        }

        return $response;
    }

    /**
     * Obtain an access token, reporting a network failure as a request that was never sent
     *
     * @param callable(): void $obtain
     * @return void
     * @throws NetworkException When the token request fails
     */
    private function acquireToken(callable $obtain): void
    {
        try {
            $obtain();
        } catch (NetworkException $exception) {
            throw NetworkException::forRequest(
                'Could not obtain an access token, so the request was not sent. ' . $exception->getMessage(),
                false,
                $exception->isTimeout(),
                $exception
            );
        }
    }

    /**
     * Check if the API rejected the access token
     *
     * @param ApiErrorException $exception
     * @return bool
     */
    private function isTokenRejected(ApiErrorException $exception): bool
    {
        return $exception->getHttpStatus() === 401
            || ($exception->getHttpStatus() === 403 && (int) $exception->getErrorCode() === ErrorCode::INVALID_TOKEN);
    }

    /**
     * Validate a resource ID for use in a request path
     *
     * @param int|string $id Resource ID
     * @param string $name Name used in the error message
     * @return string
     * @throws InvalidRequestException When the ID is empty or not numeric
     */
    protected function pathId($id, string $name): string
    {
        if (empty($id)) {
            throw new InvalidRequestException("{$name} ID is required");
        }

        $id = trim((string) $id);

        if (!ctype_digit($id)) {
            throw new InvalidRequestException("{$name} ID must contain only digits");
        }

        return $id;
    }

    /**
     * Convert the metadata parameter to the indexed key-value format of the API
     *
     * @param array<string, mixed> $params Request parameters
     * @return array<string, mixed>
     */
    protected function formatMetadata(array $params): array
    {
        if (!isset($params['metadata']) || !is_array($params['metadata'])) {
            return $params;
        }

        $formattedMetadata = [];

        foreach ($params['metadata'] as $key => $value) {
            $formattedMetadata[] = [
                'key' => (string) $key,
                'value' => (string) $value
            ];
        }

        $params['metadata'] = $formattedMetadata;

        return $params;
    }

    /**
     * Build query string from parameters
     *
     * @param array<string, mixed> $params Parameters
     * @return string Query string
     */
    protected function buildQueryString(array $params): string
    {
        return http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }
}
