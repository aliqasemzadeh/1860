<?php

namespace App\Models\Shop;

use App\Support\ShopSelectCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

class Warranty extends Model
{
    use SoftDeletes;

    /**
     * The attributes that are mass assignable.
     */
    public $fillable = ['name', 'slug', 'slug_fa'];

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
        Cache::forget(ShopSelectCache::WARRANTIES);
    }

    /**
     * Model casts.
     */
    public function casts(): array
    {
        return [];
    }

    /**
     * Get the products that have this warranty.
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_warranties')
            ->using(ProductWarranty::class)
            ->withTimestamps();
    }
}
