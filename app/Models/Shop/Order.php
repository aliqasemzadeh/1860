<?php

namespace App\Models\Shop;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Morilog\Jalali\Jalalian;

class Order extends Model
{
    protected $fillable = [
        'user_id',
        'order_number',
        'status',
        'currency',
        'subtotal_amount',
        'discount_amount',
        'tax_amount',
        'shipping_method_id',
        'shipping_zone_id',
        'shipping_amount',
        'shipping_estimated_days',
        'tracking_code',
        'total_amount',
        'shipping_address',
        'billing_address',
        'customer_note',
        'meta',
        'payment_gateway',
        'payment_transaction_id',
        'payment_reference_id',
        'payment_card_pan',
        'payment_ip',
        'payment_fee_percent',
        'payment_fee_amount',
        'payment_payable_amount',
        'paid_at',
        'shipped_at',
        'delivered_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'shipping_address' => 'array',
            'billing_address' => 'array',
            'meta' => 'array',
            'subtotal_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'shipping_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'payment_fee_percent' => 'decimal:2',
            'payment_fee_amount' => 'decimal:2',
            'payment_payable_amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function reviewInvites(): HasMany
    {
        return $this->hasMany(ProductReviewInvite::class);
    }

    public function shippingMethod(): BelongsTo
    {
        return $this->belongsTo(ShippingMethod::class);
    }

    public function shippingZone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class);
    }

    public function getPaymentGatewayLabelAttribute(): ?string
    {
        if (! $this->payment_gateway) {
            return null;
        }

        $key = 'general.payment_gateway_'.$this->payment_gateway;

        return __($key) !== $key ? __($key) : $this->payment_gateway;
    }

    public function getResolvedPaymentTransactionIdAttribute(): ?string
    {
        return $this->payment_transaction_id
            ?? data_get($this->meta, 'payment_transaction_id');
    }

    public function getResolvedPaymentReferenceIdAttribute(): ?string
    {
        return $this->payment_reference_id
            ?? data_get($this->meta, 'payment_receipt.reference_id')
            ?? data_get($this->meta, 'payment_receipt.details.SaleReferenceId');
    }

    public function getResolvedPaymentCardPanAttribute(): ?string
    {
        return $this->payment_card_pan
            ?? data_get($this->meta, 'payment_receipt.details.CardHolderPan');
    }

    public function getShippingProvinceNameAttribute(): ?string
    {
        $provinceId = data_get($this->shipping_address, 'province_id');

        if ($provinceId === null) {
            return data_get($this->shipping_address, 'province');
        }

        $provinces = require lang_path('fa/provinces.php');

        return $provinces[$provinceId] ?? null;
    }

    public function getShippingCityNameAttribute(): ?string
    {
        $provinceId = data_get($this->shipping_address, 'province_id');
        $cityId = data_get($this->shipping_address, 'city_id');

        if ($provinceId === null || $cityId === null) {
            return data_get($this->shipping_address, 'city');
        }

        $cities = require lang_path('fa/cities.php');
        $city = $cities[$provinceId][$cityId] ?? null;

        return is_array($city) ? ($city['name'] ?? null) : $city;
    }

    /**
     * Generate a unique order number.
     */
    public static function generateOrderNumber(): string
    {
        $year = Jalalian::now()->getYear();
        $lastOrder = self::where('order_number', 'like', "ORD-{$year}-%")
            ->orderBy('order_number', 'desc')
            ->first();

        if ($lastOrder) {
            $parts = explode('-', $lastOrder->order_number);
            $number = (int) end($parts) + 1;
        } else {
            $number = 1;
        }

        return sprintf('ORD-%d-%06d', $year, $number);
    }
}
