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
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;

class Colors extends Component
{
    public Product $product;

    public int $productId;

    public string $colorSearch = '';

    public ?int $selectedColorId = null;

    public function mount(int $id): void
    {
        $this->authorize('shop_product_colors_manage');

        $this->product = Product::with('colors')->findOrFail($id);
        $this->productId = $this->product->id;
    }

    #[On('panel.shop.setting-management.color.index.render')]
    public function refreshColors(): void
    {
        $this->product->refresh();
        $this->product->load('colors');
        unset($this->availableColors);
    }

    public function addColor(): void
    {
        $this->authorize('shop_product_colors_manage');

        if (! $this->selectedColorId) {
            return;
        }

        ProductColor::create([
            'product_id' => $this->product->id,
            'color_id' => $this->selectedColorId,
        ]);

        $this->product->refresh();
        $this->product->load('colors');
        $this->selectedColorId = null;
        $this->colorSearch = '';
        unset($this->availableColors);
        Flux::toast(variant: 'success', text: __('general.color_added'));
    }

    public function removeColor(int $colorId): void
    {
        $this->authorize('shop_product_colors_manage');

        ProductColor::where('product_id', $this->product->id)
            ->where('color_id', $colorId)
            ->delete();

        $this->product->refresh();
        $this->product->load('colors');
        unset($this->availableColors);
        Flux::toast(variant: 'success', text: __('general.color_removed'));
    }

    #[Computed]
    public function availableColors()
    {
        $existingColorIds = ProductColor::where('product_id', $this->product->id)
            ->pluck('color_id')
            ->toArray();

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

    #[Layout('layouts.panels.shop')]
    public function render(): View
    {
        $this->authorize('shop_product_colors_manage');

        return view('livewire.panel.shop.product.colors');
    }
}
