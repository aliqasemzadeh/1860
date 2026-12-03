<div>
    <div class="relative mb-6 w-full">
        <div class="flex items-center justify-between gap-3">
            <div>
                <flux:heading size="xl" level="1">{{ __('general.import_excel') }}</flux:heading>
                <flux:subheading size="lg" class="mb-6">{{ __('general.import_roundtrip_description') }}</flux:subheading>
            </div>
            <flux:button href="{{ route('panel.shop.product.index') }}" wire:navigate variant="primary" color="zinc">
                {{ __('general.back') }}
            </flux:button>
        </div>
        <flux:separator variant="subtle" />
    </div>

    <flux:card class="max-w-xl space-y-6">
        <flux:button
            type="button"
            variant="primary"
            color="teal"
            icon="arrow-down-tray"
            class="w-full"
            wire:click="downloadTemplate"
        >
            {{ __('general.download_import_template') }}
        </flux:button>

        <form wire:submit="import" method="post" class="space-y-6">
            <flux:field>
                <flux:label>{{ __('general.file') }}</flux:label>
                <flux:input type="file" wire:model="file" accept=".xlsx,.xls,.csv" />
                <flux:error name="file" />
            </flux:field>

            <flux:button type="submit" class="w-full" variant="primary" color="cyan">
                {{ __('general.import_products') }}
            </flux:button>
        </form>
    </flux:card>
</div>
