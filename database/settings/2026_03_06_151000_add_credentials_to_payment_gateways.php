<?php

use App\Services\Shop\PaymentGatewayService;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $defaults = PaymentGatewayService::defaultGatewaysMap();

        $this->migrator->update('payment.gateways', function ($current) use ($defaults) {
            if (! is_array($current)) {
                $current = [];
            }

            $merged = [];

            foreach ($defaults as $driver => $default) {
                $existing = is_array($current[$driver] ?? null) ? $current[$driver] : [];

                $merged[$driver] = [
                    'enabled' => (bool) ($existing['enabled'] ?? $default['enabled']),
                    'fee_percent' => (float) ($existing['fee_percent'] ?? $default['fee_percent']),
                    'is_installment' => (bool) ($existing['is_installment'] ?? $default['is_installment']),
                    'logo_path' => $existing['logo_path'] ?? null,
                    'display_name' => $existing['display_name'] ?? null,
                    'credentials' => array_merge(
                        $default['credentials'],
                        is_array($existing['credentials'] ?? null) ? $existing['credentials'] : [],
                    ),
                ];
            }

            return $merged;
        });
    }
};
