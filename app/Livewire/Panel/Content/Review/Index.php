<?php

namespace App\Livewire\Panel\Content\Review;

use App\Enums\ProductReviewStatusEnum;
use App\Models\Shop\Product;
use App\Models\Shop\ProductReview;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    protected const SORTABLE = ['rating', 'status', 'created_at'];

    public string $search = '';

    public string $statusFilter = '';

    public string $productFilter = '';

    public string $sortBy = 'created_at';

    public string $sortDirection = 'desc';

    public ?int $viewingReviewId = null;

    public function mount(): void
    {
        $this->authorize('content_review_index');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedProductFilter(): void
    {
        $this->resetPage();
    }

    public function sort(string $column): void
    {
        if (! in_array($column, self::SORTABLE, true)) {
            return;
        }

        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = 'asc';
        }
    }

    #[Computed]
    public function reviews(): LengthAwarePaginator
    {
        $sortBy = in_array($this->sortBy, self::SORTABLE, true) ? $this->sortBy : 'created_at';
        $sortDirection = $this->sortDirection === 'asc' ? 'asc' : 'desc';

        return ProductReview::query()
            ->with([
                'product:id,name,slug,slug_fa',
                'user:id,first_name,last_name,mobile',
            ])
            ->when($this->search !== '', function ($query) {
                $search = '%'.$this->search.'%';
                $query->where(function ($q) use ($search) {
                    $q->where('title', 'like', $search)
                        ->orWhere('body', 'like', $search)
                        ->orWhereHas('user', function ($userQuery) use ($search) {
                            $userQuery->where('first_name', 'like', $search)
                                ->orWhere('last_name', 'like', $search)
                                ->orWhere('mobile', 'like', $search);
                        })
                        ->orWhereHas('product', fn ($productQuery) => $productQuery->where('name', 'like', $search));
                });
            })
            ->when($this->statusFilter !== '', fn ($query) => $query->where('status', $this->statusFilter))
            ->when($this->productFilter !== '', fn ($query) => $query->where('product_id', (int) $this->productFilter))
            ->orderBy($sortBy, $sortDirection)
            ->orderByDesc('id')
            ->paginate(10);
    }

    #[Computed]
    public function products(): Collection
    {
        return Product::query()
            ->orderBy('name')
            ->limit(200)
            ->get(['id', 'name']);
    }

    #[Computed]
    public function viewingReview(): ?ProductReview
    {
        if ($this->viewingReviewId === null) {
            return null;
        }

        return ProductReview::query()
            ->with([
                'product:id,name,slug,slug_fa',
                'user:id,first_name,last_name,mobile',
            ])
            ->find($this->viewingReviewId);
    }

    public function view(int $id): void
    {
        $this->authorize('content_review_index');

        $this->viewingReviewId = $id;
        unset($this->viewingReview);

        Flux::modal('panel.content.review.view.modal')->show();
    }

    public function approve(int $id): void
    {
        $this->authorize('content_review_approve');

        $review = ProductReview::query()->find($id);

        if ($review === null) {
            return;
        }

        $review->update([
            'status' => ProductReviewStatusEnum::Approved,
            'approved_at' => now(),
            'rejected_at' => null,
        ]);

        unset($this->reviews, $this->viewingReview);
        $this->dispatch('panel.content.review.index.render');
        Flux::toast(variant: 'success', text: __('general.review_approved'));
    }

    public function reject(int $id): void
    {
        $this->authorize('content_review_reject');

        $review = ProductReview::query()->find($id);

        if ($review === null) {
            return;
        }

        $review->update([
            'status' => ProductReviewStatusEnum::Rejected,
            'rejected_at' => now(),
            'approved_at' => null,
        ]);

        unset($this->reviews, $this->viewingReview);
        $this->dispatch('panel.content.review.index.render');
        Flux::toast(variant: 'success', text: __('general.review_rejected'));
    }

    public function delete(int $id): void
    {
        $this->authorize('content_review_delete');

        $review = ProductReview::query()->find($id);

        if ($review === null) {
            return;
        }

        $review->delete();

        if ($this->viewingReviewId === $id) {
            $this->viewingReviewId = null;
            Flux::modal('panel.content.review.view.modal')->close();
        }

        unset($this->reviews, $this->viewingReview);
        $this->dispatch('panel.content.review.index.render');
        Flux::toast(variant: 'success', text: __('general.review_deleted'));
    }

    #[Layout('layouts.panels.content')]
    #[On('panel.content.review.index.render')]
    public function render()
    {
        $this->authorize('content_review_index');

        return view('livewire.panel.content.review.index');
    }
}
