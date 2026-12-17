<?php

declare(strict_types=1);

namespace Tahsilat\Service;

use Tahsilat\Exception\ApiErrorException;
use Tahsilat\Exception\AuthenticationException;
use Tahsilat\Exception\InvalidRequestException;
use Tahsilat\Resource\Product;
use Tahsilat\Resource\ProductCategoryGroup;
use Tahsilat\Resource\ProductSearchResult;

/**
 * Service for product operations
 *
 * @package Tahsilat\Service
 */
class ProductService extends AbstractService
{
    /**
     * Create a new product
     *
     * @param array<string, mixed> $params Product parameters
     * @param array<string, mixed> $opts Request options
     * @return Product Product resource
     * @throws AuthenticationException
     */
    public function create(array $params = [], array $opts = []): Product
    {
        $response = $this->request('post', '/products', $this->formatMetadata($params), $opts);

        return new Product($response);
    }

    /**
     * Retrieve a product by ID
     *
     * @param int|string $productId Product ID
     * @param array<string, mixed> $opts Request options
     * @return Product Product resource
     * @throws AuthenticationException
     * @throws ApiErrorException
     * @throws InvalidRequestException
     */
    public function retrieve($productId, array $opts = []): Product
    {
        $response = $this->request('get', '/products/' . $this->pathId($productId, 'Product'), [], $opts);

        return new Product($response);
    }

    /**
     * Update a product
     *
     * The API expects the full set of fields, not a partial patch: `product_name`
     * and `price` are required, and leaving out `is_recurring` turns a subscription
     * product into a one-off product.
     *
     * @param int|string $productId Product ID
     * @param array<string, mixed> $params Product parameters
     * @param array<string, mixed> $opts Request options
     * @return Product Product resource
     * @throws AuthenticationException
     * @throws ApiErrorException
     * @throws InvalidRequestException
     */
    public function update($productId, array $params, array $opts = []): Product
    {
        $response = $this->request('post', '/products/' . $this->pathId($productId, 'Product'), $this->formatMetadata($params), $opts);

        return new Product($response);
    }

    /**
     * Replace the metadata of a product without touching its other fields
     *
     * The list is not merged: entries that are left out are removed.
     *
     * @param int|string $productId Product ID
     * @param array<string, mixed> $metadata Metadata as key-value pairs
     * @param array<string, mixed> $opts Request options
     * @return Product Product resource
     * @throws AuthenticationException
     * @throws ApiErrorException
     * @throws InvalidRequestException
     */
    public function updateMetadata($productId, array $metadata, array $opts = []): Product
    {
        $params = $this->formatMetadata(['metadata' => $metadata]);
        $response = $this->request('post', '/products/update-metadata/' . $this->pathId($productId, 'Product'), $params, $opts);

        return new Product($response);
    }

    /**
     * Search products
     *
     * @param array<string, mixed> $params Filters and pagination; leave empty for the first page
     * @param array<string, mixed> $opts Request options
     * @return ProductSearchResult One page of products
     * @throws AuthenticationException
     * @throws ApiErrorException
     */
    public function search(array $params = [], array $opts = []): ProductSearchResult
    {
        $response = $this->request('get', '/products/search', $params, $opts);

        $products = [];

        foreach ($response['products'] ?? [] as $row) {
            $products[] = new Product($row);
        }

        return new ProductSearchResult(['meta' => $response['meta'] ?? [], 'products' => $products]);
    }

    /**
     * Delete a product
     *
     * @param int|string $productId Product ID
     * @param array<string, mixed> $opts Request options
     * @return bool Always true; a refused deletion throws
     * @throws AuthenticationException
     * @throws ApiErrorException
     * @throws InvalidRequestException
     */
    public function delete($productId, array $opts = []): bool
    {
        $this->request('delete', '/products/' . $this->pathId($productId, 'Product'), [], $opts);

        return true;
    }

    /**
     * List the product categories, grouped
     *
     * @param array<string, mixed> $opts Request options
     * @return ProductCategoryGroup[] Product category group resources
     * @throws AuthenticationException
     */
    public function listCategories(array $opts = []): array
    {
        $response = $this->request('get', '/products/categories', [], $opts);

        $groups = [];

        foreach ($response as $row) {
            if (is_array($row)) {
                $groups[] = new ProductCategoryGroup($row);
            }
        }

        return $groups;
    }
}
