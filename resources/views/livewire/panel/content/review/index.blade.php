<div>
    <x-slot name="title">
        {{ __('general.product_reviews') }} - {{ config('app.name') }}
    </x-slot>

    <div class="relative mb-6 w-full">
        <div class="flex items-center justify-between">
            <div>
                <flux:heading size="xl" level="1">{{ __('general.product_reviews') }}</flux:heading>
                <flux:subheading size="lg" class="mb-6">{{ __('general.product_reviews_description') }}</flux:subheading>
            </div>
        </div>

        <flux:separator variant="subtle" />
    </div>

    <flux:card class="mb-6">
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <flux:field>
                <flux:label>{{ __('general.search') }}</flux:label>
                <flux:input
                    wire:model.live.debounce.300ms="search"
                    clearable
                    icon="search"
                    type="text"
                    placeholder="{{ __('general.search_in_reviews') }}"
                />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('general.status') }}</flux:label>
                <flux:select wire:model.live="statusFilter" searchable placeholder="{{ __('general.status') }}">
                    <flux:select.option value="">{{ __('general.all_statuses') }}</flux:select.option>
                    @foreach(\App\Enums\ProductReviewStatusEnum::cases() as $status)
                        <flux:select.option value="{{ $status->value }}">{{ $status->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </flux:field>

            <flux:field>
                <flux:label>{{ __('general.product') }}</flux:label>
                <flux:select wire:model.live="productFilter" searchable placeholder="{{ __('general.product') }}">
                    <flux:select.option value="">{{ __('general.all_products') }}</flux:select.option>
                    @foreach($this->products as $product)
                        <flux:select.option value="{{ $product->id }}">{{ $product->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </flux:field>
        </div>
    </flux:card>

    <flux:table :paginate="$this->reviews">
        <flux:table.columns>
            <flux:table.column>{{ __('general.product') }}</flux:table.column>
            <flux:table.column>{{ __('general.customer') }}</flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'rating'" :direction="$sortDirection" wire:click="sort('rating')">
                {{ __('general.rating') }}
            </flux:table.column>
            <flux:table.column>{{ __('general.review_body') }}</flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'status'" :direction="$sortDirection" wire:click="sort('status')">
                {{ __('general.status') }}
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'created_at'" :direction="$sortDirection" wire:click="sort('created_at')">
                {{ __('general.date') }}
            </flux:table.column>
            <flux:table.column align="end">{{ __('general.options') }}</flux:table.column>
        </flux:table.columns>

        @forelse ($this->reviews as $review)
            <flux:table.row :key="$review->id">
                <flux:table.cell>
                    <div class="max-w-[12rem] truncate font-medium">
                        {{ $review->product?->name }}
                    </div>
                    @if($review->is_verified_purchase)
                        <flux:badge size="sm" color="teal" class="mt-1">{{ __('general.verified_purchase') }}</flux:badge>
                    @endif
                </flux:table.cell>

                <flux:table.cell>
                    <div>{{ $review->user?->name ?: __('general.customer') }}</div>
                    <div class="text-xs text-zinc-500">{{ $review->user?->mobile }}</div>
                </flux:table.cell>

                <flux:table.cell>
                    <div class="flex items-center gap-0.5">
                        @for($s = 1; $s <= 5; $s++)
                            <flux:icon.star
                                class="size-3.5 {{ $s <= $review->rating ? 'text-amber-400' : 'text-zinc-300' }}"
                                variant="{{ $s <= $review->rating ? 'solid' : 'outline' }}"
                            />
                        @endfor
                    </div>
                </flux:table.cell>

                <flux:table.cell>
                    <div class="max-w-xs truncate text-sm">
                        @if($review->title)
                            <span class="font-medium">{{ $review->title }} — </span>
                        @endif
                        {{ $review->body }}
                    </div>
                </flux:table.cell>

                <flux:table.cell>
                    <flux:badge size="sm" :color="$review->status->color()">
                        {{ $review->status->label() }}
                    </flux:badge>
                </flux:table.cell>

                <flux:table.cell class="whitespace-nowrap">
                    {{ jalali($review->created_at) }}
                </flux:table.cell>

                <flux:table.cell align="end">
                    <div class="flex items-center justify-end gap-1">
                        <flux:tooltip content="{{ __('general.view') }}">
                            <flux:button
                                size="xs"
                                variant="primary"
                                color="sky"
                                icon="eye"
                                icon:variant="outline"
                                wire:click="view({{ $review->id }})"
                            />
                        </flux:tooltip>

                        @can('content_review_approve')
                            @if($review->status !== \App\Enums\ProductReviewStatusEnum::Approved)
                                <flux:tooltip content="{{ __('general.approve') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="green"
                                        icon="check"
                                        icon:variant="outline"
                                        wire:click="approve({{ $review->id }})"
                                        wire:confirm="{{ __('general.are_you_sure') }}"
                                    />
                                </flux:tooltip>
                            @endif
                        @endcan

                        @can('content_review_reject')
                            @if($review->status !== \App\Enums\ProductReviewStatusEnum::Rejected)
                                <flux:tooltip content="{{ __('general.reject') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="orange"
                                        icon="x"
                                        icon:variant="outline"
                                        wire:click="reject({{ $review->id }})"
                                        wire:confirm="{{ __('general.are_you_sure') }}"
                                    />
                                </flux:tooltip>
                            @endif
                        @endcan

                        @can('content_review_delete')
                            <flux:tooltip content="{{ __('general.delete') }}">
                                <flux:button
                                    size="xs"
                                    variant="primary"
                                    color="red"
                                    icon="trash"
                                    icon:variant="outline"
                                    wire:click="delete({{ $review->id }})"
                                    wire:confirm="{{ __('general.are_you_sure') }}"
                                />
                            </flux:tooltip>
                        @endcan
                    </div>
                </flux:table.cell>
            </flux:table.row>
        @empty
            <flux:table.row>
                <flux:table.cell colspan="7">
                    <div class="py-8 text-center text-zinc-500">{{ __('general.no_reviews_found') }}</div>
                </flux:table.cell>
            </flux:table.row>
        @endforelse
    </flux:table>

    <flux:modal name="panel.content.review.view.modal" class="md:w-1/2" flyout position="right">
        @if($this->viewingReview)
            @php($review = $this->viewingReview)
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('general.review_details') }}</flux:heading>
                    <flux:text class="mt-1">{{ $review->product?->name }}</flux:text>
                </div>

                <div class="space-y-3 rounded-2xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="font-semibold">{{ $review->user?->name ?: __('general.customer') }}</span>
                            @if($review->is_verified_purchase)
                                <flux:badge size="sm" color="teal">{{ __('general.verified_purchase') }}</flux:badge>
                            @endif
                        </div>
                        <flux:badge size="sm" :color="$review->status->color()">{{ $review->status->label() }}</flux:badge>
                    </div>

                    <div class="flex items-center gap-0.5">
                        @for($s = 1; $s <= 5; $s++)
                            <flux:icon.star
                                class="size-4 {{ $s <= $review->rating ? 'text-amber-400' : 'text-zinc-300' }}"
                                variant="{{ $s <= $review->rating ? 'solid' : 'outline' }}"
                            />
                        @endfor
                    </div>

                    @if($review->title)
                        <flux:heading size="sm">{{ $review->title }}</flux:heading>
                    @endif

                    <flux:text class="leading-7 whitespace-pre-wrap">{{ $review->body }}</flux:text>

                    <flux:text class="text-xs text-zinc-500">{{ jalali($review->created_at) }}</flux:text>
                </div>

                <div class="flex flex-col gap-2">
                    @can('content_review_approve')
                        @if($review->status !== \App\Enums\ProductReviewStatusEnum::Approved)
                            <flux:button
                                variant="primary"
                                color="green"
                                class="w-full"
                                icon="check"
                                wire:click="approve({{ $review->id }})"
                                wire:confirm="{{ __('general.are_you_sure') }}"
                            >
                                {{ __('general.approve') }}
                            </flux:button>
                        @endif
                    @endcan

                    @can('content_review_reject')
                        @if($review->status !== \App\Enums\ProductReviewStatusEnum::Rejected)
                            <flux:button
                                variant="primary"
                                color="orange"
                                class="w-full"
                                icon="x"
                                wire:click="reject({{ $review->id }})"
                                wire:confirm="{{ __('general.are_you_sure') }}"
                            >
                                {{ __('general.reject') }}
                            </flux:button>
                        @endif
                    @endcan
                </div>
            </div>
        @endif
    </flux:modal>
</div>
