@php
    $stats = $this->stats;
    $average = $stats['average'];
    $count = $stats['count'];
    $distribution = $stats['distribution'];
@endphp

<div class="grid gap-6 lg:grid-cols-3">
    <div class="rounded-3xl border border-zinc-200/80 bg-white p-6 dark:border-zinc-800/80 dark:bg-zinc-900">
        <div class="flex items-end gap-3">
            <span class="text-5xl font-black tracking-tight text-zinc-900 dark:text-zinc-50">
                {{ $count > 0 ? number_format($average, 1) : '—' }}
            </span>
            <div class="pb-1">
                <div class="flex items-center gap-0.5">
                    @for($s = 1; $s <= 5; $s++)
                        <flux:icon.star
                            class="size-4 {{ $count > 0 && $s <= (int) round($average) ? 'text-amber-400' : 'text-zinc-300 dark:text-zinc-600' }}"
                            variant="{{ $count > 0 && $s <= (int) round($average) ? 'solid' : 'outline' }}"
                        />
                    @endfor
                </div>
                <flux:text class="text-xs text-zinc-500">
                    {{ $count > 0 ? __('general.reviews_count', ['count' => $count]) : __('general.no_reviews_yet') }}
                </flux:text>
            </div>
        </div>

        <div class="mt-5 space-y-2">
            @for($s = 5; $s >= 1; $s--)
                @php
                    $rowCount = (int) ($distribution[$s] ?? 0);
                    $percent = $count > 0 ? (int) round(($rowCount / $count) * 100) : 0;
                @endphp
                <div class="flex items-center gap-2 text-xs text-zinc-500">
                    <span class="w-3 tabular-nums">{{ $s }}</span>
                    <flux:icon.star class="size-3 text-amber-400" variant="solid" />
                    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800">
                        <div class="h-full rounded-full bg-amber-400" style="width: {{ $percent }}%"></div>
                    </div>
                    <span class="w-6 text-end tabular-nums">{{ $rowCount }}</span>
                </div>
            @endfor
        </div>

        <div class="mt-6">
            @auth
                @if($this->userReview)
                    <flux:badge color="{{ $this->userReview->status->color() }}" size="sm">
                        {{ __('general.your_review_status', ['status' => $this->userReview->status->label()]) }}
                    </flux:badge>
                @else
                    <flux:button
                        variant="primary"
                        color="teal"
                        class="w-full"
                        icon="message-square"
                        wire:click="openCreateModal"
                    >
                        {{ __('general.write_review') }}
                    </flux:button>
                @endif
            @else
                    <flux:button
                        variant="primary"
                        color="teal"
                        class="w-full"
                        icon="arrow-right-end-on-rectangle"
                        href="{{ route('login') }}"
                        wire:navigate
                    >
                        {{ __('general.login_to_review') }}
                    </flux:button>
            @endauth
        </div>
    </div>

    <div class="lg:col-span-2">
        @if($this->reviews->isEmpty())
            <div class="flex flex-col items-center justify-center rounded-3xl border border-dashed border-zinc-200 p-10 text-center dark:border-zinc-700">
                <span class="mb-4 flex size-16 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400 dark:bg-zinc-800 dark:text-zinc-500">
                    <flux:icon.message-square class="size-8" />
                </span>
                <flux:heading size="lg" class="mb-1 font-black">{{ __('general.no_reviews_yet') }}</flux:heading>
                <flux:text class="max-w-sm text-zinc-500">{{ __('general.no_reviews_yet_description') }}</flux:text>
            </div>
        @else
            <div class="space-y-4">
                @foreach($this->reviews as $review)
                    <article
                        wire:key="product-review-{{ $review->id }}"
                        class="rounded-3xl border border-zinc-200/80 bg-white p-5 dark:border-zinc-800/80 dark:bg-zinc-900"
                    >
                        <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
                            <div class="flex items-center gap-2">
                                <flux:heading size="sm" class="font-bold">
                                    {{ $review->user?->name ?: __('general.customer') }}
                                </flux:heading>
                                @if($review->is_verified_purchase)
                                    <flux:tooltip content="{{ __('general.verified_purchase_tooltip') }}">
                                        <span class="inline-flex items-center text-teal-600 dark:text-teal-400">
                                            <flux:icon.check-badge class="size-4" variant="solid" />
                                        </span>
                                    </flux:tooltip>
                                @endif
                            </div>
                            <div class="flex items-center gap-2 text-xs text-zinc-500">
                                <div class="flex items-center gap-0.5">
                                    @for($s = 1; $s <= 5; $s++)
                                        <flux:icon.star
                                            class="size-3.5 {{ $s <= $review->rating ? 'text-amber-400' : 'text-zinc-300 dark:text-zinc-600' }}"
                                            variant="{{ $s <= $review->rating ? 'solid' : 'outline' }}"
                                        />
                                    @endfor
                                </div>
                                <span>{{ jalali($review->created_at, 'Y/m/d') }}</span>
                            </div>
                        </div>

                        @if($review->title)
                            <flux:heading size="sm" class="mb-1">{{ $review->title }}</flux:heading>
                        @endif

                        <flux:text class="leading-7 text-zinc-700 dark:text-zinc-300">{{ $review->body }}</flux:text>
                    </article>
                @endforeach

                <div>
                    {{ $this->reviews->links() }}
                </div>
            </div>
        @endif
    </div>

    <flux:modal name="main.product.reviews.create.modal" class="md:w-96" flyout position="right">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('general.write_review') }}</flux:heading>
                <flux:text class="mt-1">{{ __('general.write_review_description') }}</flux:text>
            </div>

            <form wire:submit="save" class="space-y-4">
                <flux:field>
                    <flux:label>{{ __('general.rating') }}</flux:label>
                    <div class="flex items-center gap-1">
                        @for($s = 1; $s <= 5; $s++)
                            <button
                                type="button"
                                class="rounded p-1 transition hover:scale-110"
                                wire:click="$set('form.rating', {{ $s }})"
                            >
                                <flux:icon.star
                                    class="size-7 {{ $s <= $form->rating ? 'text-amber-400' : 'text-zinc-300 dark:text-zinc-600' }}"
                                    variant="{{ $s <= $form->rating ? 'solid' : 'outline' }}"
                                />
                            </button>
                        @endfor
                    </div>
                    <flux:error name="form.rating" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('general.review_title') }}</flux:label>
                    <flux:input wire:model="form.title" maxlength="120" />
                    <flux:error name="form.title" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('general.review_body') }}</flux:label>
                    <flux:textarea wire:model="form.body" rows="5" />
                    <flux:error name="form.body" />
                </flux:field>

                <flux:button type="submit" variant="primary" color="orange" class="w-full" icon="check">
                    {{ __('general.save') }}
                </flux:button>
            </form>
        </div>
    </flux:modal>
</div>
