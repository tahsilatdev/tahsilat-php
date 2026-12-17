<?php

declare(strict_types=1);

namespace Tahsilat\Tests;

use PHPUnit\Framework\TestCase;
use Tahsilat\Resource\ProductCategoryGroup;
use Tahsilat\Service\ProductService;
use Tahsilat\Tahsilat;

class ProductCategoryTest extends TestCase
{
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

    public function testCreateSendsCategoryAndReadsItBack(): void
    {
        $this->fake->queue([
            'status' => true,
            'data' => ['id' => 55195540441484, 'category_id' => 203, 'category_name' => 'Ayakkabı ve Çanta'],
        ]);

        $product = $this->service->create(['product_name' => 'Deri Çanta', 'price' => 100000, 'category_id' => 203]);

        $this->assertSame(203, $this->fake->calls[0]['params']['category_id']);
        $this->assertSame(203, $product->category_id);
        $this->assertSame('Ayakkabı ve Çanta', $product->category_name);
    }

    public function testCreateWithoutCategoryDoesNotSendTheField(): void
    {
        $this->fake->queue(['status' => true, 'data' => ['id' => 55195540441484, 'category_id' => 101]]);

        $this->service->create(['product_name' => 'Deri Çanta', 'price' => 100000]);

        $this->assertArrayNotHasKey('category_id', $this->fake->calls[0]['params']);
    }

    public function testListCategoriesMapsEachGroupToItsOwnResource(): void
    {
        $category = ['id' => 203, 'name' => 'Ayakkabı ve Çanta', 'description' => 'Ayakkabı, bot, çanta.', 'is_default' => false];

        $this->fake->queue([
            'status' => true,
            'data' => [
                ['id' => 1, 'name' => 'Dijital Ürünler', 'categories' => []],
                ['id' => 2, 'name' => 'Fiziksel Ürünler', 'categories' => [$category]],
            ],
        ]);

        $groups = $this->service->listCategories();

        $this->assertSame('GET', strtoupper($this->fake->calls[0]['method']));
        $this->assertStringEndsWith('/v1/products/categories', $this->fake->calls[0]['url']);
        $this->assertCount(2, $groups);
        $this->assertContainsOnlyInstancesOf(ProductCategoryGroup::class, $groups);
        $this->assertSame('Fiziksel Ürünler', $groups[1]->name);
        $this->assertSame([$category], $groups[1]->categories);
    }

    public function testListCategoriesWithNullDataYieldsEmptyList(): void
    {
        $this->fake->queue(['status' => true, 'data' => null]);

        $this->assertSame([], $this->service->listCategories());
    }
}
