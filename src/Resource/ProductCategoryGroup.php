<?php

declare(strict_types=1);

namespace Tahsilat\Resource;

/**
 * Product category group resource
 *
 * @property int $id Group ID
 * @property string $name Group name (e.g., "Fiziksel Ürünler")
 * @property array<int, array{id: int, name: string, description: string, is_default: bool}> $categories Categories of the group
 *
 * @package Tahsilat\Resource
 */
class ProductCategoryGroup extends ApiResource
{
}
