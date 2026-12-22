<?php

namespace App\Support\Shop;

use App\Models\Shop\Category;
use App\Models\Shop\Product;
use App\Support\Seo\Seo;

class CatalogPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function product(Product $product, bool $detailed = false): array
    {
        $product->loadMissing(['category:id,name,slug,slug_fa', 'brand:id,name']);

        $listPrice = self::numeric($product->price);
        $salePrice = self::numeric($product->sale_price);
        $hasDiscount = $salePrice > 0 && $listPrice > 0 && $salePrice < $listPrice;
        $current = $hasDiscount ? $salePrice : $listPrice;
        $available = ($product->default_price['available'] ?? false) === true;

        $payload = [
            'id' => (int) $product->id,
            'name' => (string) $product->name,
            'en_name' => $product->en_name,
            'sku' => (string) $product->sku,
            'url' => $product->url,
            'brand' => $product->brand?->name,
            'category' => $product->category?->name,
            'category_id' => $product->category_id ? (int) $product->category_id : null,
            'price_toman' => $current > 0 ? $current : null,
            'list_price_toman' => $listPrice > 0 ? $listPrice : null,
            'sale_price_toman' => $hasDiscount ? $salePrice : null,
            'currency' => 'IRT',
            'available' => $available,
            'stock' => (float) $product->stock,
            'image' => $product->image_url,
        ];

        if (! $detailed) {
            return $payload;
        }

        $payload['description'] = Seo::productPlainDescription($product);
        $payload['specs'] = ProductSpecs::groups($product)
            ->map(fn ($rows, $group) => [
                'group' => $group,
                'items' => $rows->values()->all(),
            ])
            ->values()
            ->all();

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public static function category(Category $category): array
    {
        $category->loadMissing('children');

        return [
            'id' => (int) $category->id,
            'name' => (string) $category->name,
            'url' => $category->url,
            'parent_id' => (int) $category->main_category_id ?: null,
            'children' => $category->children->map(fn (Category $child) => [
                'id' => (int) $child->id,
                'name' => (string) $child->name,
                'url' => $child->url,
            ])->values()->all(),
        ];
    }

    protected static function numeric(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        return (float) $value;
    }
}
