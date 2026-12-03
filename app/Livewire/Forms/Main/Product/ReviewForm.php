<?php

namespace App\Livewire\Forms\Main\Product;

use App\Enums\ProductReviewStatusEnum;
use App\Models\Shop\ProductReview;
use Illuminate\Validation\ValidationException;
use Livewire\Form;

class ReviewForm extends Form
{
    public int $rating = 5;

    public string $title = '';

    public string $body = '';

    public function store(int $productId, int $userId): ProductReview
    {
        $validated = $this->validate(
            [
                'rating' => ['required', 'integer', 'min:1', 'max:5'],
                'title' => ['nullable', 'string', 'max:120'],
                'body' => ['required', 'string', 'min:10', 'max:2000'],
            ],
            [],
            [
                'rating' => __('general.rating'),
                'title' => __('general.review_title'),
                'body' => __('general.review_body'),
            ]
        );

        if (ProductReview::query()->where('user_id', $userId)->where('product_id', $productId)->exists()) {
            throw ValidationException::withMessages([
                'body' => __('general.review_already_submitted'),
            ]);
        }

        $isVerified = ProductReview::userHasPurchasedProduct($userId, $productId);
        $orderId = $isVerified
            ? ProductReview::latestPaidOrderIdForProduct($userId, $productId)
            : null;

        return ProductReview::query()->create([
            'product_id' => $productId,
            'user_id' => $userId,
            'order_id' => $orderId,
            'rating' => (int) $validated['rating'],
            'title' => filled($validated['title'] ?? null) ? trim($validated['title']) : null,
            'body' => trim($validated['body']),
            'status' => ProductReviewStatusEnum::Pending,
            'is_verified_purchase' => $isVerified,
        ]);
    }

    public function resetForm(): void
    {
        $this->reset(['rating', 'title', 'body']);
        $this->rating = 5;
    }
}
