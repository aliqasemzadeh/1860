<div>
    <style>
        [data-flux-file-item] img {
            object-fit: cover;
        }
    </style>

    <div class="relative mb-6 w-full">
        <div class="flex items-center justify-between gap-3">
            <div>
                <flux:heading size="xl" level="1">{{ __('general.fetch_images_from_url') }}: {{ $product->name }}</flux:heading>
                <flux:subheading size="lg" class="mb-6">{{ __('general.fetch_images_description') }}</flux:subheading>
            </div>
            <flux:button href="{{ route('panel.shop.product.images', ['id' => $product->id]) }}" wire:navigate variant="primary" color="zinc">
                {{ __('general.back') }}
            </flux:button>
        </div>
        <flux:separator variant="subtle" />
    </div>

    <div class="space-y-6 max-w-3xl">
            <div class="space-y-4">
                <!-- Site Type Selection -->
                <flux:field>
                    <flux:label>{{ __('general.site_type') }}</flux:label>
                    <flux:select wire:model.live="site_type" placeholder="{{ __('general.select_site_type') }}">
                        @foreach($this->getSiteTypes() as $value => $label)
                            <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="site_type" />
                </flux:field>

                <!-- URL Input Section -->
                <flux:field>
                    <flux:label>{{ __('general.product_page_url') }}</flux:label>
                    <div class="flex gap-2">
                        <flux:input 
                            wire:model.live.debounce.500ms="url" 
                            placeholder="https://example.com/product"
                            icon="link"
                            class="flex-1"
                        />
                        <flux:button 
                            wire:click="fetchImages" 
                            variant="primary"
                            :disabled="$isLoading || !$url || !$site_type"
                        >
                            {{ __('general.fetch') }}
                        </flux:button>
                    </div>
                    <flux:error name="url" />
                    @if ($isLoading)
                        <flux:text class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                            {{ __('general.loading') }}...
                        </flux:text>
                    @endif
                </flux:field>

                <!-- Images List -->
                @if (count($images) > 0)
                    <div class="space-y-4">
                        <flux:heading size="sm">{{ __('general.fetched_images') }} ({{ count($images) }})</flux:heading>
                        
                        <div class="mt-4 flex flex-col gap-2 max-h-[500px] overflow-y-auto">
                            @foreach ($images as $index => $image)
                                <div class="border border-gray-200 dark:border-gray-700 rounded-lg p-3 space-y-2">
                                    <div dir="ltr">
                                        <flux:file-item
                                            :heading="$image['name']"
                                            :image="$image['url']"
                                            size="0"
                                        >
                                            <x-slot name="actions">
                                                <flux:file-item.remove 
                                                    wire:click="removeImage('{{ $image['id'] }}')"
                                                    aria-label="{{ __('general.remove_file') }}: {{ $image['name'] }}"
                                                />
                                            </x-slot>
                                        </flux:file-item>
                                    </div>
                                    <div dir="ltr" class="space-y-2">
                                        <flux:field>
                                            <flux:label class="text-xs">{{ __('general.image_name') }}</flux:label>
                                            <flux:input 
                                                wire:model.blur="images.{{ $index }}.name"
                                                placeholder="{{ __('general.image_name_placeholder') }}"
                                                class="text-sm"
                                            />
                                        </flux:field>
                                        <flux:field>
                                            <flux:checkbox 
                                                wire:model.live="images.{{ $index }}.optimize"
                                                label="{{ __('general.optimize_image_remove_background') }}"
                                            />
                                            <flux:description class="text-xs">
                                                {{ __('general.optimize_image_description') }}
                                            </flux:description>
                                        </flux:field>
                                        <div dir="ltr" class="text-xs text-gray-500 dark:text-gray-400 truncate px-1">
                                            {{ $image['url'] }}
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <!-- Save Button -->
                        <flux:button 
                            wire:click="save" 
                            variant="primary" 
                            class="w-full"
                            :disabled="$isLoading"
                        >
                            {{ __('general.upload_images') }} ({{ count($images) }})
                        </flux:button>
                    </div>
                @else
                    <flux:text class="text-gray-500 dark:text-gray-400">
                        {{ __('general.no_images_fetched_yet') }}
                    </flux:text>
                @endif
            </div>
    </div>
</div>
