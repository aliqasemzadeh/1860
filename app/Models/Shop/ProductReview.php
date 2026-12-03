<?php

namespace App\Models\Shop;

use App\Enums\ProductReviewStatusEnum;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class ProductReview extends Model
{
    protected $fillable = [
        'product_id',
        'user_id',
        'order_id',
        'rating',
        'title',
        'body',
        'status',
        'is_verified_purchase',
        'approved_at',
        'rejected_at',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_verified_purchase' => 'boolean',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'status' => ProductReviewStatusEnum::class,
        ];
    }

    protected static function booted(): void
    {
        $forget = function (self $review): void {
            Cache::forget(self::statsCacheKey((int) $review->product_id));
        };

        static::saved($forget);
        static::deleted($forget);
    }

    public static function statsCacheKey(int $productId): string
    {
        return "product.{$productId}.review_stats";
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', ProductReviewStatusEnum::Approved);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', ProductReviewStatusEnum::Pending);
    }

    /**
     * @return array{average: float, count: int, distribution: array<int, int>}
     */
    public static function statsForProduct(int $productId): array
    {
        return Cache::remember(self::statsCacheKey($productId), now()->addHour(), function () use ($productId) {
            $rows = self::query()
                ->approved()
                ->where('product_id', $productId)
                ->selectRaw('rating, count(*) as aggregate')
                ->groupBy('rating')
                ->pluck('aggregate', 'rating');

            $distribution = [];
            $total = 0;
            $sum = 0;

            for ($rating = 1; $rating <= 5; $rating++) {
                $count = (int) ($rows[$rating] ?? 0);
                $distribution[$rating] = $count;
                $total += $count;
                $sum += $rating * $count;
            }

            return [
                'average' => $total > 0 ? round($sum / $total, 1) : 0.0,
                'count' => $total,
                'distribution' => $distribution,
            ];
        });
    }

    public static function userHasPurchasedProduct(int $userId, int $productId): bool
    {
        return Order::query()
            ->where('user_id', $userId)
            ->whereNotNull('paid_at')
            ->whereHas('items', fn (Builder $query) => $query->where('sku', (string) $productId))
            ->exists();
    }

    public static function latestPaidOrderIdForProduct(int $userId, int $productId): ?int
    {
        return Order::query()
            ->where('user_id', $userId)
            ->whereNotNull('paid_at')
            ->whereHas('items', fn (Builder $query) => $query->where('sku', (string) $productId))
            ->latest('paid_at')
            ->value('id');
    }
}
