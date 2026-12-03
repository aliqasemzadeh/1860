<?php

namespace App\Models\Shop;

use App\Models\Content\Post;
use App\Services\Shop\SitemapService;
use Binafy\LaravelCart\Cartable;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Tags\HasTags;

class Product extends Model implements Cartable
{
    protected $fillable = [
        'name',
        'en_name',
        'description',
        'meta_title',
        'meta_description',
        'slug',
        'slug_fa',
        'file_path',
        'file_name',
        'weight',
        'x_dimension',
        'y_dimension',
        'z_dimension',
        'category_id',
        'brand_id',
        'unit_id',
        'is_active',
    ];

    use HasTags, SoftDeletes;

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    protected static function booted(): void
    {
        $invalidateCaches = function (self $product): void {
            $productId = (int) $product->getKey();

            Cache::forget(SitemapService::CACHE_KEY);
            Cache::forget(self::defaultPriceCacheKey($productId));
            self::forgetViewCache($productId);
            Cache::forget("product.{$productId}.related_products");
            Cache::forget("product.{$productId}.related_posts");
        };

        static::saved($invalidateCaches);
        static::deleted($invalidateCaches);
        static::restored($invalidateCaches);
        static::forceDeleted($invalidateCaches);
    }

    /**
     * Get the category that owns the product.
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->withTrashed();
    }

    /**
     * Get the brand that owns the product.
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class)->withTrashed();
    }

    /**
     * Get the unit that owns the product.
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withTrashed();
    }

    /**
     * Get the colors that belong to the product.
     */
    public function colors(): BelongsToMany
    {
        return $this->belongsToMany(Color::class, 'product_colors')
            ->using(ProductColor::class)
            ->withTimestamps();
    }

    /**
     * Get the warranties that belong to the product.
     */
    public function warranties(): BelongsToMany
    {
        return $this->belongsToMany(Warranty::class, 'product_warranties')
            ->using(ProductWarranty::class)
            ->withTimestamps();
    }

