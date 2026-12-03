<?php

namespace App\Console\Commands\Shop;

use App\Jobs\Notification\SendSmsMessageJob;
use App\Models\Shop\Order;
use App\Models\Shop\Product;
use App\Models\Shop\ProductReview;
use App\Models\Shop\ProductReviewInvite;
use Illuminate\Console\Command;

class SendReviewInviteSmsCommand extends Command
{
    protected $signature = 'shop:send-review-invite-sms {--days=7 : Days after payment before sending invite}';

    protected $description = 'Send product review invitation SMS seven days after purchase';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $orders = Order::query()
            ->with(['user:id,mobile', 'items'])
            ->whereNotNull('paid_at')
            ->where('paid_at', '<=', $cutoff)
            ->whereHas('user', fn ($query) => $query->whereNotNull('mobile')->where('mobile', '!=', ''))
            ->latest('paid_at')
            ->limit(300)
            ->get();

        $sent = 0;

        foreach ($orders as $order) {
            $mobile = $order->user?->mobile;

            if (! filled($mobile)) {
                continue;
            }

            $productIds = $order->items
                ->map(fn ($item) => (int) ($item->sku ?: data_get($item->meta, 'product_id')))
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->values();

            foreach ($productIds as $productId) {
                $alreadyInvited = ProductReviewInvite::query()
                    ->where('order_id', $order->id)
                    ->where('product_id', $productId)
                    ->exists();

                if ($alreadyInvited) {
                    continue;
                }

                $alreadyReviewed = ProductReview::query()
                    ->where('user_id', $order->user_id)
                    ->where('product_id', $productId)
                    ->exists();

                if ($alreadyReviewed) {
                    ProductReviewInvite::query()->create([
                        'order_id' => $order->id,
                        'product_id' => $productId,
                        'user_id' => $order->user_id,
                        'sent_at' => now(),
                    ]);

                    continue;
                }

                $product = Product::query()->find($productId);

                if ($product === null) {
                    continue;
                }

                $url = $product->url.'?tab=reviews';

                dispatch(new SendSmsMessageJob(
                    $mobile,
                    __('general.review_invite_sms', [
                        'product' => $product->name,
                        'url' => $url,
                    ])
                ));

                ProductReviewInvite::query()->create([
                    'order_id' => $order->id,
                    'product_id' => $productId,
                    'user_id' => $order->user_id,
                    'sent_at' => now(),
                ]);

                $sent++;
            }
        }

        $this->info("Sent {$sent} review invitation SMS message(s).");

        return self::SUCCESS;
    }
}
