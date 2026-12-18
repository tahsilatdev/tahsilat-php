<?php

declare(strict_types=1);

namespace Tahsilat\HttpClient;

use Tahsilat\Exception\NetworkException;
use Tahsilat\Tahsilat;
use Tahsilat\TahsilatClient;
use CurlHandle;

/**
 * cURL based HTTP client implementation
 *
 * @package Tahsilat\HttpClient
 */
class CurlClient implements HttpClientInterface
{
    private const MAX_RESPONSE_BYTES = 10485760;

    private const NOT_SENT_ERRORS = [
        CURLE_COULDNT_RESOLVE_PROXY,
        CURLE_COULDNT_RESOLVE_HOST,
        CURLE_COULDNT_CONNECT,
        CURLE_SSL_CONNECT_ERROR,
        CURLE_SSL_CACERT,
    ];

    /**
     * @var CurlHandle|resource|null cURL handle (CurlHandle in PHP 8+, resource in PHP 7.x)
     */
    private $curlHandle;

    /**
     * @var TahsilatClient|null Client whose options apply; the global settings apply without one
     */
    private ?TahsilatClient $client;

    /**
     * @var bool Whether this is a token request
     */
    private bool $isTokenRequest = false;

    /**
     * Constructor
     *
     * @param TahsilatClient|null $client Client whose connection options apply
     * @throws NetworkException When cURL extension is not available
     */
    public function __construct(?TahsilatClient $client = null)
    {
        $this->client = $client;
        $this->initializeCurl();
    }

    /**
     * Initialize cURL handle
     *
     * @return void
     * @throws NetworkException When cURL extension is not available
     */
    private function initializeCurl(): void
    {
        if (!extension_loaded('curl')) {
            throw NetworkException::forRequest('cURL extension is not available', false);
        }

        $handle = curl_init();
        if ($handle === false) {
            throw NetworkException::forRequest('Failed to initialize cURL', false);
        }

        $this->curlHandle = $handle;
    }

    /**
     * Build the cURL options shared by every request
     *
     * @return array<int, mixed>
     */
    private function buildDefaultOptions(): array
    {
        $options = [
            CURLOPT_CONNECTTIMEOUT => (int) $this->option('connect_timeout', Tahsilat::getConnectTimeout()),
            CURLOPT_TIMEOUT => (int) $this->option('timeout', Tahsilat::getTimeout()),
            CURLOPT_FAILONERROR => false,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            // Security: Disable following redirects to prevent SSRF
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
        ];

        // SSL options - always verify in production
        if ($this->option('verify_ssl_certs', Tahsilat::getVerifySslCerts())) {
            $options[CURLOPT_SSL_VERIFYPEER] = true;
            $options[CURLOPT_SSL_VERIFYHOST] = 2;

            $caBundlePath = $this->option('ca_bundle_path', Tahsilat::getCaBundlePath());
            if ($caBundlePath !== null) {
                $options[CURLOPT_CAINFO] = $caBundlePath;
            }
        } else {
            // Warning: Only disable SSL verification in development environments
            $options[CURLOPT_SSL_VERIFYPEER] = false;
            $options[CURLOPT_SSL_VERIFYHOST] = 0;
        }

        // Set user agent
        $curlVersion = curl_version();
        $curlVersionString = is_array($curlVersion) ? ($curlVersion['version'] ?? 'unknown') : 'unknown';

        $options[CURLOPT_USERAGENT] = sprintf(
            'Tahsilat-PHP/%s (PHP %s; cURL %s)',
            Tahsilat::VERSION,
            PHP_VERSION,
            $curlVersionString
        );

        return $options;
    }

    /**
     * Read a connection option of the client
     *
     * @param string $name Option name
     * @param mixed $default Global setting
     * @return mixed
     */
    private function option(string $name, $default)
    {
        return $this->client === null ? $default : $this->client->getConfig($name, $default);
    }

    /**
     * Set whether this is a token request
     *
     * @param bool $isTokenRequest Whether this is a token request
     * @return void
     */
    public function setIsTokenRequest(bool $isTokenRequest): void
    {
        $this->isTokenRequest = $isTokenRequest;
    }

    /**
     * {@inheritdoc}
     */
    public function request(string $method, string $url, array $headers = [], array $params = []): array
    {
        if ($this->curlHandle === null) {
            $this->initializeCurl();
        }

        $opts = $this->buildDefaultOptions();
        $opts[CURLOPT_URL] = $url;
        $opts[CURLOPT_CUSTOMREQUEST] = strtoupper($method);

        // Check if this is a token request
        $this->isTokenRequest = strpos($url, '/token/get-token') !== false;

        // Merge headers
        $headers = array_merge($this->getDefaultHeaders(), $headers);
        $opts[CURLOPT_HTTPHEADER] = $this->formatHeaders($headers);

        // Handle parameters based on method
        $upperMethod = strtoupper($method);
        if (($upperMethod === 'GET' || $upperMethod === 'DELETE') && !empty($params)) {
            $opts[CURLOPT_URL] .= '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        } elseif (!empty($params)) {
            $contentType = $headers['Content-Type'] ?? '';
            if (strpos($contentType, 'application/json') !== false) {
                $jsonData = json_encode($params, JSON_THROW_ON_ERROR);
                $opts[CURLOPT_POSTFIELDS] = $jsonData;
            } else {
                $opts[CURLOPT_POSTFIELDS] = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
            }
        }

        $isSafeToRepeat = $upperMethod === 'GET' || $this->isTokenRequest;

        // cURL silently resends a request when a reused connection turns out to be closed
        $opts[CURLOPT_FRESH_CONNECT] = !$isSafeToRepeat;

        $response = $this->send($opts, $isSafeToRepeat);

        return ResponseParser::parse($response['status'], $response['body'], $response['retry_after']);
    }

