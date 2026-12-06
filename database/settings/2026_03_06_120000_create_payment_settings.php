<?php

use App\Services\Shop\PaymentGatewayService;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('payment.gateways', PaymentGatewayService::defaultGatewaysMap());
    }
};
