<?php

namespace App\Livewire\Panel\Shop\Order;

use App\Models\Shop\Order;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;

class View extends Component
{
    public int $id;

    public function mount(int $id): void
    {
        $this->authorize('shop_order_view');
        $this->id = $id;
    }

    #[Computed]
    public function order(): Order
    {
        return Order::query()
            ->with([
                'items',
                'user',
                'shippingMethod' => fn ($query) => $query->withTrashed(),
                'shippingZone' => fn ($query) => $query->withTrashed(),
            ])
            ->findOrFail($this->id);
    }

    #[On('panel.shop.order.view.render')]
    public function refreshOrder(): void
    {
        unset($this->order);
    }

    #[Layout('layouts.panels.shop')]
    public function render()
    {
        $this->authorize('shop_order_view');

        return view('livewire.panel.shop.order.view');
    }
}
