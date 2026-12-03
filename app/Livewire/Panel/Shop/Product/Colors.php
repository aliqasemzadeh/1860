<?php

namespace App\Livewire\Panel\Shop\Product;

use App\Models\Shop\Color;
use App\Models\Shop\Product;
use App\Models\Shop\ProductColor;
use App\Support\ShopSelectCache;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class Colors extends Component
{
    public ?Product $product = null;

    public ?int $productId = null;

    public string $colorSearch = '';

    public ?int $selectedColorId = null;

    #[On('panel.shop.product.colors.assign-data')]
    public function assignData($id): void
    {
        $this->product = Product::with('colors')->findOrFail($id);
        $this->productId = $this->product->id;
        $this->colorSearch = '';
        $this->selectedColorId = null;
        Flux::modal('panel.shop.product.colors.modal')->show();
    }

    #[On('panel.shop.setting-management.color.index.render')]
    public function refreshColors(): void
    {
        // Refresh the product to get updated colors list
        if ($this->product) {
            $this->product->refresh();
        }
    }

    public function addColor(): void
    {
        if (! $this->product || ! $this->selectedColorId) {
            return;
        }

        // Create new record
        ProductColor::create([
            'product_id' => $this->product->id,
            'color_id' => $this->selectedColorId,
        ]);

        $this->product->refresh();
        $this->selectedColorId = null;
        $this->colorSearch = '';
        Flux::toast(variant: 'success', text: __('general.color_added'));
    }

    public function removeColor(int $colorId): void
    {
        if (! $this->product) {
            return;
        }

        ProductColor::where('product_id', $this->product->id)
            ->where('color_id', $colorId)
            ->delete();

        $this->product->refresh();
        Flux::toast(variant: 'success', text: __('general.color_removed'));
    }

    #[Computed]
    public function availableColors()
    {
        $existingColorIds = $this->product
            ? ProductColor::where('product_id', $this->product->id)
                ->pluck('color_id')
                ->toArray()
            : [];

        $colors = $this->colorSearch === ''
            ? collect(Cache::remember(ShopSelectCache::COLORS, 300, fn () => Color::query()
                ->orderBy('name')
                ->limit(50)
                ->get(['id', 'name', 'hex'])))
            : Color::query()
                ->where('name', 'like', '%'.$this->colorSearch.'%')
                ->orderBy('name')
                ->limit(20)
                ->get(['id', 'name', 'hex']);

        if ($existingColorIds === []) {
            return $colors->take(20)->values();
        }

        return $colors
            ->reject(fn (Color $color) => in_array($color->id, $existingColorIds, true))
            ->take(20)
            ->values();
    }

    public function render(): View
    {
        return view('livewire.panel.shop.product.colors');
    }
}
