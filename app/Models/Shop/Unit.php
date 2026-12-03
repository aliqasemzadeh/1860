<?php

namespace App\Models\Shop;

use App\Livewire\Concerns\HasShopSelectOptions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

class Unit extends Model
{
    use SoftDeletes;

    /**
     * Mass assignable attributes.
     */
    protected $fillable = ['name'];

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
        Cache::forget(HasShopSelectOptions::UNITS_CACHE_KEY);
    }
}
