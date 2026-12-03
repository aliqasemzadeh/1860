<?php

namespace App\Livewire\Panel\Shop\Product;

use App\Models\Shop\Product;
use App\Models\Shop\ProductWarranty;
use App\Models\Shop\Warranty;
use App\Support\ShopSelectCache;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;

class Warranties extends Component
{
    public Product $product;

    public int $productId;

    public string $warrantySearch = '';

    public ?int $selectedWarrantyId = null;

    public function mount(int $id): void
    {
        $this->authorize('shop_product_warranties_manage');

        $this->product = Product::with('warranties')->findOrFail($id);
        $this->productId = $this->product->id;
    }

    #[On('panel.shop.setting-management.warranty.index.render')]
    public function refreshWarranties(): void
    {
        $this->product->refresh();
        $this->product->load('warranties');
        unset($this->availableWarranties);
    }

    public function addWarranty(): void
    {
        $this->authorize('shop_product_warranties_manage');

        if (! $this->selectedWarrantyId) {
            return;
        }

        ProductWarranty::create([
            'product_id' => $this->product->id,
            'warranty_id' => $this->selectedWarrantyId,
        ]);

        $this->product->refresh();
        $this->product->load('warranties');
        $this->selectedWarrantyId = null;
        $this->warrantySearch = '';
        unset($this->availableWarranties);
        Flux::toast(variant: 'success', text: __('general.warranty_added'));
    }

    public function removeWarranty(int $warrantyId): void
    {
        $this->authorize('shop_product_warranties_manage');

        ProductWarranty::where('product_id', $this->product->id)
            ->where('warranty_id', $warrantyId)
            ->delete();

        $this->product->refresh();
        $this->product->load('warranties');
        unset($this->availableWarranties);
        Flux::toast(variant: 'success', text: __('general.warranty_removed'));
    }

    #[Computed]
    public function availableWarranties()
    {
        $existingWarrantyIds = ProductWarranty::where('product_id', $this->product->id)
            ->pluck('warranty_id')
            ->toArray();

        $warranties = $this->warrantySearch === ''
            ? collect(Cache::remember(ShopSelectCache::WARRANTIES, 300, fn () => Warranty::query()
                ->orderBy('name')
                ->limit(50)
                ->get(['id', 'name', 'slug', 'slug_fa'])))
            : Warranty::query()
                ->where('name', 'like', '%'.$this->warrantySearch.'%')
                ->orderBy('name')
                ->limit(20)
                ->get(['id', 'name', 'slug', 'slug_fa']);

        if ($existingWarrantyIds === []) {
            return $warranties->take(20)->values();
        }

        return $warranties
            ->reject(fn (Warranty $warranty) => in_array($warranty->id, $existingWarrantyIds, true))
            ->take(20)
            ->values();
    }

    #[Layout('layouts.panels.shop')]
    public function render(): View
    {
        $this->authorize('shop_product_warranties_manage');

        return view('livewire.panel.shop.product.warranties');
    }
}
