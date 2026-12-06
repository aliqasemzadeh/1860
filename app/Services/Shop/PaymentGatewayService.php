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

    /**
     * Config keys managed by the application at runtime (not editable in admin).
     *
     * @var list<string>
     */
    public const SYSTEM_KEYS = [
        'callbackUrl',
        'success_url',
        'cancel_url',
        'successReturnUrl',
        'failureReturnUrl',
        'fallbackUrl',
    ];

    public function __construct(
        protected PaymentSettings $settings,
    ) {}

    /**
     * @return array<string, array{
     *     enabled: bool,
     *     fee_percent: float,
     *     is_installment: bool,
     *     logo_path: ?string,
     *     display_name: ?string,
     *     credentials: array<string, mixed>,
     *     label: string,
     *     logo_url: ?string
     * }>
     */
    public function allConfigured(): array
    {
        $drivers = array_keys(config('payment.drivers', []));
        $stored = $this->settings->gateways ?? [];
        $result = [];

        foreach ($drivers as $driver) {
            $item = $stored[$driver] ?? $this->defaultGateway($driver);
            $displayName = filled($item['display_name'] ?? null) ? (string) $item['display_name'] : null;

            $result[$driver] = [
                'enabled' => (bool) ($item['enabled'] ?? false),
                'fee_percent' => (float) ($item['fee_percent'] ?? 0),
                'is_installment' => (bool) ($item['is_installment'] ?? in_array($driver, self::DEFAULT_INSTALLMENT_DRIVERS, true)),
                'logo_path' => $item['logo_path'] ?? null,
                'display_name' => $displayName,
                'credentials' => $this->credentialsFor($driver, $item['credentials'] ?? []),
                'label' => $displayName ?: $this->translatedLabel($driver),
                'logo_url' => $this->logoUrl($item['logo_path'] ?? null),
            ];
        }

        return $result;
    }

    /**
     * Active gateways first, then by label.
     *
     * @return array<string, array{
     *     enabled: bool,
     *     fee_percent: float,
     *     is_installment: bool,
     *     logo_path: ?string,
     *     display_name: ?string,
     *     credentials: array<string, mixed>,
     *     label: string,
     *     logo_url: ?string
     * }>
     */
    public function sortedForAdmin(): array
    {
        $all = $this->allConfigured();

        uasort($all, function (array $a, array $b): int {
            if ($a['enabled'] !== $b['enabled']) {
                return $a['enabled'] ? -1 : 1;
            }

            return strcmp($a['label'], $b['label']);
        });

        return $all;
    }

    /**
     * @return array<string, array{
     *     enabled: bool,
     *     fee_percent: float,
     *     is_installment: bool,
     *     logo_path: ?string,
     *     display_name: ?string,
     *     credentials: array<string, mixed>,
     *     label: string,
     *     logo_url: ?string
     * }>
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
        $gateway = $this->get($driver);

        if ($gateway && filled($gateway['display_name'] ?? null)) {
            return (string) $gateway['display_name'];
        }

        return $this->translatedLabel($driver);
    }

    public function translatedLabel(string $driver): string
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
     * Scalar editable fields for a driver (config defaults, excluding system keys).
     *
     * @return array<string, scalar|null>
     */
    public function editableFields(string $driver): array
    {
        $config = config("payment.drivers.{$driver}", []);
        $fields = [];

        foreach ($config as $key => $value) {
            if (in_array($key, self::SYSTEM_KEYS, true)) {
                continue;
            }

            if (is_array($value) || is_object($value) || is_callable($value)) {
                continue;
            }

            $fields[$key] = $value;
        }

        return $fields;
    }

    /**
     * Credentials for the admin form: stored values overlay config defaults.
     *
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    public function credentialsFor(string $driver, array $stored = []): array
    {
        $defaults = $this->editableFields($driver);
        $credentials = [];

        foreach ($defaults as $key => $default) {
            $credentials[$key] = array_key_exists($key, $stored)
                ? $stored[$key]
                : $default;
        }

        return $credentials;
    }

    /**
     * Full driver config for shetabit (defaults + stored credentials).
     *
     * @return array<string, mixed>
     */
    public function mergedDriverConfig(string $driver): array
    {
        $base = config("payment.drivers.{$driver}", []);
        $stored = $this->settings->gateways[$driver]['credentials'] ?? [];
        $editable = $this->editableFields($driver);

        foreach ($editable as $key => $default) {
            if (! array_key_exists($key, $stored)) {
                continue;
            }

            $value = $stored[$key];

            if (is_bool($default)) {
                $base[$key] = filter_var($value, FILTER_VALIDATE_BOOLEAN);
            } else {
                $base[$key] = $value;
            }
        }

        $base['currency'] = 'T';

        return $base;
    }

    public function isSecretField(string $key): bool
    {
        $needle = strtolower($key);

        foreach (['password', 'secret', 'token', 'api_key', 'apikey', 'signkey', 'pin', 'key'] as $part) {
            if (str_contains($needle, $part)) {
                return true;
            }
        }

        return false;
    }

    public function fieldLabel(string $key): string
    {
        $translationKey = 'general.payment_credential_'.$key;
        $translated = __($translationKey);

        return $translated !== $translationKey ? $translated : $key;
    }

    /**
     * @return array{enabled: bool, fee_percent: float, is_installment: bool, logo_path: null, display_name: null, credentials: array<string, mixed>}
     */
    public function defaultGateway(string $driver): array
    {
        return [
            'enabled' => $driver === config('payment.default'),
            'fee_percent' => 0.0,
            'is_installment' => in_array($driver, self::DEFAULT_INSTALLMENT_DRIVERS, true),
            'logo_path' => null,
            'display_name' => null,
            'credentials' => $this->editableFields($driver),
        ];
    }

    /**
     * @return array<string, array{enabled: bool, fee_percent: float, is_installment: bool, logo_path: null, display_name: null, credentials: array<string, mixed>}>
     */
    public static function defaultGatewaysMap(): array
    {
        $map = [];

        foreach (array_keys(config('payment.drivers', [])) as $driver) {
            $credentials = [];

            foreach (config("payment.drivers.{$driver}", []) as $key => $value) {
                if (in_array($key, self::SYSTEM_KEYS, true)) {
                    continue;
                }

                if (is_array($value) || is_object($value) || is_callable($value)) {
                    continue;
                }

                $credentials[$key] = $value;
            }

            $map[$driver] = [
                'enabled' => $driver === config('payment.default'),
                'fee_percent' => 0.0,
                'is_installment' => in_array($driver, self::DEFAULT_INSTALLMENT_DRIVERS, true),
                'logo_path' => null,
                'display_name' => null,
                'credentials' => $credentials,
            ];
        }

        return $map;
    }
}
