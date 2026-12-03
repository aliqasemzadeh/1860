<div>
    <div class="relative mb-6 w-full">
        <div class="flex items-center justify-between gap-3">
            <div>
                <flux:heading size="xl" level="1">{{ __('general.product_warranties') }}: {{ $product->name }}</flux:heading>
                <flux:subheading size="lg" class="mb-6">{{ __('general.product_warranties_description') }}</flux:subheading>
            </div>
            <flux:button href="{{ route('panel.shop.product.index') }}" wire:navigate variant="primary" color="zinc">
                {{ __('general.back') }}
            </flux:button>
        </div>
        <flux:separator variant="subtle" />
    </div>

    <livewire:panel.shop.setting-management.warranty.create />

    <div class="space-y-4 max-w-2xl">
        <flux:card class="space-y-4">
            <flux:field>
                <flux:label>{{ __('general.add_warranty') }}</flux:label>
                <flux:select wire:model="selectedWarrantyId" variant="combobox" :filter="false" placeholder="{{ __('general.select_warranty') }}">
                    <x-slot name="input">
                        <flux:select.input wire:model.live="warrantySearch" placeholder="{{ __('general.search') }}..." />
                    </x-slot>
                    @foreach ($this->availableWarranties as $warranty)
                        <flux:select.option value="{{ $warranty->id }}" wire:key="warranty-{{ $warranty->id }}">
                            {{ $warranty->name }}
                        </flux:select.option>
                    @endforeach
                </flux:select>
                <div class="mt-3 flex items-center gap-2">
                    <flux:button wire:click="addWarranty" variant="primary" color="green" class="w-full" :disabled="!$selectedWarrantyId">
                        {{ __('general.add') }}
                    </flux:button>
                    <flux:modal.trigger name="panel.shop.setting-management.warranty.create.modal">
                        <flux:button variant="ghost" color="red" icon="plus" />
                    </flux:modal.trigger>
                </div>
            </flux:field>
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="sm">{{ __('general.product_warranties_list') }}</flux:heading>

            @if ($product->warranties->count() > 0)
                <div class="space-y-2">
                    @foreach ($product->warranties as $warranty)
                        <div class="flex items-center justify-between rounded-lg border border-gray-200 dark:border-gray-700 p-3">
                            <span class="font-medium">{{ $warranty->name }}</span>
                            <flux:tooltip content="{{ __('general.delete') }}">
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    color="red"
                                    icon="trash"
                                    icon:variant="outline"
                                    wire:click="removeWarranty({{ $warranty->id }})"
                                    wire:confirm="{{ __('general.are_you_sure') }}"
                                />
                            </flux:tooltip>
                        </div>
                    @endforeach
                </div>
            @else
                <flux:text class="text-gray-500 dark:text-gray-400">{{ __('general.no_warranties_added') }}</flux:text>
            @endif
        </flux:card>
    </div>
</div>
