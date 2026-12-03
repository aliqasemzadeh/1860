<?php

namespace App\Livewire\Main\Product;

use App\Models\Shop\Product;
use App\Models\Shop\ProductPrice;
use App\Support\Seo\Seo;
use Binafy\LaravelCart\Models\Cart;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Component;

class View extends Component
{
    public $id = null;

    public $slug = null;

    public $selectedColorId = null;

    public $selectedWarrantyId = null;

    public $quantity = 1;

    public $selectedImageIndex = 0;

    public function mount($id = null, $slug = null)
    {
        $this->id = $id;
        $this->slug = $slug;

        $product = $this->product;

        if (! $product) {
            abort(404);
        }

        $canonicalSlug = $product->slug_fa ?: $product->slug;
        if ($this->slug === null || $this->slug !== $canonicalSlug) {
            return redirect()->to($product->url, 301);
        }

        $this->applyPreferredSelection($this->availablePrices->first());
    }

    #[Computed]
    public function product()
    {
        if (! $this->id) {
            return null;
        }

        $productId = (int) $this->id;

        return Cache::remember(
            Product::viewCacheKey($productId),
            now()->addHour(),
            fn () => Product::query()
                ->with([
                    'category:id,name,slug,slug_fa',
                    'brand:id,name',
                    'unit:id,name',
                    'tags',
                    'colors',
                    'warranties',
                    'prices' => fn ($query) => $query
                        ->where('quantity', '>', 0)
                        ->with(['color', 'warranty'])
                        ->orderByDesc('is_default')
                        ->orderByDesc('created_at'),
                    'attributeValues.attribute.attributeGroup',
                    'attributeValues.attribute.options',
                    'images',
                ])
                ->whereKey($productId)
                ->first()
        );
    }

    /**
     * Latest in-stock price row per color/warranty combination.
     *
     * @return Collection<int, ProductPrice>
     */
    #[Computed]
    public function availablePrices(): Collection
    {
        if (! $this->product) {
            return collect();
        }

        return $this->product->prices
            ->where('quantity', '>', 0)
            ->groupBy(fn (ProductPrice $price) => ($price->color_id ?? 'null').'-'.($price->warranty_id ?? 'null'))
            ->map(fn (Collection $group) => $group->sortByDesc('created_at')->first())
            ->values()
            ->sortByDesc('is_default')
            ->values();
    }

    /**
     * Colors that currently have at least one in-stock priced variant.
     */
    #[Computed]
    public function availableColors(): Collection
    {
        $colorIds = $this->availablePrices
            ->pluck('color_id')
            ->filter()
            ->unique()
            ->values();

        if ($colorIds->isEmpty()) {
            return collect();
        }

        return $this->product->colors
            ->whereIn('id', $colorIds)
            ->values();
    }

    /**
     * Warranties available for the selected color (or overall if no color selected).
     */
    #[Computed]
    public function availableWarranties(): Collection
    {
        $prices = $this->availablePrices;

        if ($this->selectedColorId) {
            $prices = $prices->where('color_id', $this->selectedColorId);
        }

        $warrantyIds = $prices
            ->pluck('warranty_id')
            ->filter()
            ->unique()
            ->values();

        if ($warrantyIds->isEmpty()) {
            return collect();
        }

        return $this->product->warranties
            ->whereIn('id', $warrantyIds)
            ->values();
    }

    #[Computed]
    public function selectedPrice()
    {
        if (! $this->product || ! $this->product->is_active) {
            return null;
        }

        $prices = $this->availablePrices;

        if ($prices->isEmpty()) {
            return null;
        }

        $match = $prices->first(function (ProductPrice $price) {
            $colorMatches = $this->selectedColorId
                ? (int) $price->color_id === (int) $this->selectedColorId
                : $price->color_id === null;

            $warrantyMatches = $this->selectedWarrantyId
                ? (int) $price->warranty_id === (int) $this->selectedWarrantyId
                : $price->warranty_id === null;

            return $colorMatches && $warrantyMatches;
        });

        return $match ?? $prices->first();
    }

    public function selectColor($colorId)
    {
        $this->selectedColorId = $colorId;
        $this->quantity = 1;

        unset($this->availableWarranties, $this->selectedPrice);

        $compatible = $this->availablePrices->where('color_id', $colorId);

        if ($this->selectedWarrantyId && $compatible->contains(fn (ProductPrice $price) => (int) $price->warranty_id === (int) $this->selectedWarrantyId)) {
            return;
        }

        $this->applyPreferredSelection($compatible->first());
    }

