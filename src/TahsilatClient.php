<?php

declare(strict_types=1);

namespace Tahsilat;

use Tahsilat\Exception\ApiErrorException;
use Tahsilat\Exception\AuthenticationException;
use Tahsilat\Service\AbstractService;
use Tahsilat\Service\CommissionService;
use Tahsilat\Service\CustomerService;
use Tahsilat\Service\PaymentService;
use Tahsilat\Service\ProductService;
use Tahsilat\Service\SubscriptionService;
use Tahsilat\Service\TokenService;
use Tahsilat\Service\TransactionService;
use Tahsilat\Service\BinLookupService;

/**
 * Client for interacting with the Tahsilat API
 *
 * @property-read TransactionService $transactions
 * @property-read CustomerService $customers
 * @property-read PaymentService $payments
 * @property-read ProductService $products
 * @property-read SubscriptionService $subscriptions
 * @property-read TokenService $tokens
 * @property-read CommissionService $commissions
 * @property-read BinLookupService $binLookup
 *
 * @package Tahsilat
 */
class TahsilatClient
{
    private const TOKEN_LIFETIME_SECONDS = 600;

    private const FALLBACK_TOKEN_LIFETIME_SECONDS = 540;

    private const GLOBAL_DEFAULTS = [
        'api_version' => 'getApiVersion',
        'max_retries' => 'getMaxRetries',
        'connect_timeout' => 'getConnectTimeout',
        'timeout' => 'getTimeout',
        'verify_ssl_certs' => 'getVerifySslCerts',
        'ca_bundle_path' => 'getCaBundlePath',
    ];

    /**
     * @var string The API key for authentication
     */
    private string $apiKey;

    /**
     * @var string|null The access token
     */
    private ?string $accessToken = null;

    /**
     * @var int|null Unix timestamp the access token expires at
     */
    private ?int $accessTokenExpiresAt = null;

    /**
     * @var array<string, mixed> Client configuration options
     */
    private array $config;

    /**
     * @var array<string, AbstractService> Service instances
     */
    private array $services = [];

    /**
     * @var array<string, string> Service class mapping
     */
    private const SERVICE_MAP = [
        'transactions' => TransactionService::class,
        'customers' => CustomerService::class,
        'payments' => PaymentService::class,
        'products' => ProductService::class,
        'subscriptions' => SubscriptionService::class,
        'tokens' => TokenService::class,
        'commissions' => CommissionService::class,
        'binLookup' => BinLookupService::class,
    ];

    /**
     * Constructor
     *
     * @param string $apiKey The API key for authentication (sk_test_*, sk_live_*)
     * @param array<string, mixed> $config Configuration options
     * @throws AuthenticationException When API key is invalid
     */
    public function __construct(string $apiKey, array $config = [])
    {
        $this->validateApiKey($apiKey);
        $this->apiKey = $apiKey;

        Tahsilat::setApiKey($apiKey);

        $this->config = $config;

        // The access token is fetched LAZILY on the first API call (see
        // ensureAccessToken): constructing a client is free, no token is
        // wasted per instantiation and the get-token rate limit is spared.
        // The legacy skip_token_fetch option is therefore obsolete but still
        // accepted for backwards compatibility.
    }

    /**
     * Validate API key format
     *
     * @param string $apiKey The API key to validate
     * @return void
     * @throws AuthenticationException When API key is invalid
     */
    private function validateApiKey(string $apiKey): void
    {
        if (empty($apiKey)) {
            throw new AuthenticationException('API key is required');
        }

        // Sanitize and validate the API key format
        $apiKey = trim($apiKey);
        
        if (!preg_match('/^sk_(live|test)_[a-zA-Z0-9]+$/', $apiKey)) {
            throw new AuthenticationException(
                'Invalid API key format. API key must start with "sk_live_" or "sk_test_". ' .
                'Public keys (pk_*) cannot be used for server-side API calls.'
            );
        }
    }

    /**
     * Fetch access token using the API key
     *
     * @return void
     * @throws ApiErrorException When token fetch fails
     * @throws AuthenticationException When authentication fails
     */
    private function fetchAccessToken(): void
    {
        $tokenService = $this->createTokenService();
        $token = $tokenService->getToken();

        if ($token !== null && isset($token->access_token) && !empty($token->access_token)) {
            $this->accessToken = (string) $token->access_token;

            $this->accessTokenExpiresAt = $this->resolveTokenExpiry($token->expires_at);

            Tahsilat::setAccessToken($this->accessToken);
        } else {
            throw new ApiErrorException('Failed to fetch access token', 0, null, null);
        }
    }

