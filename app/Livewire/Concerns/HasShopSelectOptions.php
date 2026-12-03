<?php

namespace App\Livewire\Concerns;

use App\Models\Shop\Brand;
use App\Models\Shop\Category;
use App\Models\Shop\Unit;
use App\Support\ShopSelectCache;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;

trait HasShopSelectOptions
{
    #[Computed]
    public function categories(): Collection
    {
        $search = $this->category_search ?? '';
        $selectedId = $this->category_id ?? null;

        $categories = $search === ''
            ? collect(Cache::remember(ShopSelectCache::CATEGORIES, 300, fn () => $this->baseCategoriesQuery()->get(['id', 'name', 'main_category_id'])))
            : $this->baseCategoriesQuery()
                ->where('name', 'like', '%'.$search.'%')
                ->get(['id', 'name', 'main_category_id']);

        if ($selectedId && ! $categories->contains('id', $selectedId)) {
            $selectedCategory = Category::with('main_category')
                ->where('id', $selectedId)
                ->where('main_category_id', '!=', 0)
                ->first(['id', 'name', 'main_category_id']);

            if ($selectedCategory) {
                $categories = $categories->prepend($selectedCategory)->values();
            }
        }

        return $categories;
    }

    #[Computed]
    public function brands(): Collection
    {
        $search = $this->brand_search ?? '';
        $selectedId = $this->brand_id ?? null;

        $brands = $search === ''
            ? collect(Cache::remember(ShopSelectCache::BRANDS, 300, fn () => $this->baseBrandsQuery()->get(['id', 'name'])))
            : $this->baseBrandsQuery()
                ->where('name', 'like', '%'.$search.'%')
                ->get(['id', 'name']);

        if ($selectedId && ! $brands->contains('id', $selectedId)) {
            $selectedBrand = Brand::query()->whereKey($selectedId)->first(['id', 'name']);

            if ($selectedBrand) {
                $brands = $brands->prepend($selectedBrand)->values();
            }
        }

        return $brands;
    }

    #[Computed]
    public function units(): Collection
    {
        $search = $this->unit_search ?? '';
        $selectedId = $this->unit_id ?? null;

        $units = $search === ''
            ? collect(Cache::remember(ShopSelectCache::UNITS, 300, fn () => $this->baseUnitsQuery()->get(['id', 'name'])))
            : $this->baseUnitsQuery()
                ->where('name', 'like', '%'.$search.'%')
                ->get(['id', 'name']);

        if ($selectedId && ! $units->contains('id', $selectedId)) {
            $selectedUnit = Unit::query()->whereKey($selectedId)->first(['id', 'name']);

            if ($selectedUnit) {
                $units = $units->prepend($selectedUnit)->values();
            }
        }

        return $units;
    }

    protected function baseCategoriesQuery()
    {
        return Category::query()
            ->where('main_category_id', '!=', 0)
            ->with('main_category')
            ->orderBy('name')
            ->limit(20);
    }

    protected function baseBrandsQuery()
    {
        return Brand::query()
            ->orderBy('name')
            ->limit(20);
    }

    protected function baseUnitsQuery()
    {
        return Unit::query()
            ->orderBy('name')
            ->limit(20);
    }
}