    public function selectWarranty($warrantyId)
    {
        $this->selectedWarrantyId = $warrantyId;
        $this->quantity = 1;
        unset($this->selectedPrice);
    }

    /**
     * Directly select a variant row from the "available variants" list.
     */
    public function selectVariant(int $priceId)
    {
        $price = $this->availablePrices->firstWhere('id', $priceId);

        if (! $price) {
            return;
        }

        $this->applyPreferredSelection($price);
        $this->quantity = 1;
    }

    public function increaseQuantity()
    {
        if ($this->selectedPrice && $this->quantity < $this->selectedPrice->quantity) {
            $this->quantity++;
        }
    }

    public function decreaseQuantity()
    {
        if ($this->quantity > 1) {
            $this->quantity--;
        }
    }

    public function selectImage($index)
    {
        $this->selectedImageIndex = $index;
    }

    #[Computed]
    public function allImages()
    {
        if (! $this->product) {
            return collect();
        }

        $images = collect();

        if ($this->product->file_path) {
            $images->push([
                'type' => 'main',
                'file_path' => $this->product->file_path,
                'file_name' => $this->product->file_name,
            ]);
        }

        foreach ($this->product->images as $image) {
            $images->push([
                'type' => 'additional',
                'file_path' => $image->file_path,
                'file_name' => $image->file_name,
            ]);
        }

        return $images;
    }

    #[Computed]
    public function seo(): Seo
    {
        return Seo::product($this->product, $this->selectedPrice, $this->allImages);
    }

    #[Computed]
    public function currentImage()
    {
        $images = $this->allImages();

        if ($images->isEmpty()) {
            return null;
        }

        $index = min($this->selectedImageIndex, $images->count() - 1);

        return $images->get($index);
    }

    public function toggleActive(): void
    {
        if (! $this->product) {
            Flux::toast(variant: 'danger', text: __('general.product_not_found'));

            return;
        }

        $this->product->update(['is_active' => ! $this->product->is_active]);
        unset(
            $this->product,
            $this->availablePrices,
            $this->availableColors,
            $this->availableWarranties,
            $this->selectedPrice,
            $this->seo,
            $this->highlights,
            $this->specGroups,
        );

        Flux::toast(
            variant: 'success',
            text: $this->product->is_active
                ? __('general.product_activated')
                : __('general.product_deactivated')
        );
    }

