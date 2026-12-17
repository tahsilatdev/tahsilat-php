<?php

declare(strict_types=1);

namespace Tahsilat\Tests;

use PHPUnit\Framework\TestCase;
use Tahsilat\Exception\InvalidRequestException;
use Tahsilat\Exception\NotFoundException;
use Tahsilat\Tahsilat;
use Tahsilat\TahsilatClient;

class ServiceRequestTest extends TestCase
{
    private ScriptedServer $server;

    private TahsilatClient $client;

    protected function setUp(): void
    {
        $this->server = new ScriptedServer();
        $this->client = new TahsilatClient('sk_test_aaaa', ['api_base' => $this->server->url('/v1')]);
    }

    protected function tearDown(): void
    {
        $this->server->stop();
        Tahsilat::reset();
    }

    public function testEveryServiceSendsTheExpectedRequest(): void
    {
        $client = $this->client;
        $expected = [
            ['POST /v1/payment/3ds', 'amount=100&products=%5B%7B%22price%22%3A100%7D%5D&metadata%5B0%5D%5Bkey%5D=order&metadata%5B0%5D%5Bvalue%5D=5', static fn () => $client->payments->create(['amount' => 100, 'products' => [['price' => 100]], 'metadata' => ['order' => 5]])],
            ['GET /v1/transaction/12', '', static fn () => $client->transactions->retrieve(12)],
            ['POST /v1/transaction/refund', 'transaction_id=12&amount=50', static fn () => $client->transactions->refund(['transaction_id' => 12, 'amount' => 50])],
            ['POST /v1/transaction/resolve-pre-auth', 'transaction_id=12', static fn () => $client->transactions->resolvePreAuth(['transaction_id' => 12])],
            ['POST /v1/subscriptions/12/cancel', '', static fn () => $client->subscriptions->cancel('12')],
            ['GET /v1/bin-lookup?bin_number=48945540', '', static fn () => $client->binLookup->detail(['bin_number' => '48945540'])],
            ['GET /v1/pos/commissions', '', static fn () => $client->commissions->search()],
            ['POST /v1/customers', 'name=John', static fn () => $client->customers->create(['name' => 'John'])],
            ['GET /v1/customers/12', '', static fn () => $client->customers->retrieve(12)],
            ['POST /v1/customers/12', 'name=John', static fn () => $client->customers->update(12, ['name' => 'John'])],
            ['DELETE /v1/customers/12', '', static fn () => $client->customers->delete(12)],
            ['POST /v1/products', 'price=100&category_id=102', static fn () => $client->products->create(['price' => 100, 'category_id' => 102])],
            ['GET /v1/products/12', '', static fn () => $client->products->retrieve(12)],
            ['DELETE /v1/products/12', '', static fn () => $client->products->delete(12)],
        ];

        foreach ($expected as [, , $call]) {
            $call();
        }

        $requests = array_values(array_filter(
            $this->server->requests(),
            static fn (array $request): bool => strpos($request['uri'], 'get-token') === false
        ));

        $this->assertCount(count($expected), $requests);

        foreach ($expected as $index => [$line, $body]) {
            $request = $requests[$index];

            $this->assertSame($line, $request['method'] . ' ' . $request['uri']);
            $this->assertSame($body, $request['body'], $line);
            $this->assertSame('Bearer tok_aaaa', $request['headers']['authorization']);
            $this->assertStringStartsWith('Tahsilat-PHP/' . Tahsilat::VERSION . ' ', $request['headers']['user-agent']);
        }
    }

    public function testIdsThatAreNotNumericAreRejectedBeforeAnyRequest(): void
    {
        $client = $this->client;
        $calls = [
            static fn ($id) => $client->transactions->retrieve($id),
            static fn ($id) => $client->subscriptions->cancel($id),
            static fn ($id) => $client->customers->retrieve($id),
            static fn ($id) => $client->products->delete($id),
        ];

        foreach ($calls as $call) {
            foreach (['1/../../refund', '..', '1?x=1', 'abc', '-1', ''] as $id) {
                try {
                    $call($id);
                    $this->fail("ID '{$id}' must be rejected.");
                } catch (InvalidRequestException $exception) {
                    $this->assertStringContainsString('ID', $exception->getMessage());
                }
            }
        }

        $this->assertSame([], $this->server->requests());
    }

    public function testMissingTransactionKeepsItsExceptionType(): void
    {
        $this->client->setConfig('api_base', $this->server->url('/status/404'));
        $this->client->setAccessToken('tok_manual');

        try {
            $this->client->transactions->retrieve(12);
            $this->fail('An InvalidRequestException was expected.');
        } catch (InvalidRequestException $exception) {
            $this->assertSame(404, $exception->getHttpStatus());
            $this->assertInstanceOf(NotFoundException::class, $exception->getPrevious());
        }
    }

    public function testDebugOutputHidesTheCredentials(): void
    {
        $client = new TahsilatClient('sk_live_verysecretkey');
        $client->setAccessToken('verysecrettoken');

        ob_start();
        var_dump($client, $client->payments);
        $output = (string) ob_get_clean() . print_r($client, true);

        $this->assertStringNotContainsString('verysecret', $output);
        $this->assertStringContainsString('sk_live_***', $output);
    }
}
