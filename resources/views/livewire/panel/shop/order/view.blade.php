<div>
    <div class="relative mb-6 w-full">
        <div class="flex items-center justify-between gap-4">
            <div>
                <flux:heading size="xl" level="1">{{ __('general.order_details') }} #{{ $this->order->order_number }}</flux:heading>
                <flux:subheading size="lg" class="mb-6">{{ __('general.order_date') }}: {{ jalali($this->order->created_at) }}</flux:subheading>
            </div>
            <div class="flex items-center gap-2">
                @if ($this->order->status === 'processing' && $this->order->paid_at)
                    <flux:tooltip content="{{ __('general.ship_order') }}">
                        <flux:button
                            size="sm"
                            variant="primary"
                            color="green"
                            icon="truck"
                            icon:variant="outline"
                            wire:click="$dispatch('panel.shop.order.ship.assign-data', { id: {{ $this->order->id }} })"
                        />
                    </flux:tooltip>
                @endif
                <flux:button
                    size="sm"
                    variant="primary"
                    color="zinc"
                    icon="arrow-right"
                    icon:variant="outline"
                    href="{{ route('panel.shop.order.index') }}"
                    wire:navigate
                >
                    {{ __('general.back') }}
                </flux:button>
            </div>
        </div>

        <flux:separator variant="subtle" />
    </div>

    <livewire:panel.shop.order.ship />

    <div class="space-y-6">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <flux:card class="space-y-2">
                <flux:heading size="sm">{{ __('general.customer_details') }}</flux:heading>
                <flux:text><strong>{{ __('general.first_name') }}:</strong> {{ $this->order->user?->first_name ?: '-' }}</flux:text>
                <flux:text><strong>{{ __('general.last_name') }}:</strong> {{ $this->order->user?->last_name ?: '-' }}</flux:text>
                <flux:text><strong>{{ __('general.national_code') }}:</strong> {{ $this->order->user?->national_code ?: '-' }}</flux:text>
                <flux:text><strong>{{ __('general.mobile') }}:</strong> <span dir="ltr">{{ $this->order->user?->mobile ?: '-' }}</span></flux:text>
                <flux:text><strong>{{ __('general.email') }}:</strong> <span dir="ltr">{{ $this->order->user?->email ?: '-' }}</span></flux:text>
            </flux:card>

            <flux:card class="space-y-2">
                <flux:heading size="sm">{{ __('general.shipping_address') }}</flux:heading>
                @if ($this->order->shipping_address)
                    @if ($this->order->shipping_address['name'] ?? null)
                        <flux:text><strong>{{ __('general.address_name') }}:</strong> {{ $this->order->shipping_address['name'] }}</flux:text>
                    @endif
                    <flux:text><strong>{{ __('general.address') }}:</strong> {{ $this->order->shipping_address['address'] ?? '-' }}</flux:text>
                    <flux:text><strong>{{ __('general.province') }}:</strong> {{ $this->order->shipping_province_name ?: '-' }}</flux:text>
                    <flux:text><strong>{{ __('general.city') }}:</strong> {{ $this->order->shipping_city_name ?: '-' }}</flux:text>
                    <flux:text><strong>{{ __('general.postal_code') }}:</strong> {{ $this->order->shipping_address['postal_code'] ?? '-' }}</flux:text>
                    @if ($this->order->shipping_address['emergency_contact'] ?? null)
                        <flux:text><strong>{{ __('general.emergency_contact') }}:</strong> <span dir="ltr">{{ $this->order->shipping_address['emergency_contact'] }}</span></flux:text>
                    @endif
                @else
                    <flux:text>-</flux:text>
                @endif
            </flux:card>
        </div>

        @if ($this->order->customer_note)
            <flux:card class="space-y-2">
                <flux:heading size="sm">{{ __('general.customer_note') }}</flux:heading>
                <flux:text>{{ $this->order->customer_note }}</flux:text>
            </flux:card>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <flux:card class="space-y-2">
                <flux:heading size="sm">{{ __('general.shipping_type') }}</flux:heading>
                <flux:text><strong>{{ __('general.shipping_method') }}:</strong> {{ $this->order->shippingMethod?->name ?? '-' }}</flux:text>
                <flux:text><strong>{{ __('general.shipping_zone') }}:</strong> {{ $this->order->shippingZone?->name ?? '-' }}</flux:text>
                @if ($this->order->shipping_estimated_days)
                    <flux:text><strong>{{ __('general.estimated_delivery') }}:</strong> {{ $this->order->shipping_estimated_days }}</flux:text>
                @endif
                <flux:text><strong>{{ __('general.shipping_cost') }}:</strong> {{ number_format((float) $this->order->shipping_amount) }} {{ $this->order->currency }}</flux:text>
            </flux:card>

            <flux:card class="space-y-2">
                <flux:heading size="sm">{{ __('general.payment_info') }}</flux:heading>
                <flux:text>
                    <strong>{{ __('general.payment_status') }}:</strong>
                    @if ($this->order->paid_at)
                        <flux:badge color="green" size="sm">{{ __('general.paid') }}</flux:badge>
                    @else
                        <flux:badge color="orange" size="sm">{{ __('general.unpaid') }}</flux:badge>
                    @endif
                </flux:text>
                @php($orderStatus = \App\Enums\OrderStatusEnum::tryFromSafe($this->order->status))
                <flux:text>
                    <strong>{{ __('general.status') }}:</strong>
                    <flux:badge color="{{ $orderStatus->color() }}" size="sm">{{ $orderStatus->label() }}</flux:badge>
                </flux:text>
                @if ($this->order->payment_gateway)
                    <flux:text><strong>{{ __('general.payment_type') }}:</strong> {{ $this->order->payment_gateway_label ?? '-' }}</flux:text>
                @endif
                @if ($this->order->payment_fee_amount > 0)
                    <flux:text>
                        <strong>{{ __('general.payment_gateway_fee') }}:</strong>
                        {{ number_format($this->order->payment_fee_amount, 0) }} {{ __('general.toman') }}
                        @if ($this->order->payment_fee_percent > 0)
                            ({{ rtrim(rtrim(number_format($this->order->payment_fee_percent, 2, '.', ''), '0'), '.') }}%)
                        @endif
                    </flux:text>
                @endif
                @if ($this->order->payment_payable_amount)
                    <flux:text>
                        <strong>{{ __('general.payable_amount') }}:</strong>
                        {{ number_format($this->order->payment_payable_amount, 0) }} {{ __('general.toman') }}
                    </flux:text>
                @endif
                @if ($this->order->paid_at)
                    <flux:text><strong>{{ __('general.paid_at') }}:</strong> {{ jalali($this->order->paid_at) }}</flux:text>
                @endif
                @if ($this->order->resolved_payment_reference_id)
                    <flux:text><strong>{{ __('general.payment_reference_id') }}:</strong> {{ $this->order->resolved_payment_reference_id }}</flux:text>
                @endif
                @if ($this->order->resolved_payment_transaction_id)
                    <flux:text><strong>{{ __('general.payment_transaction_id') }}:</strong> {{ $this->order->resolved_payment_transaction_id }}</flux:text>
                @endif
                @if ($this->order->resolved_payment_card_pan)
                    <flux:text><strong>{{ __('general.payment_card_pan') }}:</strong> <span dir="ltr">{{ $this->order->resolved_payment_card_pan }}</span></flux:text>
                @endif
                @if ($this->order->payment_ip)
                    <flux:text><strong>{{ __('general.payer_ip') }}:</strong> <span dir="ltr">{{ $this->order->payment_ip }}</span></flux:text>
                @endif
            </flux:card>
        </div>

        @if ($this->order->tracking_code || $this->order->shipped_at || $this->order->delivered_at)
            <flux:card class="space-y-2">
                <flux:heading size="sm">{{ __('general.shipping_info') }}</flux:heading>
                @if ($this->order->tracking_code)
                    <flux:text><strong>{{ __('general.tracking_code') }}:</strong> {{ $this->order->tracking_code }}</flux:text>
                @endif
                @if ($this->order->shipped_at)
                    <flux:text><strong>{{ __('general.shipped_at') }}:</strong> {{ jalali($this->order->shipped_at) }}</flux:text>
                @endif
                @if ($this->order->delivered_at)
                    <flux:text><strong>{{ __('general.delivered_at') }}:</strong> {{ jalali($this->order->delivered_at) }}</flux:text>
                @endif
            </flux:card>
        @endif

        <flux:card class="space-y-4">
            <flux:heading size="sm">{{ __('general.order_items') }}</flux:heading>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('general.name') }}</flux:table.column>
                    <flux:table.column>{{ __('general.sku') }}</flux:table.column>
                    <flux:table.column>{{ __('general.quantity') }}</flux:table.column>
                    <flux:table.column>{{ __('general.unit_price') }}</flux:table.column>
                    <flux:table.column>{{ __('general.total_amount') }}</flux:table.column>
                </flux:table.columns>

                @foreach ($this->order->items as $item)
                    <flux:table.row :key="$item->id">
                        <flux:table.cell>{{ $item->name }}</flux:table.cell>
                        <flux:table.cell>{{ $item->sku }}</flux:table.cell>
                        <flux:table.cell>{{ $item->quantity }}</flux:table.cell>
                        <flux:table.cell>{{ number_format((float) $item->unit_price_amount) }}</flux:table.cell>
                        <flux:table.cell>{{ number_format((float) $item->total_amount) }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table>
        </flux:card>

        <flux:card>
            <div class="flex justify-end">
                <div class="w-full md:w-1/2 space-y-2 text-left">
                    <div class="flex justify-between">
                        <flux:text>{{ __('general.subtotal') }}:</flux:text>
                        <flux:text>{{ number_format((float) $this->order->subtotal_amount) }} {{ $this->order->currency }}</flux:text>
                    </div>
                    <div class="flex justify-between">
                        <flux:text>{{ __('general.discount') }}:</flux:text>
                        <flux:text>{{ number_format((float) $this->order->discount_amount) }} {{ $this->order->currency }}</flux:text>
                    </div>
                    <div class="flex justify-between">
                        <flux:text>{{ __('general.tax') }}:</flux:text>
                        <flux:text>{{ number_format((float) $this->order->tax_amount) }} {{ $this->order->currency }}</flux:text>
                    </div>
                    <div class="flex justify-between">
                        <flux:text>{{ __('general.shipping_cost') }}:</flux:text>
                        <flux:text>{{ number_format((float) $this->order->shipping_amount) }} {{ $this->order->currency }}</flux:text>
                    </div>
                    <flux:separator />
                    <div class="flex justify-between font-bold">
                        <flux:heading size="sm">{{ __('general.total_amount') }}:</flux:heading>
                        <flux:heading size="sm">{{ number_format((float) $this->order->total_amount) }} {{ $this->order->currency }}</flux:heading>
                    </div>
                </div>
            </div>
        </flux:card>
    </div>
</div>