    /**
     * Use the reported expiry only when it lies within the API's 10-minute token lifetime
     *
     * @param string|null $expiresAt Reported expiry date
     * @return int Unix timestamp
     */
    private function resolveTokenExpiry(?string $expiresAt): int
    {
        $now = time();
        $timestamp = $expiresAt !== null ? strtotime($expiresAt) : false;

        if ($timestamp !== false && $timestamp > $now && $timestamp <= $now + self::TOKEN_LIFETIME_SECONDS) {
            return $timestamp;
        }

        return $now + self::FALLBACK_TOKEN_LIFETIME_SECONDS;
    }

    /**
     * Token-service factory; overridable so tests can inject a fake HTTP
     * client into the minting path.
     *
     * @return TokenService
     */
    protected function createTokenService(): TokenService
    {
        return new TokenService($this);
    }

    /**
     * Ensure a usable access token exists, minting one when missing or about
     * to expire (60s safety margin). Called before every non-token request.
     *
     * @return void
     * @throws ApiErrorException When token fetch fails
     * @throws AuthenticationException When authentication fails
     */
    public function ensureAccessToken(): void
    {
        if (
            $this->accessToken === null
            || $this->accessTokenExpiresAt === null
            || $this->accessTokenExpiresAt - 60 <= time()
        ) {
            $this->fetchAccessToken();
        }
    }

    /**
     * Force-mint a fresh access token (used after a 401 on an API call).
     *
     * @return void
     * @throws ApiErrorException When token fetch fails
     * @throws AuthenticationException When authentication fails
     */
    public function refreshAccessToken(): void
    {
        $this->fetchAccessToken();
    }

    /**
     * API base URL for THIS client's key (instance-safe: does not depend on
     * the global static key, so two clients can coexist in one process).
     *
     * @return string The API base URL
     */
    public function getApiBase(): string
    {
        $override = $this->config['api_base'] ?? null;

        if (is_string($override) && $override !== '') {
            return rtrim($override, '/') . '/';
        }

        return Tahsilat::apiBaseForKey($this->apiKey);
    }

    /**
     * Magic getter for services
     *
     * @param string $name Service name
     * @return AbstractService
     * @throws \InvalidArgumentException When service doesn't exist
     */
    public function __get(string $name): AbstractService
    {
        if (isset($this->services[$name])) {
            return $this->services[$name];
        }

        if (isset(self::SERVICE_MAP[$name])) {
            $serviceClass = self::SERVICE_MAP[$name];
            $this->services[$name] = new $serviceClass($this);
            return $this->services[$name];
        }

        throw new \InvalidArgumentException("Property {$name} does not exist");
    }

    /**
     * Get the API key
     *
     * @return string The API key
     */
    public function getApiKey(): string
    {
        return $this->apiKey;
    }

    /**
     * Set the API key
     *
     * @param string $apiKey The API key
     * @return void
     * @throws AuthenticationException When the API key is invalid
     */
    public function setApiKey(string $apiKey): void
    {
        $this->validateApiKey($apiKey);
        $this->apiKey = $apiKey;
        Tahsilat::setApiKey($apiKey);

        // Clear cached services and token state; a fresh token is minted
        // lazily on the next request.
        $this->services = [];
        $this->accessToken = null;
        $this->accessTokenExpiresAt = null;
    }

    /**
     * Get the access token
     *
     * @return string|null The access token
     */
    public function getAccessToken(): ?string
    {
        return $this->accessToken;
    }

    /**
     * Set the access token
     *
     * @param string $accessToken The access token
     * @return void
     */
    public function setAccessToken(string $accessToken): void
    {
        $this->accessToken = $accessToken;
        // Manually supplied tokens carry no expiry info; assume just under
        // the API's 10-minute TTL so ensureAccessToken() won't clobber it.
        $this->accessTokenExpiresAt = time() + self::FALLBACK_TOKEN_LIFETIME_SECONDS;
        Tahsilat::setAccessToken($accessToken);
    }

    /**
     * Get configuration value
     *
     * @param string $key Configuration key
     * @param mixed $default Default value
     * @return mixed Configuration value
     */
    public function getConfig(string $key, $default = null)
    {
        if (isset($this->config[$key])) {
            return $this->config[$key];
        }

        if ($default === null && isset(self::GLOBAL_DEFAULTS[$key])) {
            return Tahsilat::{self::GLOBAL_DEFAULTS[$key]}();
        }

        return $default;
    }

    /**
     * Set configuration value
     *
     * @param string $key Configuration key
     * @param mixed $value Configuration value
     * @return void
     */
    public function setConfig(string $key, $value): void
    {
        $this->config[$key] = $value;
    }

    /**
     * Debug info for var_dump, without the credentials
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'apiKey' => substr($this->apiKey, 0, 8) . '***',
            'accessToken' => $this->accessToken === null ? null : '***',
            'accessTokenExpiresAt' => $this->accessTokenExpiresAt,
            'config' => $this->config,
        ];
    }
}
