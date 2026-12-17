<?php

declare(strict_types=1);

namespace Tahsilat\Tests;

use PHPUnit\Framework\TestCase;
use Tahsilat\Exception\ApiErrorException;
use Tahsilat\Exception\InvalidRequestException;
use Tahsilat\Resource\Customer;
use Tahsilat\Service\CustomerService;
use Tahsilat\Tahsilat;

class CustomerServiceTest extends TestCase
{
    private const CUSTOMER_ID = 55195540441484;

    private FakeHttpClient $fake;

    private CustomerService $service;

    protected function setUp(): void
    {
        $this->fake = new FakeHttpClient();
        $client = new TestableTahsilatClient('sk_test_customerkey', $this->fake);
        $client->setAccessToken('tok_ready');
        $this->service = new CustomerService($client, $this->fake);
    }

    protected function tearDown(): void
    {
        Tahsilat::reset();
    }

    public function testCreateFormatsMetadata(): void
    {
        $this->fake->queue(['status' => true, 'data' => ['id' => self::CUSTOMER_ID]]);

        $this->service->create(['name' => 'Ayşe', 'lastname' => 'Yılmaz', 'metadata' => ['source' => 'web', 'level' => 2]]);

        $this->assertCall('post', '/v1/customers');
        $this->assertSame(
            [['key' => 'source', 'value' => 'web'], ['key' => 'level', 'value' => '2']],
            $this->fake->calls[0]['params']['metadata']
        );
    }

    public function testRetrieveReturnsTheResource(): void
    {
        $this->fake->queue(['status' => true, 'data' => ['id' => self::CUSTOMER_ID]]);

        $customer = $this->service->retrieve(self::CUSTOMER_ID);

        $this->assertCall('get', '/v1/customers/55195540441484');
        $this->assertInstanceOf(Customer::class, $customer);
        $this->assertSame(self::CUSTOMER_ID, $customer->id);
    }

    public function testUpdatePostsTheFieldsToTheResourcePath(): void
    {
        $this->fake->queue(['status' => true, 'data' => ['id' => self::CUSTOMER_ID]]);

        $customer = $this->service->update(self::CUSTOMER_ID, ['name' => 'Ayşe', 'lastname' => 'Yılmaz', 'metadata' => ['source' => 'web']]);

        $this->assertCall('post', '/v1/customers/55195540441484');
        $this->assertSame(
            ['name' => 'Ayşe', 'lastname' => 'Yılmaz', 'metadata' => [['key' => 'source', 'value' => 'web']]],
            $this->fake->calls[0]['params']
        );
        $this->assertInstanceOf(Customer::class, $customer);
    }

    public function testSearchReturnsMetaAndResources(): void
    {
        $meta = ['total' => 1, 'limit' => 50, 'page' => 1, 'total_page' => 1];
        $filters = ['metadata' => ['key' => 'source', 'value' => 'web'], 'limit' => 50];
        $this->fake->queue(['status' => true, 'data' => ['meta' => $meta, 'customers' => [['id' => self::CUSTOMER_ID]]]]);

        $result = $this->service->search($filters);

        $this->assertCall('get', '/v1/customers/search');
        $this->assertSame($filters, $this->fake->calls[0]['params']);
        $this->assertSame($meta, $result->meta);
        $this->assertCount(1, $result->customers);
        $this->assertInstanceOf(Customer::class, $result->customers[0]);
        $this->assertSame(self::CUSTOMER_ID, $result->customers[0]->id);
    }

    public function testSearchWithNullDataYieldsAnEmptyPage(): void
    {
        $this->fake->queue(['status' => true, 'data' => null]);

        $result = $this->service->search();

        $this->assertSame([], $result->meta);
        $this->assertSame([], $result->customers);
    }

    public function testDeleteCallsTheResourcePath(): void
    {
        $this->fake->queue(['status' => true, 'data' => null]);

        $this->assertTrue($this->service->delete(self::CUSTOMER_ID));
        $this->assertCall('delete', '/v1/customers/55195540441484');
    }

    public function testRefusedDeletionThrows(): void
    {
        $this->fake->queueHttpError(409, 'Aktif abonelik var.');

        $this->expectException(ApiErrorException::class);

        $this->service->delete(self::CUSTOMER_ID);
    }

    public function testEmptyIdIsRejectedBeforeAnyRequest(): void
    {
        $this->expectException(InvalidRequestException::class);
        $this->expectExceptionMessage('Customer ID is required');

        try {
            $this->service->delete(0);
        } finally {
            $this->assertSame([], $this->fake->calls);
        }
    }

    private function assertCall(string $method, string $path): void
    {
        $this->assertSame($method, $this->fake->calls[0]['method']);
        $this->assertStringEndsWith($path, $this->fake->calls[0]['url']);
    }
}
