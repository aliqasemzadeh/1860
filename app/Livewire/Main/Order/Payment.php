<?php

namespace App\Livewire\Main\Order;

use App\Models\Shop\Order;
use App\Services\Shop\PaymentGatewayService;
use Flux\Flux;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Shetabit\Multipay\Invoice;
use Shetabit\Payment\Facade\Payment as GatewayPayment;

#[Layout('layouts.app')]
class Payment extends Component
{
    public $orderId;

    public $paymentHtml;

    public string $selectedGateway = '';

    public function mount($id, PaymentGatewayService $paymentGateways)
    {
        $this->orderId = $id;

        $enabled = array_keys($paymentGateways->enabled());
        $this->selectedGateway = $enabled[0] ?? '';
    }

    #[Computed]
    public function order(): ?Order
    {
        if (! auth()->check()) {
            return null;
        }

        return Order::query()
            ->with(['items', 'shippingMethod'])
            ->where('id', $this->orderId)
            ->where('user_id', auth()->id())
            ->first();
    }

    /**
     * @return array<string, array{enabled: bool, fee_percent: float, is_installment: bool, logo_path: ?string, label: string, logo_url: ?string}>
     */
    #[Computed]
    public function gateways(): array
    {
        return app(PaymentGatewayService::class)->enabled();
    }

    #[Computed]
    public function selectedFeeAmount(): int
    {
        $order = $this->order;

        if (! $order || $this->selectedGateway === '') {
            return 0;
        }

        return app(PaymentGatewayService::class)
            ->feeAmount($this->selectedGateway, $order->total_amount);
    }

    #[Computed]
    public function selectedPayableAmount(): int
    {
        $order = $this->order;

        if (! $order || $this->selectedGateway === '') {
            return (int) round((float) ($order?->total_amount ?? 0));
        }

        return app(PaymentGatewayService::class)
            ->payableAmount($this->selectedGateway, $order->total_amount);
    }

    #[Computed]
    public function selectedFeePercent(): float
    {
        if ($this->selectedGateway === '') {
            return 0;
        }

        return (float) (app(PaymentGatewayService::class)->get($this->selectedGateway)['fee_percent'] ?? 0);
    }

    public function updatedSelectedGateway(): void
    {
        unset($this->selectedFeeAmount, $this->selectedPayableAmount, $this->selectedFeePercent);
    }

    public function pay(PaymentGatewayService $paymentGateways)
    {
        $order = $this->order;

        if (! $order) {
            Flux::toast(variant: 'danger', text: __('general.order_not_found'));

            return $this->redirect(route('order.index'), navigate: true);
        }

        if ($order->paid_at) {
            Flux::toast(variant: 'info', text: __('general.order_already_paid'));

            return $this->redirect(route('order.view', ['id' => $order->id]), navigate: true);
        }

        $this->validate([
            'selectedGateway' => ['required', 'string'],
        ]);

        if (! $paymentGateways->isEnabled($this->selectedGateway)) {
            Flux::toast(variant: 'danger', text: __('general.payment_gateway_inactive'));

            return;
        }

        $feePercent = (float) ($paymentGateways->get($this->selectedGateway)['fee_percent'] ?? 0);
        $feeAmount = $paymentGateways->feeAmount($this->selectedGateway, $order->total_amount);
        $payableAmount = $paymentGateways->payableAmount($this->selectedGateway, $order->total_amount);

        try {
            $invoice = (new Invoice)->amount($payableAmount)
                ->detail([
                    'order_number' => $order->order_number,
                    'description' => __('general.payment_for_order', ['order_number' => $order->order_number]),
                ]);

            session(['payment_order_id' => $order->id]);

            $order->update([
                'payment_gateway' => $this->selectedGateway,
                'payment_ip' => request()->ip(),
                'payment_fee_percent' => $feePercent,
                'payment_fee_amount' => $feeAmount,
                'payment_payable_amount' => $payableAmount,
            ]);

            $callbackUrl = route('payment.callback', ['orderId' => $order->id]);
            $driverConfig = $paymentGateways->mergedDriverConfig($this->selectedGateway);
            $driverConfig['currency'] = 'T';

            $payment = GatewayPayment::via($this->selectedGateway)
                ->config($driverConfig)
                ->callbackUrl($callbackUrl)
                ->purchase($invoice, function ($driver, $transactionId) use ($order) {
                    $meta = $order->meta ?? [];
                    $meta['payment_transaction_id'] = $transactionId;

                    $order->update([
                        'payment_transaction_id' => $transactionId,
                        'meta' => $meta,
                    ]);

                    Log::info('meta updated', ['meta' => $meta]);
                });

            Log::info('Payment created', [
                'payment' => $payment,
                'gateway' => $this->selectedGateway,
                'payable_amount' => $payableAmount,
            ]);

            $this->paymentHtml = $payment->pay()->render();
        } catch (\Exception $e) {
            Flux::toast(variant: 'danger', text: __('general.payment_error').': '.$e->getMessage());

            return $this->redirect(route('order.view', ['id' => $order->id]), navigate: true);
        }
    }

    public function render()
    {
        if (! $this->order) {
            abort(404);
        }

        if ($this->order->paid_at) {
            return $this->redirect(route('order.view', ['id' => $this->order->id]), navigate: true);
        }

        return view('livewire.main.order.payment');
    }
}
