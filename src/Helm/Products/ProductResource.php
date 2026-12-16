<?php

declare(strict_types=1);

namespace Helm\Products;

use Helm\Products\Models\Product;
use Helm\Resources\Resource;

/** @extends Resource<Product> */
final class ProductResource extends Resource
{
    /**
     * Serialize a product for JSON response.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $product = $this->resource;
        return [
            'id'        => $product->id,
            'slug'      => $product->slug,
            'type'      => $product->type,
            'label'     => $product->label,
            'version'   => $product->version,
            'hp'        => $product->hp,
            'footprint' => $product->footprint,
            'rate'      => $product->rate,
            'range'     => $product->range,
            'capacity'  => $product->capacity,
            'chance'    => $product->chance,
            'mult_a'    => $product->mult_a,
            'mult_b'    => $product->mult_b,
            'mult_c'    => $product->mult_c,
            'mult_d'    => $product->mult_d,
            'mult_e'    => $product->mult_e,
            'mult_f'    => $product->mult_f,
        ];
    }
}
