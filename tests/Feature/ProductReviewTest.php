<?php

use App\Enums\OrderStatusEnum;
use App\Enums\ProductReviewStatusEnum;
use App\Jobs\Notification\SendSmsMessageJob;
use App\Livewire\Main\Product\Reviews;
use App\Livewire\Panel\Content\Review\Index as ReviewIndex;
use App\Models\Shop\Brand;
use App\Models\Shop\Category;
use App\Models\Shop\Order;
use App\Models\Shop\OrderItem;
use App\Models\Shop\Product;
use App\Models\Shop\ProductReview;
use App\Models\Shop\ProductReviewInvite;
use App\Models\Shop\Unit;
use App\Models\User;
use App\Support\Seo\SeoSchema;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

function createReviewProduct(array $attributes = []): Product
{
    $id = uniqid();

    $category = Category::create([
        'name' => 'Review Cat '.$id,
        'slug' => 'review-cat-'.$id,
        'slug_fa' => 'review-cat-fa-'.$id,
    ]);

    $brand = Brand::create([
        'name' => 'Review Brand '.$id,
        'slug' => 'review-brand-'.$id,
        'slug_fa' => 'review-brand-fa-'.$id,
    ]);

    $unit = Unit::create(['name' => 'عدد '.$id]);

    return Product::create(array_merge([
        'name' => 'Review Product '.$id,
        'slug' => 'review-product-'.$id,
        'slug_fa' => 'review-product-fa-'.$id,
        'file_path' => 'products/review.jpg',
        'file_name' => 'review.jpg',
        'description' => 'Review product description',
        'category_id' => $category->id,
        'brand_id' => $brand->id,
        'unit_id' => $unit->id,
        'is_active' => true,
    ], $attributes));
}

test('logged in user can submit a pending product review', function () {
    $product = createReviewProduct();
    $user = User::create(['mobile' => '0912'.random_int(1000000, 9999999), 'first_name' => 'Ali']);

    Livewire::actingAs($user)
        ->test(Reviews::class, ['productId' => $product->id])
        ->set('form.rating', 5)
        ->set('form.title', 'عالی بود')
        ->set('form.body', 'از خرید این محصول راضی هستم و کیفیت خوبی دارد.')
        ->call('save')
        ->assertHasNoErrors();

    $review = ProductReview::query()->first();

    expect($review)->not->toBeNull()
        ->and($review->status)->toBe(ProductReviewStatusEnum::Pending)
        ->and($review->is_verified_purchase)->toBeFalse()
        ->and($review->rating)->toBe(5);
});

test('only approved reviews are listed on product page', function () {
    $product = createReviewProduct();
    $author = User::create(['mobile' => '0912'.random_int(1000000, 9999999), 'first_name' => 'Sara']);

    ProductReview::create([
        'product_id' => $product->id,
        'user_id' => $author->id,
        'rating' => 4,
        'body' => 'این نظر هنوز تأیید نشده است و نباید دیده شود.',
        'status' => ProductReviewStatusEnum::Pending,
    ]);

    $approvedAuthor = User::create(['mobile' => '0912'.random_int(1000000, 9999999), 'first_name' => 'Reza']);

    ProductReview::create([
        'product_id' => $product->id,
        'user_id' => $approvedAuthor->id,
        'rating' => 5,
        'body' => 'این نظر تأیید شده است و باید نمایش داده شود.',
        'status' => ProductReviewStatusEnum::Approved,
        'approved_at' => now(),
        'is_verified_purchase' => true,
    ]);

    Livewire::test(Reviews::class, ['productId' => $product->id])
        ->assertSee('این نظر تأیید شده است و باید نمایش داده شود.')
        ->assertDontSee('این نظر هنوز تأیید نشده است و نباید دیده شود.')
        ->assertSee(__('general.verified_purchase_tooltip'));
});

test('buyer review is marked as verified purchase', function () {
    $product = createReviewProduct();
    $user = User::create(['mobile' => '0912'.random_int(1000000, 9999999), 'first_name' => 'Buyer']);

    $order = Order::create([
        'user_id' => $user->id,
        'order_number' => 'R'.random_int(100000, 999999),
        'status' => OrderStatusEnum::Processing->value,
        'subtotal_amount' => 1000,
        'total_amount' => 1000,
        'paid_at' => now()->subDays(8),
    ]);

    OrderItem::create([
        'order_id' => $order->id,
        'sku' => (string) $product->id,
        'name' => $product->name,
        'quantity' => 1,
        'unit_price_amount' => 1000,
        'discount_amount' => 0,
        'tax_amount' => 0,
        'total_amount' => 1000,
    ]);

    Livewire::actingAs($user)
        ->test(Reviews::class, ['productId' => $product->id])
        ->set('form.rating', 4)
        ->set('form.body', 'خریدار واقعی هستم و نظرم باید تیک تأیید داشته باشد.')
        ->call('save')
        ->assertHasNoErrors();

    expect(ProductReview::query()->first()->is_verified_purchase)->toBeTrue()
        ->and(ProductReview::query()->first()->order_id)->toBe($order->id);
});

