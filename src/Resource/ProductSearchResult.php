<?php

declare(strict_types=1);

namespace Tahsilat\Resource;

/**
 * Product search result resource
 *
 * @property array<string, mixed> $meta Pagination info (`total`, `limit`, `page`, `total_page`)
 * @property Product[] $products Products on this page
 *
 * @package Tahsilat\Resource
 */
class ProductSearchResult extends ApiResource
{
}
