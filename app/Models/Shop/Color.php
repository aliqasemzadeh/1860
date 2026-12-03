<?php

namespace App\Models\Shop;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

class Color extends Model
{
    use SoftDeletes;

    public const SELECT_CACHE_KEY = 'panel.shop.select.colors';

    /**
     * Mass assignable attributes.
     */
    public $fillable = ['name', 'slug', 'slug_fa', 'hex'];

    protected static function booted(): void
    {
        $invalidate = fn () => static::flushCache();

        static::saved($invalidate);
        static::deleted($invalidate);
        static::restored($invalidate);
        static::forceDeleted($invalidate);
    }

    public static function flushCache(): void
    {
        Cache::forget(self::SELECT_CACHE_KEY);
    }

    /**
     * Model casts.
     */
    public function casts(): array
    {
        return [];
    }

    /**
     * Get the products that have this color.
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_colors')
            ->using(ProductColor::class)
            ->withTimestamps();
    }
}