test('admin can approve and reject reviews', function () {
    foreach (['content_review_index', 'content_review_approve', 'content_review_reject', 'content_review_delete'] as $perm) {
        Permission::firstOrCreate(['name' => $perm]);
    }

    $admin = User::create(['mobile' => '0912'.random_int(1000000, 9999999)]);
    $admin->givePermissionTo(['content_review_index', 'content_review_approve', 'content_review_reject', 'content_review_delete']);

    $product = createReviewProduct();
    $author = User::create(['mobile' => '0912'.random_int(1000000, 9999999), 'first_name' => 'Nima']);

    $review = ProductReview::create([
        'product_id' => $product->id,
        'user_id' => $author->id,
        'rating' => 3,
        'body' => 'این نظر برای بررسی ادمین ثبت شده است.',
        'status' => ProductReviewStatusEnum::Pending,
    ]);

    Livewire::actingAs($admin)
        ->test(ReviewIndex::class)
        ->assertStatus(200)
        ->call('approve', $review->id)
        ->assertHasNoErrors();

    expect($review->fresh()->status)->toBe(ProductReviewStatusEnum::Approved);

    Livewire::actingAs($admin)
        ->test(ReviewIndex::class)
        ->call('reject', $review->id)
        ->assertHasNoErrors();

    expect($review->fresh()->status)->toBe(ProductReviewStatusEnum::Rejected);
});

test('review invite sms is sent seven days after purchase', function () {
    Queue::fake();

    $product = createReviewProduct(['name' => 'گوشی تستی']);
    $user = User::create(['mobile' => '09121234567', 'first_name' => 'Customer']);

    $order = Order::create([
        'user_id' => $user->id,
        'order_number' => 'S'.random_int(100000, 999999),
        'status' => OrderStatusEnum::Processing->value,
        'subtotal_amount' => 1000,
        'total_amount' => 1000,
        'paid_at' => now()->subDays(7)->subHour(),
    ]);

    OrderItem::create([
        'order_id' => $order->id,
        'sku' => (string) $product->id,
        'name' => $product->name,
        'quantity' => 1,
        'unit_price_amount' => 1000,
        'discount_amount' => 0,
        'tax_amount' => 0,
        'total_amount' => 1000,
    ]);

    Artisan::call('shop:send-review-invite-sms');

    Queue::assertPushed(SendSmsMessageJob::class, function (SendSmsMessageJob $job) use ($user) {
        return $job->mobile === $user->mobile
            && str_contains($job->text, 'گوشی تستی')
            && str_contains($job->text, 'tab=reviews');
    });

    expect(ProductReviewInvite::query()->count())->toBe(1);

    Artisan::call('shop:send-review-invite-sms');

    Queue::assertPushed(SendSmsMessageJob::class, 1);
});

test('product schema includes aggregate rating when approved reviews exist', function () {
    $product = createReviewProduct(['name' => 'SEO Rated Product']);
    $author = User::create(['mobile' => '0912'.random_int(1000000, 9999999), 'first_name' => 'SEO']);

    ProductReview::create([
        'product_id' => $product->id,
        'user_id' => $author->id,
        'rating' => 5,
        'title' => 'عالی',
        'body' => 'این محصول برای تست اسکیما سئو ثبت شده است.',
        'status' => ProductReviewStatusEnum::Approved,
        'approved_at' => now(),
    ]);

    $schema = SeoSchema::product($product, null, [], 'description');

    expect($schema)->toHaveKey('aggregateRating')
        ->and($schema['aggregateRating']['@type'])->toBe('AggregateRating')
        ->and($schema['aggregateRating']['ratingValue'])->toBe('5.0')
        ->and($schema['aggregateRating']['reviewCount'])->toBe('1')
        ->and($schema)->toHaveKey('review')
        ->and($schema['review'][0]['@type'])->toBe('Review')
        ->and($schema['review'][0]['reviewRating']['ratingValue'])->toBe('5');
});
