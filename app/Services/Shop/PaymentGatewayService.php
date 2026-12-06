<?php

namespace App\Services\Shop;

use App\Settings\PaymentSettings;
use Illuminate\Support\Facades\Storage;

class PaymentGatewayService
{
    /**
     * Drivers that are installment/BNPL by default.
     *
     * @var list<string>
     */
    public const DEFAULT_INSTALLMENT_DRIVERS = [
        'torobpay',
        'azki',
        'etebarino',
        'snapppay',
        'digipay',
        'toman',
    ];

    public function __construct(
        protected PaymentSettings $settings,
    ) {}

    /**
     * @return array<string, array{enabled: bool, fee_percent: float, is_installment: bool, logo_path: ?string, label: string, logo_url: ?string}>
     */
    public function allConfigured(): array
    {
        $drivers = array_keys(config('payment.drivers', []));
        $stored = $this->settings->gateways ?? [];
        $result = [];

        foreach ($drivers as $driver) {
            $item = $stored[$driver] ?? $this->defaultGateway($driver);

            $result[$driver] = [
                'enabled' => (bool) ($item['enabled'] ?? false),
                'fee_percent' => (float) ($item['fee_percent'] ?? 0),
                'is_installment' => (bool) ($item['is_installment'] ?? in_array($driver, self::DEFAULT_INSTALLMENT_DRIVERS, true)),
                'logo_path' => $item['logo_path'] ?? null,
                'label' => $this->label($driver),
                'logo_url' => $this->logoUrl($item['logo_path'] ?? null),
            ];
        }

        return $result;
    }

    /**
     * @return array<string, array{enabled: bool, fee_percent: float, is_installment: bool, logo_path: ?string, label: string, logo_url: ?string}>
     */
    public function enabled(): array
    {
        return array_filter(
            $this->allConfigured(),
            fn (array $gateway): bool => $gateway['enabled'] === true,
        );
    }

    public function isEnabled(string $driver): bool
    {
        return array_key_exists($driver, $this->enabled());
    }

    public function get(string $driver): ?array
    {
        $all = $this->allConfigured();

        return $all[$driver] ?? null;
    }

    public function feeAmount(string $driver, float|int|string $total): int
    {
        $gateway = $this->get($driver);
        $percent = (float) ($gateway['fee_percent'] ?? 0);

        if ($percent <= 0) {
            return 0;
        }

        return (int) round(((float) $total) * $percent / 100);
    }

    public function payableAmount(string $driver, float|int|string $total): int
    {
        return (int) round((float) $total) + $this->feeAmount($driver, $total);
    }

    public function label(string $driver): string
    {
        $key = 'general.payment_gateway_'.$driver;
        $translated = __($key);

        return $translated !== $key ? $translated : $driver;
    }

    public function logoUrl(?string $path): ?string
    {
        if (! filled($path)) {
            return null;
        }

        return Storage::disk('public')->url($path);
    }

    /**
     * @return array{enabled: bool, fee_percent: float, is_installment: bool, logo_path: null}
     */
    public function defaultGateway(string $driver): array
    {
        return [
            'enabled' => $driver === config('payment.default'),
            'fee_percent' => 0.0,
            'is_installment' => in_array($driver, self::DEFAULT_INSTALLMENT_DRIVERS, true),
            'logo_path' => null,
        ];
    }

    /**
     * Build the default gateways map for settings migration/seed.
     *
     * @return array<string, array{enabled: bool, fee_percent: float, is_installment: bool, logo_path: null}>
     */
    public static function defaultGatewaysMap(): array
    {
        $map = [];

        foreach (array_keys(config('payment.drivers', [])) as $driver) {
            $map[$driver] = [
                'enabled' => $driver === config('payment.default'),
                'fee_percent' => 0.0,
                'is_installment' => in_array($driver, self::DEFAULT_INSTALLMENT_DRIVERS, true),
                'logo_path' => null,
            ];
        }

        return $map;
    }
}
