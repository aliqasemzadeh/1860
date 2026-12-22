<?php

namespace App\Services\Shop;

use App\Models\Shop\Category;
use App\Models\Shop\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class CatalogQueryService
{
    public function products(?string $query = null, ?int $categoryId = null, int $perPage = 24): LengthAwarePaginator
    {
        $perPage = max(1, min($perPage, 48));

        return Product::query()
            ->active()
            ->with(['category:id,name,slug,slug_fa', 'brand:id,name'])
            ->withEffectivePrice()
            ->when(filled($query), fn ($builder) => $builder->search((string) $query))
            ->when($categoryId, function ($builder) use ($categoryId) {
                $ids = $this->categoryIds($categoryId);
                $builder->whereIn('category_id', $ids);
            })
            ->orderByAvailability()
            ->orderBy('name')
            ->paginate($perPage);
    }

    public function product(int $id): ?Product
    {
        return Product::query()
            ->active()
            ->with([
                'category:id,name,slug,slug_fa',
                'brand:id,name',
                'unit:id,name',
                'attributeValues.attribute.attributeGroup',
                'attributeValues.attribute.options',
            ])
            ->withEffectivePrice()
            ->whereKey($id)
            ->first();
    }

    /**
     * @return Collection<int, Category>
     */
    public function categories(): Collection
    {
        return Category::query()
            ->with(['children' => fn ($query) => $query->orderBy('sort_order')->orderBy('name')])
            ->where('main_category_id', 0)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return list<int>
     */
    public function categoryIds(int $categoryId): array
    {
        $category = Category::query()->with('children')->find($categoryId);

        if (! $category) {
            return [$categoryId];
        }

        return array_values(array_unique([
            (int) $category->id,
            ...$category->children->pluck('id')->map(fn ($id) => (int) $id)->all(),
        ]));
    }
}
