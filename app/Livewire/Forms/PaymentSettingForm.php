<?php

namespace App\Livewire\Forms;

use Livewire\Form;

class PaymentSettingForm extends Form
{
    /**
     * @var array<string, array{enabled: bool, fee_percent: float|int|string, is_installment: bool, logo_path: ?string, logo: mixed}>
     */
    public array $gateways = [];
}