    public function addToCart()
    {
        if (! auth()->check()) {
            Flux::toast(variant: 'danger', text: __('general.please_login_to_add_to_cart'));

            return $this->redirect(route('login'), navigate: true);
        }

        if (! $this->product) {
            Flux::toast(variant: 'danger', text: __('general.product_not_found'));

            return;
        }

        if (! $this->product->is_active) {
            Flux::toast(variant: 'danger', text: __('general.product_unavailable'));

            return;
        }

        $selectedPrice = $this->selectedPrice();

        if (! $this->product->isPurchasable($selectedPrice, (float) $this->quantity)) {
            Flux::toast(variant: 'danger', text: __('general.insufficient_quantity'));

            return;
        }

        try {
            $cart = Cart::query()->firstOrCreate(['user_id' => auth()->id()]);

            $options = [];
            if ($this->selectedColorId) {
                $color = $this->availableColors->firstWhere('id', $this->selectedColorId)
                    ?? $this->product->colors->firstWhere('id', $this->selectedColorId);

                if ($color) {
                    $options['color'] = [
                        'id' => $color->id,
                        'name' => $color->name,
                        'hex' => $color->hex,
                    ];
                }
            }

            if ($this->selectedWarrantyId) {
                $warranty = $this->availableWarranties->firstWhere('id', $this->selectedWarrantyId)
                    ?? $this->product->warranties->firstWhere('id', $this->selectedWarrantyId);

                if ($warranty) {
                    $options['warranty'] = [
                        'id' => $warranty->id,
                        'name' => $warranty->name,
                    ];
                }
            }

            $options['price_id'] = $selectedPrice->id;

            $existingItem = $cart->items()
                ->where('itemable_id', $this->product->id)
                ->where('itemable_type', Product::class)
                ->whereJsonContains('options->price_id', $selectedPrice->id)
                ->first();

            if ($existingItem) {
                $newQuantity = $existingItem->quantity + $this->quantity;
                if ($newQuantity <= $selectedPrice->quantity) {
                    $existingItem->increment('quantity', $this->quantity);
                } else {
                    Flux::toast(variant: 'danger', text: __('general.insufficient_quantity'));

                    return;
                }
            } else {
                $cart->storeItem([
                    'itemable' => $this->product,
                    'quantity' => $this->quantity,
                    'options' => json_encode($options),
                ]);
            }

            Flux::toast(variant: 'success', text: __('general.product_added_to_cart'));
            $this->dispatch('main.sidebar.basket.refresh-cart');
            Flux::modal('main.sidebar.basket.modal')->show();
        } catch (\Exception $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());
        }
    }

    /**
     * Technical specifications grouped for the specs tab.
     *
     * @return Collection<string, Collection<int, array{label: string, value: string}>>
     */
    #[Computed]
    public function specGroups(): Collection
    {
        $product = $this->product;

        if (! $product) {
            return collect();
        }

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

                    return ['label' => $value->attribute->label, 'value' => $display];
                })->filter(fn (array $row) => filled($row['value']) && $row['value'] !== '-')->values();

                if ($rows->isNotEmpty()) {
                    $groups->put($groupName, $groups->get($groupName, collect())->merge($rows));
                }
            });

        return $groups;
    }

    /**
     * Top four facts rendered as a 2x2 bento grid under the title.
     */
    #[Computed]
    public function highlights(): Collection
    {
        $product = $this->product;

        if (! $product) {
            return collect();
        }

        $iconFor = fn (string $type): string => match ($type) {
            'number' => 'gauge',
            'boolean' => 'circle-check',
            'select', 'multiselect' => 'layers',
            'date' => 'calendar',
            default => 'cpu',
        };

        $highlights = $product->attributeValues
            ->filter(fn ($value) => $value->attribute)
            ->map(function ($value) use ($iconFor) {
                $display = $value->display_value;

                if (is_array($display)) {
                    $display = implode('، ', $display);
                }

                return [
                    'icon' => $iconFor($value->attribute->type),
                    'label' => $value->attribute->label,
                    'value' => $display,
                ];
            })
            ->filter(fn (array $row) => filled($row['value']) && $row['value'] !== '-')
            ->values();

        $fallbacks = collect([
            ['icon' => 'award', 'label' => __('general.brand'), 'value' => $product->brand?->name],
            ['icon' => 'shield-check', 'label' => __('general.warranties'), 'value' => $this->availableWarranties->isNotEmpty() ? $this->availableWarranties->first()->name : null],
            ['icon' => 'palette', 'label' => __('general.colors'), 'value' => $this->availableColors->isNotEmpty() ? $this->availableColors->count().' '.__('general.colors') : null],
            ['icon' => 'weight', 'label' => __('general.weight'), 'value' => $product->weight ? number_format((float) $product->weight, 0).' '.__('general.gram') : null],
            ['icon' => 'ruler', 'label' => __('general.dimensions'), 'value' => $product->x_dimension && $product->y_dimension ? number_format((float) $product->x_dimension, 0).' × '.number_format((float) $product->y_dimension, 0).' '.__('general.centimeter') : null],
            ['icon' => 'cube', 'label' => __('general.category'), 'value' => $product->category?->name],
        ])->filter(fn (array $row) => filled($row['value']));

        return $highlights->concat($fallbacks)->take(4)->values();
    }

    #[Computed]
    public function relatedProducts()
    {
        $product = $this->product;

        if (! $product || ! $product->category_id) {
            return collect();
        }

        return Cache::remember(
            "product.{$product->id}.related_products",
            now()->addHour(),
            fn () => Product::query()
                ->active()
                ->where('category_id', $product->category_id)
                ->whereKeyNot($product->id)
                ->withEffectivePrice()
                ->orderByAvailability()
                ->orderByDesc('created_at')
                ->take(8)
                ->get()
        );
    }

    #[Computed]
    public function relatedPosts()
    {
        if (! $this->product) {
            return collect();
        }

        $productId = $this->product->id;

        return Cache::remember(
            "product.{$productId}.related_posts",
            now()->addHour(),
            fn () => $this->product
                ->posts()
                ->published()
                ->with('tags')
                ->orderByDesc('published_at')
                ->limit(4)
                ->get()
        );
    }

    private function applyPreferredSelection(?ProductPrice $price): void
    {
        $this->selectedColorId = $price?->color_id;
        $this->selectedWarrantyId = $price?->warranty_id;

        unset($this->availableWarranties, $this->selectedPrice);
    }

    public function render()
    {
        if (! $this->product) {
            abort(404);
        }

        return view('livewire.main.product.view');
    }
}
