<?php

declare(strict_types=1);

namespace Tahsilat\Tests;

use PHPUnit\Framework\TestCase;
use Tahsilat\Exception\ApiErrorException;
use Tahsilat\Exception\InvalidRequestException;
use Tahsilat\Resource\Product;
use Tahsilat\Service\ProductService;
use Tahsilat\Tahsilat;

class ProductServiceTest extends TestCase
{
    private const PRODUCT_ID = 55195540441484;

    private FakeHttpClient $fake;

    private ProductService $service;

    protected function setUp(): void
    {
        $this->fake = new FakeHttpClient();
        $client = new TestableTahsilatClient('sk_test_productkey', $this->fake);
        $client->setAccessToken('tok_ready');
        $this->service = new ProductService($client, $this->fake);
    }

    protected function tearDown(): void
    {
        Tahsilat::reset();
    }

    public function testCreateFormatsMetadata(): void
    {
        $this->fake->queue(['status' => true, 'data' => ['id' => self::PRODUCT_ID]]);

        $this->service->create(['product_name' => 'Deri Çanta', 'price' => 100000, 'metadata' => ['source' => 'web', 'level' => 2]]);

        $this->assertCall('post', '/v1/products');
        $this->assertSame(
            [['key' => 'source', 'value' => 'web'], ['key' => 'level', 'value' => '2']],
            $this->fake->calls[0]['params']['metadata']
        );
    }

    public function testRetrieveReturnsTheResource(): void
    {
        $this->fake->queue(['status' => true, 'data' => ['id' => self::PRODUCT_ID]]);

        $product = $this->service->retrieve(self::PRODUCT_ID);

        $this->assertCall('get', '/v1/products/55195540441484');
        $this->assertInstanceOf(Product::class, $product);
        $this->assertSame(self::PRODUCT_ID, $product->id);
    }

    public function testUpdatePostsTheFieldsToTheResourcePath(): void
    {
        $this->fake->queue(['status' => true, 'data' => ['id' => self::PRODUCT_ID]]);

        $product = $this->service->update(self::PRODUCT_ID, ['product_name' => 'Deri Çanta', 'price' => 100000, 'metadata' => ['source' => 'web']]);

        $this->assertCall('post', '/v1/products/55195540441484');
        $this->assertSame(
            ['product_name' => 'Deri Çanta', 'price' => 100000, 'metadata' => [['key' => 'source', 'value' => 'web']]],
            $this->fake->calls[0]['params']
        );
        $this->assertInstanceOf(Product::class, $product);
    }

    public function testUpdateMetadataSendsOnlyTheMetadata(): void
    {
        $this->fake->queue(['status' => true, 'data' => ['id' => self::PRODUCT_ID]]);

        $this->service->updateMetadata(self::PRODUCT_ID, ['source' => 'web']);

        $this->assertCall('post', '/v1/products/update-metadata/55195540441484');
        $this->assertSame(['metadata' => [['key' => 'source', 'value' => 'web']]], $this->fake->calls[0]['params']);
    }

    public function testSearchReturnsMetaAndResources(): void
    {
        $meta = ['total' => 1, 'limit' => 50, 'page' => 1, 'total_page' => 1];
        $filters = ['metadata' => ['key' => 'source', 'value' => 'web'], 'limit' => 50];
        $this->fake->queue(['status' => true, 'data' => ['meta' => $meta, 'products' => [['id' => self::PRODUCT_ID]]]]);

        $result = $this->service->search($filters);

        $this->assertCall('get', '/v1/products/search');
        $this->assertSame($filters, $this->fake->calls[0]['params']);
        $this->assertSame($meta, $result->meta);
        $this->assertCount(1, $result->products);
        $this->assertInstanceOf(Product::class, $result->products[0]);
        $this->assertSame(self::PRODUCT_ID, $result->products[0]->id);
    }

    public function testSearchWithNullDataYieldsAnEmptyPage(): void
    {
        $this->fake->queue(['status' => true, 'data' => null]);

        $result = $this->service->search();

        $this->assertSame([], $result->meta);
        $this->assertSame([], $result->products);
    }

    public function testDeleteCallsTheResourcePath(): void
    {
        $this->fake->queue(['status' => true, 'data' => null]);

        $this->assertTrue($this->service->delete(self::PRODUCT_ID));
        $this->assertCall('delete', '/v1/products/55195540441484');
    }

    public function testRefusedDeletionThrows(): void
    {
        $this->fake->queueHttpError(409, 'Aktif abonelik var.');

        $this->expectException(ApiErrorException::class);

        $this->service->delete(self::PRODUCT_ID);
    }

    public function testEmptyIdIsRejectedBeforeAnyRequest(): void
    {
        $this->expectException(InvalidRequestException::class);
        $this->expectExceptionMessage('Product ID is required');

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