    /**
     * Send a request, repeating it only when that cannot duplicate its effect
     *
     * @param array<int, mixed> $opts cURL options
     * @param bool $isSafeToRepeat Whether the request may be sent twice
     * @return array{status: int, body: string, retry_after: string|null}
     * @throws NetworkException When the request fails
     */
    private function send(array $opts, bool $isSafeToRepeat): array
    {
        $maxRetries = (int) $this->option('max_retries', Tahsilat::getMaxRetries());

        for ($attempt = 0; ; $attempt++) {
            try {
                return $this->execute($opts);
            } catch (NetworkException $exception) {
                $mayRepeat = $isSafeToRepeat || (!$exception->isRequestSent() && !$exception->isTimeout());

                if ($attempt >= $maxRetries || !$mayRepeat) {
                    throw $exception;
                }

                // Exponential backoff with jitter (max 2 seconds)
                usleep(min(($attempt + 1) * 500000 + random_int(0, 100000), 2000000));
            }
        }
    }

    /**
     * Execute a single attempt
     *
     * @param array<int, mixed> $opts cURL options
     * @return array{status: int, body: string, retry_after: string|null}
     * @throws NetworkException When the request fails
     */
    private function execute(array $opts): array
    {
        $handle = $this->curlHandle;
        $body = '';
        $retryAfter = null;
        $isTooLarge = false;

        $opts[CURLOPT_HEADERFUNCTION] = static function ($handle, string $line) use (&$retryAfter): int {
            if (stripos($line, 'Retry-After:') === 0) {
                $retryAfter = trim(substr($line, strlen('Retry-After:')));
            }

            return strlen($line);
        };
        $opts[CURLOPT_WRITEFUNCTION] = static function ($handle, string $chunk) use (&$body, &$isTooLarge): int {
            if (strlen($body) + strlen($chunk) > self::MAX_RESPONSE_BYTES) {
                $isTooLarge = true;

                return 0;
            }

            $body .= $chunk;

            return strlen($chunk);
        };

        // The handle is reused: without a reset the previous request's body is sent again
        curl_reset($handle);
        curl_setopt_array($handle, $opts);

        if (curl_exec($handle) === false) {
            if ($isTooLarge) {
                throw NetworkException::forRequest(
                    sprintf('The Tahsilat API response exceeded %d bytes', self::MAX_RESPONSE_BYTES),
                    true
                );
            }

            $errno = curl_errno($handle);

            throw NetworkException::forRequest(
                sprintf('cURL error %d: %s', $errno, curl_error($handle)),
                $this->isRequestSent($errno),
                $errno === CURLE_OPERATION_TIMEOUTED
            );
        }

        return [
            'status' => (int) curl_getinfo($handle, CURLINFO_HTTP_CODE),
            'body' => $body,
            'retry_after' => $retryAfter,
        ];
    }

    /**
     * Determine whether a failed request may have reached the API
     *
     * @param int $errno cURL error number
     * @return bool
     */
    private function isRequestSent(int $errno): bool
    {
        if (in_array($errno, self::NOT_SENT_ERRORS, true)) {
            return false;
        }

        if ($errno !== CURLE_OPERATION_TIMEOUTED) {
            return true;
        }

        return (int) curl_getinfo($this->curlHandle, CURLINFO_REQUEST_SIZE) > 0;
    }

    /**
     * Get default headers
     *
     * @return array<string, string> Default headers
     */
    private function getDefaultHeaders(): array
    {
        $headers = [
            'Accept' => 'application/json',
            'Accept-Language' => 'tr',
            'Content-Type' => 'application/x-www-form-urlencoded',
        ];

        // For token requests, always use API key
        // For other requests, use access token if available, otherwise use API key
        if ($this->isTokenRequest) {
            $apiKey = Tahsilat::getApiKey();
            if ($apiKey !== null) {
                $headers['Authorization'] = 'Bearer ' . $apiKey;
            }
        } else {
            $accessToken = Tahsilat::getAccessToken();
            $apiKey = Tahsilat::getApiKey();

            if ($accessToken !== null) {
                $headers['Authorization'] = 'Bearer ' . $accessToken;
            } elseif ($apiKey !== null) {
                $headers['Authorization'] = 'Bearer ' . $apiKey;
            }
        }

        return $headers;
    }

    /**
     * Format headers for cURL
     *
     * @param array<string, string> $headers Headers array
     * @return array<int, string> Formatted headers
     */
    private function formatHeaders(array $headers): array
    {
        $formatted = [];
        foreach ($headers as $key => $value) {
            // Sanitize header values to prevent header injection
            $key = str_replace(["\r", "\n"], '', (string) $key);
            $value = str_replace(["\r", "\n"], '', (string) $value);
            $formatted[] = $key . ': ' . $value;
        }
        return $formatted;
    }

    /**
     * Destructor - cleanup curl handle
     *
     * Note: curl_close() is deprecated since PHP 8.0 (no-op) and formally deprecated in 8.5
     * The handle is automatically cleaned up by PHP's garbage collector
     */
    public function __destruct()
    {
        // PHP 8.0+: curl_close() has no effect, handle is auto-cleaned by GC
        // PHP 7.x: we need to explicitly close the handle
        if (PHP_VERSION_ID < 80000 && $this->curlHandle !== null) {
            if (is_resource($this->curlHandle) && get_resource_type($this->curlHandle) === 'curl') {
                curl_close($this->curlHandle);
            }
        }

        $this->curlHandle = null;
    }
}