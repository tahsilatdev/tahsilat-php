<?php

declare(strict_types=1);

namespace Tahsilat\Tests;

use PHPUnit\Framework\TestCase;
use Tahsilat\Exception\NetworkException;
use Tahsilat\Exception\RateLimitException;
use Tahsilat\HttpClient\CurlClient;
use Tahsilat\Tahsilat;
use Tahsilat\TahsilatClient;

class TransportTest extends TestCase
{
    private ScriptedServer $server;

    protected function setUp(): void
    {
        $this->server = new ScriptedServer();
    }

    protected function tearDown(): void
    {
        $this->server->stop();
        Tahsilat::reset();
    }

    /**
     * @param array<string, mixed> $config
     * @param string $key
     * @return TahsilatClient
     */
    private function client(array $config = [], string $key = 'sk_test_aaaa'): TahsilatClient
    {
        return new TahsilatClient($key, $config + ['api_base' => $this->server->url('/v1'), 'max_retries' => 1]);
    }

    /**
     * @param callable(): mixed $call
     * @return NetworkException
     */
    private function networkError(callable $call): NetworkException
    {
        try {
            $call();
        } catch (NetworkException $exception) {
            return $exception;
        }

        $this->fail('A NetworkException was expected.');
    }

    public function testPostIsNotRepeatedWhenTheConnectionBreaksAfterSending(): void
    {
        $error = $this->networkError(function (): void {
            (new CurlClient($this->client()))->request('post', $this->server->url('/v1/drop'), [], ['amount' => 1]);
        });

        $this->assertTrue($error->isRequestSent());
        $this->assertFalse($error->isTimeout());
        $this->assertCount(1, $this->server->requests());
    }

    public function testPostIsNotRepeatedByCurlOnAReusedConnection(): void
    {
        $http = new CurlClient($this->client());
        $http->request('get', $this->server->url('/v1/products'));

        $this->networkError(function () use ($http): void {
            $http->request('post', $this->server->url('/v1/drop'), [], ['amount' => 1]);
        });

        $this->assertSame(['GET', 'POST'], array_column($this->server->requests(), 'method'));
    }

    public function testPostIsNotRepeatedAfterATimeout(): void
    {
        $error = $this->networkError(function (): void {
            (new CurlClient($this->client(['timeout' => 1])))->request('post', $this->server->url('/v1/hang'), [], ['amount' => 1]);
        });

        $this->assertTrue($error->isRequestSent());
        $this->assertTrue($error->isTimeout());
        $this->assertCount(1, $this->server->requests());
    }

    public function testGetIsRepeatedWhenTheConnectionBreaks(): void
    {
        $error = $this->networkError(function (): void {
            (new CurlClient($this->client()))->request('get', $this->server->url('/v1/drop'));
        });

        $this->assertTrue($error->isRequestSent());
        $this->assertCount(2, $this->server->requests());
    }

    public function testTruncatedResponseIsReportedAsSent(): void
    {
        $error = $this->networkError(function (): void {
            (new CurlClient($this->client()))->request('post', $this->server->url('/v1/truncated'));
        });

        $this->assertTrue($error->isRequestSent());
        $this->assertCount(1, $this->server->requests());
    }

    public function testRefusedConnectionIsReportedAsNotSent(): void
    {
        $error = $this->networkError(function (): void {
            (new CurlClient($this->client()))->request('post', 'http://127.0.0.1:1/v1/payment/3ds');
        });

        $this->assertFalse($error->isRequestSent());
        $this->assertFalse($error->isTimeout());
    }

    public function testTimeoutDuringTheTlsHandshakeIsReportedAsNotSent(): void
    {
        $error = $this->networkError(function (): void {
            (new CurlClient($this->client(['timeout' => 1])))->request('post', $this->server->url('/v1/x', 'https'));
        });

        $this->assertFalse($error->isRequestSent());
        $this->assertTrue($error->isTimeout());
    }

    public function testFailedTokenRequestMeansThePaymentWasNotSent(): void
    {
        $client = $this->client(['api_base' => $this->server->url('/drop'), 'max_retries' => 0]);

        $error = $this->networkError(static function () use ($client): void {
            $client->payments->create(['amount' => 100]);
        });

        $this->assertFalse($error->isRequestSent());
        $this->assertStringContainsString('the request was not sent', $error->getMessage());
        $this->assertSame(['/drop/token/get-token'], array_column($this->server->requests(), 'uri'));
    }

    public function testOversizedResponseIsRejected(): void
    {
        $error = $this->networkError(function (): void {
            (new CurlClient($this->client()))->request('post', $this->server->url('/v1/too-large'));
        });

        $this->assertStringContainsString('exceeded', $error->getMessage());
        $this->assertTrue($error->isRequestSent());
    }

    public function testRetryAfterHeaderIsRead(): void
    {
        try {
            (new CurlClient($this->client()))->request('post', $this->server->url('/v1/status/429'));
            $this->fail('A RateLimitException was expected.');
        } catch (RateLimitException $exception) {
            $this->assertSame(12, $exception->getRetryAfter());
            $this->assertSame(429, $exception->getHttpStatus());
            $this->assertSame(7, $exception->getErrorCode());
        }
    }

    public function testTwoClientsKeepTheirOwnCredentialsAndOptions(): void
    {
        $first = $this->client(['timeout' => 1], 'sk_test_aaaa');
        $second = $this->client(['timeout' => 60], 'sk_live_bbbb');

        $first->products->retrieve(1);
        $second->products->retrieve(2);
        $first->products->retrieve(3);

        $authorizations = array_map(
            static fn (array $request): string => $request['headers']['authorization'],
            $this->server->requests()
        );

        $this->assertSame(
            ['Bearer sk_test_aaaa', 'Bearer tok_aaaa', 'Bearer sk_live_bbbb', 'Bearer tok_bbbb', 'Bearer tok_aaaa'],
            $authorizations
        );

        $startedAt = microtime(true);
        $error = $this->networkError(function () use ($first): void {
            (new CurlClient($first))->request('post', $this->server->url('/v1/hang'));
        });

        $this->assertTrue($error->isTimeout());
        $this->assertLessThan(10, microtime(true) - $startedAt);
    }

    public function testSetConfigAppliesToAnExistingService(): void
    {
        $client = $this->client(['timeout' => 60]);
        $client->products->retrieve(1);
        $client->setConfig('timeout', 1);
        $client->setConfig('api_base', $this->server->url('/hang'));

        $error = $this->networkError(static function () use ($client): void {
            $client->products->create(['product_name' => 'Test', 'price' => 100]);
        });

        $this->assertTrue($error->isTimeout());
    }

    public function testGlobalSettingsStillApplyToClientsWithoutTheirOwn(): void
    {
        $client = new TahsilatClient('sk_test_aaaa');
        Tahsilat::setTimeout(7);

        $this->assertSame(7, $client->getConfig('timeout'));
        $this->assertSame(5, (new TahsilatClient('sk_test_aaaa', ['timeout' => 5]))->getConfig('timeout'));
        $this->assertSame(7, $client->getConfig('timeout'));
        $this->assertTrue($client->getConfig('verify_ssl_certs'));
        $this->assertSame('v1', $client->getConfig('api_version'));
    }
}