    /**
     * Get the content posts related to the product.
     */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'post_product')->withTimestamps();
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ProductPrice::class);
    }

    /**
     * Get the price fetchers for the product.
     */
    public function priceFetchers(): HasMany
    {
        return $this->hasMany(PriceFetcher::class);
    }

    /**
     * Get the images for the product.
     */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class);
    }

    /**
     * Get the user reviews for the product.
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class);
    }

    /**
     * Get the attribute values for the product.
     */
    public function attributeValues(): HasMany
    {
        return $this->hasMany(ProductAttributeValue::class);
    }

    /**
     * Build the cache key for storing the computed default price payload.
     */
    public static function defaultPriceCacheKey(int $productId): string
    {
        return "product:{$productId}:default-price";
    }

    /**
     * Build the cache key for the public product page payload.
     */
    public static function viewCacheKey(int $productId): string
    {
        return "product:{$productId}:view";
    }

    /**
     * Drop cached storefront payload for a product.
     */
    public static function forgetViewCache(int $productId): void
    {
        Cache::forget(self::viewCacheKey($productId));
    }

    /**
     * Correlated subquery selecting a column from the product's default price row.
     */
    protected function defaultPriceColumnSubquery(string|Expression $column): QueryBuilder
    {
        return DB::table('product_prices')
            ->select($column)
            ->whereColumn('product_prices.product_id', 'products.id')
            ->whereNull('product_prices.deleted_at')
            ->orderByDesc('is_default')
            ->orderByDesc('created_at')
            ->limit(1);
    }

    /**
     * Select effective selling price (sale_price when set and lower, else price).
     */
    public function scopeWithEffectivePrice(Builder $query): Builder
    {
        $sub = $this->defaultPriceColumnSubquery(
            DB::raw('COALESCE(NULLIF(sale_price, 0), price)')
        );

        return $query->addSelect(['effective_price' => $sub]);
    }

    public function scopeOrderByEffectivePrice(Builder $query, string $direction = 'asc'): Builder
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        return $query->orderBy('effective_price', $direction);
    }

    public function scopeWhereEffectivePriceBetween(Builder $query, ?float $min, ?float $max): Builder
    {
        $sub = $this->defaultPriceColumnSubquery(
            DB::raw('COALESCE(NULLIF(sale_price, 0), price)')
        );

        if ($min !== null) {
            $query->whereRaw('('.$sub->toSql().') >= ?', [...$sub->getBindings(), $min]);
        }

        if ($max !== null) {
            $query->whereRaw('('.$sub->toSql().') <= ?', [...$sub->getBindings(), $max]);
        }

        return $query;
    }

    /**
     * Filter by default-price availability (quantity > 0 on the preferred price row).
     */
    public function scopeWhereAvailability(Builder $query, bool $available): Builder
    {
        $sub = $this->defaultPriceColumnSubquery('quantity');

        if ($available) {
            return $query
                ->active()
                ->whereRaw('('.$sub->toSql().') > 0', $sub->getBindings());
        }

        return $query->where(function (Builder $outer) use ($sub): void {
            $outer->where('products.is_active', false)
                ->orWhereRaw('('.$sub->toSql().') IS NULL', $sub->getBindings())
                ->orWhereRaw('('.$sub->toSql().') <= 0', $sub->getBindings());
        });
    }

    /**
     * Only products whose default price row has a real discount (0 < sale_price < price).
     */
    public function scopeWhereDiscounted(Builder $query): Builder
    {
        $sub = $this->defaultPriceColumnSubquery(
            DB::raw('CASE WHEN sale_price > 0 AND sale_price < price THEN 1 ELSE 0 END')
        );

        return $query->whereRaw('('.$sub->toSql().') = 1', $sub->getBindings());
    }

    /**
     * Sort by default-price availability (in-stock first when $inStockFirst is true).
     */
    public function scopeOrderByAvailability(Builder $query, bool $inStockFirst = true): Builder
    {
        $sub = $this->defaultPriceColumnSubquery('quantity');

        return $query->orderByRaw(
            'CASE WHEN products.is_active = 1 AND ('.$sub->toSql().') > 0 THEN 0 ELSE 1 END '.($inStockFirst ? 'asc' : 'desc'),
            $sub->getBindings()
        );
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.$term.'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->where('name', 'like', $like)
                ->orWhere('description', 'like', $like)
                ->orWhere('en_name', 'like', $like);
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('products.is_active', true);
    }

    public function scopeInactive(Builder $query): Builder
    {
        return $query->where('products.is_active', false);
    }

    /**
     * Get the effective regular price based on the product's default price record.
     */
    public function getPriceAttribute(): ?string
    {
        $default = $this->default_price;

        if (! is_array($default)) {
            return null;
        }

        /** @var ProductPrice|null $record */
        $record = $default['record'] ?? null;

        return $record?->price;
    }

    /**
     * Get the effective sale price based on the product's default price record.
     */
    public function getSalePriceAttribute(): ?string
    {
        $default = $this->default_price;

        if (! is_array($default)) {
            return null;
        }

        /** @var ProductPrice|null $record */
        $record = $default['record'] ?? null;

        return $record?->sale_price;
    }

    /**
     * Get the stock quantity based on the product's default price record.
     */
    public function getStockAttribute(): float
    {
        $default = $this->default_price;
        $record = $default['record'] ?? null;

        return $record ? (float) $record->quantity : 0.0;
    }

    /**
     * Check if product is in stock.
     */
    public function getInStockAttribute(): bool
    {
        return $this->is_active && $this->stock > 0;
    }

    public function isPurchasable(?ProductPrice $price = null, float $quantity = 1): bool
    {
        if (! $this->is_active || $price === null || $quantity <= 0) {
            return false;
        }

        return (int) $price->product_id === (int) $this->getKey()
            && (float) $price->quantity >= $quantity;
    }

    /**
     * Get the featured image URL.
     */
    public function getImageUrlAttribute(): ?string
    {
        if (filled($this->file_path)) {
            return url(Storage::url($this->file_path));
        }

        return null;
    }

    /**
     * Get the product SKU fallback.
     */
    public function getSkuAttribute(): string
    {
        return (string) $this->id;
    }

    /**
     * Get the brand name string fallback.
     */
    public function getBrandNameAttribute(): string
    {
        return $this->brand?->name ?? 'Default Brand';
    }

    /**
     * Get the category name string fallback.
     */
    public function getCategoryNameAttribute(): string
    {
        return $this->category?->name ?? '';
    }

    /**
     * انتخاب قیمت پیش‌فرض محصول.
     *
     * منطق:
     * - اگر رکوردی با `is_default = 1` وجود داشته باشد همان انتخاب می‌شود.
     * - در غیر این صورت آخرین قیمت ثبت‌شده انتخاب می‌شود.
     * - اگر quantity برابر 0 بود، «این محصول موجود نیست» برگردانده می‌شود.
     *
     * @return array{record: (ProductPrice|null), available: bool, message: (string|null)}
     */
    public function getDefaultPriceAttribute(): array
    {
        $key = self::defaultPriceCacheKey($this->id);

        $defaultPrice = Cache::rememberForever($key, function (): array {
            // ترجیح با قیمت پیش‌فرض است، در غیر این صورت آخرین قیمت ثبت‌شده
            $price = $this->prices()
                ->orderByDesc('is_default')
                ->orderByDesc('created_at')
                ->first();

            if ($price === null) {
                return [
                    'record' => null,
                    'available' => false,
                    'message' => 'هیچ قیمتی برای این محصول ثبت نشده است.',
                ];
            }

            // اگر تعداد موجودی صفر بود اعلام عدم موجودی
            if ((float) $price->quantity <= 0.0) {
                return [
                    'record' => $price,
                    'available' => false,
                    'message' => 'نا موجود',
                ];
            }

            return [
                'record' => $price,
                'available' => true,
                'message' => null,
            ];
        });

        if (! $this->is_active) {
            $defaultPrice['available'] = false;
            $defaultPrice['message'] = __('general.out_of_stock');
        }

        return $defaultPrice;
    }

    /**
     * Get the price for cart item.
     * This method is required by Cartable interface.
     */
    public function getPrice(): float
    {
        if (! $this->is_active) {
            return 0.0;
        }

        $salePrice = $this->sale_price;
        $regularPrice = $this->price;

        // Return sale price if available, otherwise regular price
        if ($salePrice && $salePrice < $regularPrice) {
            return (float) $salePrice;
        }

        return $regularPrice ? (float) $regularPrice : 0.0;
    }

    /**
     * Canonical public URL: /product/{id}/{slug_fa}.
     */
    public function getUrlAttribute(): string
    {
        return route('product.view', [
            'id' => $this->id,
            'slug' => $this->slug_fa ?: $this->slug,
        ]);
    }
}
