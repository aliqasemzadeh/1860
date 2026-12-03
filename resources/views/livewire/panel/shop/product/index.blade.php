<div>
    <div class="relative mb-6 w-full">
        <div class="flex items-center justify-between">
            <div>
                <flux:heading size="xl" level="1">{{ __('general.products') }}</flux:heading>
                <flux:subheading size="lg" class="mb-6">{{ __('general.products_description') }}</flux:subheading>
            </div>
            <div class="flex items-center gap-2">
                @if(count($selectedProductIds) > 0)
                    <flux:button
                        variant="primary"
                        color="orange"
                        icon="banknotes"
                        wire:click="openBulkPriceChange"
                    >
                        {{ __('general.bulk_price_change') }} ({{ number_format(count($selectedProductIds)) }})
                    </flux:button>
                @endif
                <flux:modal.trigger name="panel.shop.product.export.modal">
                    <flux:tooltip content="{{ count($selectedProductIds) > 0 ? __('general.export_selected_products') : __('general.export_all_products') }}">
                        <flux:button
                            variant="primary"
                            color="teal"
                            icon="arrow-down-tray"
                            icon:variant="outline"
                        >
                            {{ __('general.export_excel') }}
                        </flux:button>
                    </flux:tooltip>
                </flux:modal.trigger>
                <flux:tooltip content="{{ __('general.import_excel') }}">
                    <flux:button
                        variant="primary"
                        color="cyan"
                        icon="arrow-up-tray"
                        icon:variant="outline"
                        wire:click="$dispatch('panel.shop.product.import.open')"
                    >
                        {{ __('general.import_excel') }}
                    </flux:button>
                </flux:tooltip>
                <flux:tooltip content="{{ __('general.create_product') }}">
                    <flux:button
                        variant="primary"
                        icon="plus"
                        icon:variant="outline"
                        wire:click="$dispatch('panel.shop.product.create.open')"
                    >
                        {{ __('general.create_product') }}
                    </flux:button>
                </flux:tooltip>
            </div>
        </div>

        <flux:separator variant="subtle" />
    </div>

    <div class="mb-6 grid gap-4 md:grid-cols-[1fr_14rem]">
        <flux:field>
            <flux:label>{{ __('general.search') }}</flux:label>
            <flux:input wire:model.live.debounce.300ms="search" clearable type="text" placeholder="{{ __('general.search_in_products') }}" />
        </flux:field>
        <flux:field>
            <flux:label>{{ __('general.status') }}</flux:label>
            <flux:select wire:model.live="statusFilter">
                <flux:select.option value="active">{{ __('general.active_products') }}</flux:select.option>
                <flux:select.option value="inactive">{{ __('general.inactive_products') }}</flux:select.option>
            </flux:select>
        </flux:field>
    </div>

    <livewire:panel.shop.product.create defer.bundle />
    <livewire:panel.shop.product.edit defer.bundle />
    <livewire:panel.shop.product.colors defer.bundle />
    <livewire:panel.shop.product.warranties defer.bundle />
    <livewire:panel.shop.product.price-fetchers defer.bundle />
    <livewire:panel.shop.product.product-images defer.bundle />
    <livewire:panel.shop.product.product-wizard defer.bundle />
    <livewire:panel.shop.product.product-image-wizard defer.bundle />

    <livewire:panel.shop.setting-management.category.create defer.bundle />
    <livewire:panel.shop.setting-management.brand.create defer.bundle />
    <livewire:panel.shop.setting-management.unit.create defer.bundle />
    <livewire:panel.shop.setting-management.color.create defer.bundle />
    <livewire:panel.shop.setting-management.warranty.create defer.bundle />

    <livewire:panel.shop.product.pricing.bulk-change defer.bundle />
    <livewire:panel.shop.product.import defer.bundle />

    <flux:modal name="panel.shop.product.export.modal" class="md:w-96" flyout position="right">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('general.export_excel') }}</flux:heading>
                <flux:text class="mt-2">{{ __('general.export_products_description') }}</flux:text>
            </div>

            <div class="space-y-4">
                <flux:radio.group
                    wire:model.live="exportAvailability"
                    label="{{ __('general.stock_status') }}"
                >
                    <flux:radio value="all" label="{{ __('general.export_all_items') }}" />
                    <flux:radio value="available" label="{{ __('general.export_available_items') }}" />
                </flux:radio.group>
            </div>

            <flux:button type="button" class="w-full" variant="primary" color="teal" wire:click="export">
                {{ __('general.export_excel') }}
            </flux:button>
        </div>
    </flux:modal>

    <flux:table :paginate="$this->products">
        <flux:table.columns>
            <flux:table.column class="w-10">
                <flux:checkbox
                    wire:click="toggleSelectAllOnPage"
                    :checked="count($selectedProductIds) > 0 && count(array_intersect($selectedProductIds, $this->products->getCollection()->pluck('id')->all())) === $this->products->count()"
                />
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'name'" :direction="$sortDirection" wire:click="sort('name')">{{ __('general.name') }}</flux:table.column>
            <flux:table.column>{{ __('general.category') }}</flux:table.column>
            <flux:table.column>{{ __('general.brand') }}</flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'created_at'" :direction="$sortDirection" wire:click="sort('created_at')">{{ __('general.date') }}</flux:table.column>
            <flux:table.column>{{ __('general.status') }}</flux:table.column>
            <flux:table.column>{{ __('general.options') }}</flux:table.column>
        </flux:table.columns>

        @foreach ($this->products as $product)
            <flux:table.row :key="$product->id">
                <flux:table.cell>
                    <flux:checkbox
                        wire:model.live="selectedProductIds"
                        value="{{ $product->id }}"
                    />
                </flux:table.cell>
                <flux:table.cell class="whitespace-nowrap">
                    <div class="flex flex-row items-center gap-2">
                        <flux:avatar src="{{ Storage::url($product->file_path) }}"/>
                        {{ $product->name }}
                    </div>
                </flux:table.cell>
                <flux:table.cell class="whitespace-nowrap">
                    {{ $product->category?->name ?? '-' }}
                </flux:table.cell>
                <flux:table.cell class="whitespace-nowrap">
                    {{ $product->brand?->name ?? '-' }}
                </flux:table.cell>
                <flux:table.cell class="whitespace-nowrap">
                    {{ jalali($product->created_at) }}
                </flux:table.cell>
                <flux:table.cell class="whitespace-nowrap">
                    <flux:badge color="{{ $product->is_active ? 'green' : 'zinc' }}" size="sm">
                        {{ $product->is_active ? __('general.active') : __('general.inactive') }}
                    </flux:badge>
                </flux:table.cell>
                <flux:table.cell class="whitespace-nowrap">
                    <div class="flex items-center gap-2">
                        <flux:tooltip content="{{ __('general.edit') }}">
                            <flux:button
                                size="xs"
                                variant="primary"
                                color="blue"
                                icon="pencil"
                                icon:variant="outline"
                                wire:click="$dispatch('panel.shop.product.edit.assign-data', { id: '{{ $product->id }}' })"
                            />
                        </flux:tooltip>
                        <flux:tooltip content="{{ __('general.colors') }}">
                            <flux:button
                                size="xs"
                                variant="primary"
                                color="sky"
                                icon="palette"
                                icon:variant="outline"
                                wire:click="$dispatch('panel.shop.product.colors.assign-data', { id: '{{ $product->id }}' })"
                            />
                        </flux:tooltip>
                        <flux:tooltip content="{{ __('general.warranties') }}">
                            <flux:button
                                size="xs"
                                variant="primary"
                                color="green"
                                icon="shield-check"
                                icon:variant="outline"
                                wire:click="$dispatch('panel.shop.product.warranties.assign-data', { id: '{{ $product->id }}' })"
                            />
                        </flux:tooltip>
                        <flux:tooltip content="{{ __('general.price_fetchers') }}">
                            <flux:button
                                size="xs"
                                variant="primary"
                                color="purple"
                                icon="arrow-path"
                                icon:variant="outline"
                                wire:click="$dispatch('panel.shop.product.price-fetchers.assign-data', { id: '{{ $product->id }}' })"
                            />
                        </flux:tooltip>
                        <flux:tooltip content="{{ __('general.images') }}">
                            <flux:button
                                size="xs"
                                variant="primary"
                                color="orange"
                                icon="image"
                                icon:variant="outline"
                                wire:click="$dispatch('panel.shop.product.images.assign-data', { id: '{{ $product->id }}' })"
                            />
                        </flux:tooltip>
                        <flux:tooltip content="{{ __('general.pricing') }}">
                            <flux:button
                                size="xs"
                                variant="primary"
                                color="teal"
                                icon="tag"
                                icon:variant="outline"
                                href="{{ route('panel.shop.product.pricing.index', ['productId' => $product->id]) }}"
                                wire:navigate
                            />
                        </flux:tooltip>
                        <flux:tooltip content="{{ __('general.product_attributes') }}">
                            <flux:button
                                size="xs"
                                variant="primary"
                                color="indigo"
                                icon="layers"
                                icon:variant="outline"
                                href="{{ route('panel.shop.product.attributes.index', ['id' => $product->id]) }}"
                                wire:navigate
                            />
                        </flux:tooltip>
                        <flux:tooltip content="{{ $product->is_active ? __('general.deactivate') : __('general.activate') }}">
                            <flux:button
                                size="xs"
                                variant="primary"
                                color="{{ $product->is_active ? 'red' : 'green' }}"
                                icon="{{ $product->is_active ? 'ban' : 'check' }}"
                                icon:variant="outline"
                                wire:click="toggleActive({{ $product->id }})"
                                wire:confirm="{{ $product->is_active ? __('general.confirm_deactivate_product') : __('general.confirm_activate_product') }}"
                            />
                        </flux:tooltip>
                    </div>
                </flux:table.cell>
            </flux:table.row>
        @endforeach
    </flux:table>
</div>
