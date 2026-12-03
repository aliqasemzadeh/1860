<?php

namespace App\Livewire\Main\Product;

use App\Livewire\Forms\Main\Product\ReviewForm;
use App\Models\Shop\Product;
use App\Models\Shop\ProductReview;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

class Reviews extends Component
{
    use WithPagination;

    public int $productId;

    public ReviewForm $form;

    public function mount(int $productId): void
    {
        $this->productId = $productId;
    }

    #[Computed]
    public function product(): ?Product
    {
        return Product::query()->find($this->productId);
    }

    /**
     * @return array{average: float, count: int, distribution: array<int, int>}
     */
    #[Computed]
    public function stats(): array
    {
        return ProductReview::statsForProduct($this->productId);
    }

    #[Computed]
    public function reviews(): LengthAwarePaginator
    {
        return ProductReview::query()
            ->approved()
            ->with('user:id,first_name,last_name')
            ->where('product_id', $this->productId)
            ->latest()
            ->paginate(5);
    }

    #[Computed]
    public function userReview(): ?ProductReview
    {
        if (! auth()->check()) {
            return null;
        }

        return ProductReview::query()
            ->where('product_id', $this->productId)
            ->where('user_id', auth()->id())
            ->first();
    }

    public function openCreateModal(): void
    {
        if (! auth()->check()) {
            $this->redirect(route('login'), navigate: true);

            return;
        }

        if ($this->userReview !== null) {
            Flux::toast(variant: 'warning', text: __('general.review_already_submitted'));

            return;
        }

        $this->form->resetForm();
        Flux::modal('main.product.reviews.create.modal')->show();
    }

    public function save(): void
    {
        if (! auth()->check()) {
            $this->redirect(route('login'), navigate: true);

            return;
        }

        if ($this->userReview !== null) {
            Flux::toast(variant: 'warning', text: __('general.review_already_submitted'));

            return;
        }

        if ($this->product === null) {
            Flux::toast(variant: 'danger', text: __('general.product_not_found'));

            return;
        }

        $this->form->store($this->productId, (int) auth()->id());

        unset($this->userReview, $this->reviews, $this->stats);

        Flux::modal('main.product.reviews.create.modal')->close();
        Flux::toast(variant: 'success', text: __('general.review_submitted'));
    }

    public function render()
    {
        return view('livewire.main.product.reviews');
    }
}
