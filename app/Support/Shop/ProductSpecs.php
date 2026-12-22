<?php

namespace App\Support\Shop;

use App\Models\Shop\Product;
use Illuminate\Support\Collection;

class ProductSpecs
{
    /**
     * @return Collection<string, Collection<int, array{label: string, value: string}>>
     */
    public static function groups(Product $product): Collection
    {
        $product->loadMissing([
            'brand:id,name',
            'category:id,name,slug,slug_fa',
            'unit:id,name',
            'attributeValues.attribute.attributeGroup',
            'attributeValues.attribute.options',
        ]);

        $groups = collect();

        $general = collect([
            ['label' => __('general.brand'), 'value' => $product->brand?->name],
            ['label' => __('general.category'), 'value' => $product->category?->name],
            ['label' => __('general.product_code'), 'value' => $product->sku],
            ['label' => __('general.unit'), 'value' => $product->unit?->name],
        ])->filter(fn (array $row) => filled($row['value']))->values();

        if ($general->isNotEmpty()) {
            $groups->put(__('general.general_specs'), $general);
        }

        $dimensions = collect([$product->x_dimension, $product->y_dimension, $product->z_dimension])
            ->filter()
            ->map(fn ($dim) => number_format((float) $dim, 0))
            ->implode(' × ');

        $physical = collect([
            ['label' => __('general.weight'), 'value' => $product->weight ? number_format((float) $product->weight, 0).' '.__('general.gram') : null],
            ['label' => __('general.dimensions'), 'value' => $dimensions !== '' ? $dimensions.' '.__('general.centimeter') : null],
        ])->filter(fn (array $row) => filled($row['value']))->values();

        if ($physical->isNotEmpty()) {
            $groups->put(__('general.physical_specs'), $physical);
        }

        $product->attributeValues
            ->filter(fn ($value) => $value->attribute)
            ->groupBy(fn ($value) => $value->attribute->attributeGroup?->name ?? __('general.technical_specifications'))
            ->each(function (Collection $values, string $groupName) use ($groups): void {
                $rows = $values->map(function ($value) {
                    $display = $value->display_value;

                    if (is_array($display)) {
                        $display = implode('، ', $display);
                    }

                    return ['label' => $value->attribute->label, 'value' => (string) $display];
                })->filter(fn (array $row) => filled($row['value']) && $row['value'] !== '-')->values();

                if ($rows->isNotEmpty()) {
                    $groups->put($groupName, $groups->get($groupName, collect())->merge($rows));
                }
            });

        return $groups;
    }

    /**
     * @return list<array{name: string, value: string}>
     */
    public static function additionalProperties(Product $product): array
    {
        $properties = [];

        foreach (self::groups($product) as $rows) {
            foreach ($rows as $row) {
                $properties[] = [
                    'name' => (string) $row['label'],
                    'value' => (string) $row['value'],
                ];
            }
        }

        return $properties;
    }
}
