<?php

declare(strict_types=1);

namespace Tahsilat\Resource;

/**
 * Customer search result resource
 *
 * @property array<string, mixed> $meta Pagination info (`total`, `limit`, `page`, `total_page`)
 * @property Customer[] $customers Customers on this page
 *
 * @package Tahsilat\Resource
 */
class CustomerSearchResult extends ApiResource
{
}
