<?php

namespace App\Models\Shop;

use App\Livewire\Concerns\HasShopSelectOptions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

class Brand extends Model
{
    use SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'slug',
        'slug_fa',
    ];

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
        Cache::forget(HasShopSelectOptions::BRANDS_CACHE_KEY);
    }
}
