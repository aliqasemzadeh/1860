<?php

use App\Jobs\Notification\SendBaleMessageJob;
use App\Jobs\Shop\TorobPriceSetterJob;
use App\Livewire\Panel\Shop\Product\PriceFetchers;
use App\Models\Shop\Brand;
use App\Models\Shop\Category;
use App\Models\Shop\PriceFetcher;
use App\Models\Shop\Product;
use App\Models\Shop\ProductPrice;
use App\Models\Shop\TorobPriceSetter;
use App\Models\Shop\Unit;
use App\Models\User;
use App\Scrapers\TorobScraper;
use App\Support\TorobChallengeGuard;
use EduLazaro\Larascraper\Support\ScraperResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

function createTorobPricingRule(array $setterOverrides = [], array $priceOverrides = []): array
{
    $suffix = uniqid();
    $category = Category::create([
        'name' => 'Torob category '.$suffix,
        'slug' => 'torob-category-'.$suffix,
        'slug_fa' => 'torob-category-fa-'.$suffix,
    ]);
    $brand = Brand::create([
        'name' => 'Torob brand '.$suffix,
        'slug' => 'torob-brand-'.$suffix,
        'slug_fa' => 'torob-brand-fa-'.$suffix,
    ]);
    $unit = Unit::create(['name' => 'عدد '.$suffix]);
    $product = Product::create([
        'name' => 'Torob product '.$suffix,
        'slug' => 'torob-product-'.$suffix,
        'slug_fa' => 'torob-product-fa-'.$suffix,
        'file_path' => 'products/torob-test.jpg',
        'file_name' => 'torob-test.jpg',
        'category_id' => $category->id,
        'brand_id' => $brand->id,
        'unit_id' => $unit->id,
    ]);
    $price = ProductPrice::create(array_merge([
        'product_id' => $product->id,
        'price' => 22_000_000,
        'quantity' => 5,
        'is_default' => true,
    ], $priceOverrides));
    $fetcher = PriceFetcher::create([
        'product_id' => $product->id,
        'type' => 'torob',
        'url' => 'https://torob.com/p/ad77d6f4-d0de-4ec9-9572-a05fbd27ad70/sample/',
    ]);
    $setter = TorobPriceSetter::create(array_merge([
        'price_fetcher_id' => $fetcher->id,
        'product_price_id' => $price->id,
        'own_shop_names' => ['هجده شصت'],
        'step_amount' => 10_000,
        'min_price' => 18_000_000,
        'max_price' => 24_000_000,
        'is_active' => true,
    ], $setterOverrides));

    return compact('product', 'price', 'fetcher', 'setter');
}

function fakeTorobOffers(array $offers): void
{
    $scraper = Mockery::mock(TorobScraper::class);
    $scraper->shouldReceive('handleToResponse')
        ->once()
        ->andReturn(new ScraperResponse(data: $offers));

    app()->instance(TorobScraper::class, $scraper);
}

function useFetchersTestLog(): string
{
    $path = storage_path('logs/fetchers-test-'.uniqid('', true).'.log');

    config()->set('logging.channels.fetchers', [
        'driver' => 'single',
        'path' => $path,
        'level' => 'debug',
        'replace_placeholders' => true,
    ]);

    Log::forgetChannel('fetchers');

    return $path;
}

beforeEach(function () {
    Cache::flush();
});

test('Torob panel formats prices with Persian digits', function () {
    app()->setLocale('fa');

    expect((new PriceFetchers)->formatNumber(1_234_567))
        ->toBe('۱,۲۳۴,۵۶۷');
});

test('price fetchers accept long percent-encoded Torob URLs', function () {
    expect(Schema::getColumnType('price_fetchers', 'url'))->toBe('text');

    ['fetcher' => $fetcher] = createTorobPricingRule();
    $longUrl = 'https://torob.com/p/ad77d6f4-d0de-4ec9-9572-a05fbd27ad70/'.str_repeat('%D9%BE%D8%B1%DB%8C%D9%86%D8%AA%D8%B1-', 20);

    $fetcher->update(['url' => $longUrl]);

    expect($fetcher->fresh()->url)->toBe($longUrl)
        ->and(strlen($longUrl))->toBeGreaterThan(255);
});

test('torob pricing rule undercuts the cheapest eligible competitor and excludes own shop', function () {
    Queue::fake([SendBaleMessageJob::class]);

    ['price' => $price, 'fetcher' => $fetcher, 'setter' => $setter] = createTorobPricingRule();

    fakeTorobOffers([
        ['availability' => true, 'shop_name' => 'هجده‌شصت', 'price' => 19_500_000, 'prk' => 'self'],
        ['availability' => true, 'shop_name' => 'رقیب معتبر', 'price' => 21_000_000, 'prk' => 'competitor'],
        ['availability' => false, 'shop_name' => 'ناموجود', 'price' => 18_000_000, 'prk' => 'unavailable'],
    ]);

    TorobPriceSetterJob::dispatchSync($setter);

    $setter->refresh();
    $currentPrice = $setter->productPrice;

    expect((int) $currentPrice->price)->toBe(20_990_000)
        ->and((int) $currentPrice->sale_price)->toBe(20_990_000)
        ->and($setter->product_price_id)->not->toBe($price->id)
        ->and((int) $price->fresh()->price)->toBe(22_000_000)
        ->and($fetcher->fresh()->last_price)->toBe(21_000_000)
        ->and($setter->status)->toBe(TorobPriceSetter::STATUS_UPDATED)
        ->and($setter->last_competitor_shop)->toBe('رقیب معتبر');

    Queue::assertPushed(SendBaleMessageJob::class, function (SendBaleMessageJob $job) use ($price): bool {
        return str_contains($job->text, 'رقیب معتبر')
            && str_contains($job->text, number_format(22_000_000))
            && str_contains($job->text, number_format(20_990_000))
            && str_contains($job->text, $price->product->name);
    });
});

test('torob offer fetcher logs ranked competitor prices', function () {
    $logPath = useFetchersTestLog();

    ['setter' => $setter] = createTorobPricingRule();

    fakeTorobOffers([
        ['availability' => true, 'shop_name' => 'هجده‌شصت', 'price' => 19_500_000, 'prk' => 'self'],
        ['availability' => true, 'shop_name' => 'رقیب گران', 'price' => 22_500_000, 'prk' => 'expensive'],
        ['availability' => true, 'shop_name' => 'رقیب معتبر', 'price' => 21_000_000, 'prk' => 'competitor'],
        ['availability' => false, 'shop_name' => 'ناموجود', 'price' => 18_000_000, 'prk' => 'unavailable'],
    ]);

    TorobPriceSetterJob::dispatchSync($setter);

    $log = file_get_contents($logPath);

    expect($log)->toContain('Torob: لیست قیمت رقبا')
        ->and($log)->toContain('"outcome":"competitor_selected"')
        ->and($log)->toContain('"eligible_count":2')
        ->and($log)->toContain('"selected_shop":"رقیب معتبر"')
        ->and($log)->toContain('"selected_price":21000000')
        ->and($log)->toContain('نفر 1: رقیب معتبر — 21,000,000')
        ->and($log)->toContain('نفر 2: رقیب گران — 22,500,000')
        ->and($log)->not->toContain('هجده‌شصت')
        ->and($log)->not->toContain('ناموجود');
});

test('torob pricing rule keeps the current price when stop loss is reached', function () {
    Queue::fake([SendBaleMessageJob::class]);
    $logPath = useFetchersTestLog();

    ['price' => $price, 'setter' => $setter] = createTorobPricingRule([
        'min_price' => 20_000_000,
    ]);

    fakeTorobOffers([
        ['availability' => true, 'shop_name' => 'رقیب', 'price' => 19_900_000],
    ]);

    TorobPriceSetterJob::dispatchSync($setter);

    expect((int) $price->fresh()->price)->toBe(22_000_000)
        ->and($setter->fresh()->status)->toBe(TorobPriceSetter::STATUS_FLOOR_REACHED)
        ->and($setter->fresh()->last_target_price)->toBe(19_890_000);

    Queue::assertNotPushed(SendBaleMessageJob::class);

    $log = file_get_contents($logPath);
    expect($log)->toContain('Torob: قیمت عوض نشد')
        ->and($log)->toContain('"outcome":"floor_reached"')
        ->and($log)->toContain('"competitor_price":19900000')
        ->and($log)->toContain('"candidate_price":19890000')
        ->and($log)->toContain('"min_price":20000000')
        ->and($log)->toContain('حد ضرر')
        ->and($log)->toContain('"selection_reason":"all_below_floor_fallback"')
        ->and($log)->toContain('"outcome":"competitor_selected"');
});

test('torob pricing skips competitors that would breach the floor and undercuts the next viable rival', function () {
    Queue::fake([SendBaleMessageJob::class]);
    $logPath = useFetchersTestLog();

    ['price' => $price, 'fetcher' => $fetcher, 'setter' => $setter] = createTorobPricingRule([
        'step_amount' => 100_000,
        'min_price' => 31_000_000,
        'max_price' => 40_000_000,
    ], [
        'price' => 35_000_000,
    ]);

    fakeTorobOffers([
        ['availability' => true, 'shop_name' => 'رایان پرینتر', 'price' => 28_340_000, 'prk' => 'rank1'],
        ['availability' => true, 'shop_name' => 'مای کامپیوتر خوارزمی', 'price' => 34_500_000, 'prk' => 'rank2'],
        ['availability' => true, 'shop_name' => 'شاپ 9', 'price' => 35_500_000, 'prk' => 'rank3'],
    ]);

    TorobPriceSetterJob::dispatchSync($setter);

    $setter->refresh();

    expect((int) $setter->productPrice->price)->toBe(34_400_000)
        ->and((int) $setter->productPrice->sale_price)->toBe(34_400_000)
        ->and($setter->product_price_id)->not->toBe($price->id)
        ->and((int) $price->fresh()->price)->toBe(35_000_000)
        ->and($fetcher->fresh()->last_price)->toBe(34_500_000)
        ->and($setter->status)->toBe(TorobPriceSetter::STATUS_UPDATED)
        ->and($setter->last_competitor_shop)->toBe('مای کامپیوتر خوارزمی')
        ->and($setter->last_competitor_price)->toBe(34_500_000);

    $log = file_get_contents($logPath);
    expect($log)->toContain('"selected_shop":"مای کامپیوتر خوارزمی"')
        ->and($log)->toContain('"selected_price":34500000')
        ->and($log)->toContain('"selected_rank":2')
        ->and($log)->toContain('"selection_reason":"skipped_1_below_floor"')
        ->and($log)->toContain('"outcome":"competitor_selected"')
        ->and($log)->toContain('"outcome":"updated"')
        ->and($log)->toContain('نفر 2')
        ->and($log)->toContain('"shop_name":"رایان پرینتر"')
        ->and($log)->toContain('"candidate_price":28240000');
});

test('torob pricing logs an unchanged decision when current price already matches the target', function () {
    $logPath = useFetchersTestLog();

    ['price' => $price, 'setter' => $setter] = createTorobPricingRule([], [
        'price' => 20_990_000,
        'sale_price' => 20_990_000,
    ]);

    fakeTorobOffers([
        ['availability' => true, 'shop_name' => 'رقیب معتبر', 'price' => 21_000_000],
    ]);

    TorobPriceSetterJob::dispatchSync($setter);

    expect((int) $price->fresh()->price)->toBe(20_990_000)
        ->and((int) $price->fresh()->sale_price)->toBe(20_990_000)
        ->and($setter->fresh()->status)->toBe(TorobPriceSetter::STATUS_UNCHANGED);

    $log = file_get_contents($logPath);
    expect($log)->toContain('Torob: قیمت عوض نشد')
        ->and($log)->toContain('"outcome":"unchanged"')
        ->and($log)->toContain('"competitor_price":21000000')
        ->and($log)->toContain('"target_price":20990000')
        ->and($log)->toContain('"current_effective_price":20990000')
        ->and($log)->toContain('یکی است');
});

test('fetchers log channel is configured as a daily file', function () {
    $channel = config('logging.channels.fetchers');

    expect($channel)->toMatchArray([
        'driver' => 'daily',
        'path' => storage_path('logs/fetchers.log'),
    ]);
});

test('torob pricing rule caps a high target at the configured maximum', function () {
    ['price' => $price, 'setter' => $setter] = createTorobPricingRule();

    fakeTorobOffers([
        ['availability' => true, 'shop_name' => 'رقیب', 'price' => 30_000_000],
    ]);

    TorobPriceSetterJob::dispatchSync($setter);

    $setter->refresh();

    expect((int) $setter->productPrice->price)->toBe(24_000_000)
        ->and((int) $setter->productPrice->sale_price)->toBe(24_000_000)
        ->and($setter->product_price_id)->not->toBe($price->id)
        ->and($setter->last_target_price)->toBe(24_000_000)
        ->and($setter->status)->toBe(TorobPriceSetter::STATUS_UPDATED);
});

test('torob pricing updates both price and sale_price when an old invalid sale price exists', function () {
    ['price' => $price, 'setter' => $setter] = createTorobPricingRule([], [
        'sale_price' => 23_000_000,
    ]);

    fakeTorobOffers([
        ['availability' => true, 'shop_name' => 'رقیب', 'price' => 23_510_000],
    ]);

    TorobPriceSetterJob::dispatchSync($setter);

    $setter->refresh();

    expect((int) $setter->productPrice->price)->toBe(23_500_000)
        ->and((int) $setter->productPrice->sale_price)->toBe(23_500_000)
        ->and($setter->product_price_id)->not->toBe($price->id);
});

test('torob pricing updates both price and sale_price when an effective discount already exists', function () {
    Queue::fake([SendBaleMessageJob::class]);

    ['price' => $price, 'setter' => $setter] = createTorobPricingRule([], [
        'price' => 25_000_000,
        'sale_price' => 22_500_000,
    ]);

    fakeTorobOffers([
        ['availability' => true, 'shop_name' => 'رقیب معتبر', 'price' => 21_000_000],
    ]);

    TorobPriceSetterJob::dispatchSync($setter);

    $setter->refresh();
    $currentPrice = $setter->productPrice;

    expect((int) $currentPrice->price)->toBe(20_990_000)
        ->and((int) $currentPrice->sale_price)->toBe(20_990_000)
        ->and($setter->product_price_id)->not->toBe($price->id)
        ->and((int) $price->fresh()->price)->toBe(25_000_000)
        ->and((int) $price->fresh()->sale_price)->toBe(22_500_000)
        ->and($setter->status)->toBe(TorobPriceSetter::STATUS_UPDATED);
});

test('torob pricing rule fails closed when no eligible competitor exists', function () {
    ['price' => $price, 'fetcher' => $fetcher, 'setter' => $setter] = createTorobPricingRule();

    fakeTorobOffers([
        ['availability' => true, 'shop_name' => 'هجده شصت', 'price' => 19_500_000],
        ['availability' => false, 'shop_name' => 'رقیب ناموجود', 'price' => 18_000_000],
    ]);

    TorobPriceSetterJob::dispatchSync($setter);

    expect((int) $price->fresh()->price)->toBe(22_000_000)
        ->and($fetcher->fresh()->last_price)->toBeNull()
        ->and($setter->fresh()->status)->toBe(TorobPriceSetter::STATUS_NO_COMPETITOR);
});

test('invalid Torob URLs are rejected before making an outbound request', function () {
    ['price' => $price, 'setter' => $setter] = createTorobPricingRule();
    $setter->priceFetcher->update(['url' => 'https://example.com/p/ad77d6f4-d0de-4ec9-9572-a05fbd27ad70/']);
    $scraper = Mockery::mock(TorobScraper::class);
    $scraper->shouldNotReceive('handleToResponse');
    app()->instance(TorobScraper::class, $scraper);

    expect(fn () => TorobPriceSetterJob::dispatchSync($setter))->toThrow(RuntimeException::class)
        ->and((int) $price->fresh()->price)->toBe(22_000_000);
});

test('shop users can create and toggle a Torob pricing rule from the price fetcher panel', function () {
    ['product' => $product, 'price' => $price, 'fetcher' => $oldFetcher] = createTorobPricingRule();
    $oldFetcher->delete();

    Gate::define('shop_access', fn (): bool => true);
    $this->actingAs(User::create([
        'first_name' => 'Torob',
        'last_name' => 'Manager',
        'mobile' => '0912'.random_int(1000000, 9999999),
    ]));

    $component = Livewire::test(PriceFetchers::class)
        ->call('assignData', $product->id)
        ->set('type', 'torob')
        ->set('url', 'https://torob.com/p/ad77d6f4-d0de-4ec9-9572-a05fbd27ad70/sample/')
        ->set('productPriceId', $price->id)
        ->set('ownShopNames', 'هجده شصت، فروشگاه دوم')
        ->set('stepAmount', '10,000')
        ->set('minPrice', '18,000,000')
        ->set('maxPrice', '24,000,000')
        ->call('addPriceFetcher')
        ->assertHasNoErrors();

    $fetcher = PriceFetcher::query()->where('product_id', $product->id)->sole();
    $setter = $fetcher->torobPriceSetter;

    expect($fetcher->type)->toBe('torob')
        ->and($setter)->not->toBeNull()
        ->and($setter->own_shop_names)->toBe(['هجده شصت', 'فروشگاه دوم'])
        ->and($setter->step_amount)->toBe(10_000);

    $component->call('toggleTorobPriceSetter', $fetcher->id);

    expect($setter->fresh()->is_active)->toBeFalse();
});

test('shop users can edit an existing Torob pricing rule from the price fetcher panel', function () {
    ['product' => $product, 'price' => $price, 'fetcher' => $fetcher, 'setter' => $setter] = createTorobPricingRule([
        'own_shop_names' => ['هجده شصت'],
        'step_amount' => 10_000,
        'min_price' => 18_000_000,
        'max_price' => 24_000_000,
        'is_active' => true,
    ]);
    $secondPrice = ProductPrice::create([
        'product_id' => $product->id,
        'price' => 21_000_000,
        'quantity' => 3,
        'is_default' => false,
    ]);

    Gate::define('shop_access', fn (): bool => true);
    $this->actingAs(User::create([
        'first_name' => 'Torob',
        'last_name' => 'Editor',
        'mobile' => '0912'.random_int(1000000, 9999999),
    ]));

    $component = Livewire::test(PriceFetchers::class)
        ->call('assignData', $product->id)
        ->call('editTorobPriceFetcher', $fetcher->id)
        ->assertSet('editingPriceFetcherId', $fetcher->id)
        ->assertSet('type', 'torob')
        ->assertSet('url', $fetcher->url)
        ->assertSet('productPriceId', $price->id)
        ->assertSet('ownShopNames', 'هجده شصت')
        ->assertSet('stepAmount', '10000')
        ->assertSet('minPrice', '18000000')
        ->assertSet('maxPrice', '24000000')
        ->assertSet('torobEnabled', true)
        ->set('url', 'https://torob.com/p/ad77d6f4-d0de-4ec9-9572-a05fbd27ad70/updated/')
        ->set('productPriceId', $secondPrice->id)
        ->set('ownShopNames', 'هجده شصت، فروشگاه سوم')
        ->set('stepAmount', '۲۵٬۰۰۰')
        ->set('minPrice', '19,500,000')
        ->set('maxPrice', '25,000,000')
        ->set('torobEnabled', false)
        ->call('updateTorobPriceFetcher')
        ->assertHasNoErrors()
        ->assertSet('editingPriceFetcherId', null);

    $setter->refresh();
    $fetcher->refresh();

    expect($fetcher->url)->toBe('https://torob.com/p/ad77d6f4-d0de-4ec9-9572-a05fbd27ad70/updated/')
        ->and($setter->product_price_id)->toBe($secondPrice->id)
        ->and($setter->own_shop_names)->toBe(['هجده شصت', 'فروشگاه سوم'])
        ->and($setter->step_amount)->toBe(25_000)
        ->and($setter->min_price)->toBe(19_500_000)
        ->and($setter->max_price)->toBe(25_000_000)
        ->and($setter->is_active)->toBeFalse()
        ->and($setter->status)->toBe(TorobPriceSetter::STATUS_INACTIVE);
});

test('editing a Torob rule keeps the current variant unique and rejects variants used elsewhere', function () {
    ['product' => $product, 'price' => $price, 'fetcher' => $fetcher] = createTorobPricingRule();
    ['price' => $otherPrice, 'setter' => $otherSetter] = createTorobPricingRule();

    Gate::define('shop_access', fn (): bool => true);
    $this->actingAs(User::create([
        'first_name' => 'Torob',
        'last_name' => 'Unique',
        'mobile' => '0912'.random_int(1000000, 9999999),
    ]));

    Livewire::test(PriceFetchers::class)
        ->call('assignData', $product->id)
        ->call('editTorobPriceFetcher', $fetcher->id)
        ->set('stepAmount', '15,000')
        ->set('minPrice', '18,000,000')
        ->set('maxPrice', '24,000,000')
        ->call('updateTorobPriceFetcher')
        ->assertHasNoErrors()
        ->assertSet('editingPriceFetcherId', null);

    expect($fetcher->fresh()->torobPriceSetter->step_amount)->toBe(15_000)
        ->and($fetcher->fresh()->torobPriceSetter->product_price_id)->toBe($price->id);

    Livewire::test(PriceFetchers::class)
        ->call('assignData', $product->id)
        ->call('editTorobPriceFetcher', $fetcher->id)
        ->set('productPriceId', $otherPrice->id)
        ->set('stepAmount', '15,000')
        ->set('minPrice', '18,000,000')
        ->set('maxPrice', '24,000,000')
        ->call('updateTorobPriceFetcher')
        ->assertHasErrors(['productPriceId']);

    expect($fetcher->fresh()->torobPriceSetter->product_price_id)->toBe($price->id)
        ->and($otherSetter->fresh()->product_price_id)->toBe($otherPrice->id);
});

test('editing a Torob rule from another product is rejected', function () {
    ['fetcher' => $foreignFetcher] = createTorobPricingRule();
    ['product' => $product] = createTorobPricingRule();

    Gate::define('shop_access', fn (): bool => true);
    $this->actingAs(User::create([
        'first_name' => 'Torob',
        'last_name' => 'Scope',
        'mobile' => '0912'.random_int(1000000, 9999999),
    ]));

    Livewire::test(PriceFetchers::class)
        ->call('assignData', $product->id)
        ->call('editTorobPriceFetcher', $foreignFetcher->id)
        ->assertSet('editingPriceFetcherId', null)
        ->assertSet('type', 'digikala');
});

test('Torob sync command dispatches only active pricing rules', function () {
    Queue::fake();
    ['setter' => $activeSetter] = createTorobPricingRule();
    ['setter' => $inactiveSetter] = createTorobPricingRule(['is_active' => false]);

    $this->artisan('shop:sync-torob-prices')->assertSuccessful();

    Queue::assertPushed(TorobPriceSetterJob::class, 1);
    Queue::assertPushed(
        TorobPriceSetterJob::class,
        fn (TorobPriceSetterJob $job): bool => $job->priceSetter->is($activeSetter)
    );
    Queue::assertNotPushed(
        TorobPriceSetterJob::class,
        fn (TorobPriceSetterJob $job): bool => $job->priceSetter->is($inactiveSetter)
    );
});

test('Torob sync command dispatches least recently checked rules first', function () {
    Queue::fake();
    ['setter' => $recentSetter] = createTorobPricingRule([
        'last_checked_at' => now()->subMinutes(5),
    ]);
    ['setter' => $neverCheckedSetter] = createTorobPricingRule([
        'last_checked_at' => null,
    ]);
    ['setter' => $oldSetter] = createTorobPricingRule([
        'last_checked_at' => now()->subDay(),
    ]);

    $this->artisan('shop:sync-torob-prices')->assertSuccessful();

    $dispatchedIds = Queue::pushed(TorobPriceSetterJob::class)
        ->map(fn (TorobPriceSetterJob $job): int => $job->priceSetter->id)
        ->all();

    expect($dispatchedIds)->toBe([
        $neverCheckedSetter->id,
        $oldSetter->id,
        $recentSetter->id,
    ]);
});

test('Torob sync command stops remaining rules while ARCaptcha cooldown is active', function () {
    ['price' => $firstPrice, 'setter' => $firstSetter] = createTorobPricingRule();
    ['price' => $secondPrice, 'setter' => $secondSetter] = createTorobPricingRule();
    Cache::put(TorobChallengeGuard::CACHE_KEY, now()->addHour()->timestamp, 3600);

    $scraper = Mockery::mock(TorobScraper::class);
    $scraper->shouldNotReceive('handleToResponse');
    app()->instance(TorobScraper::class, $scraper);

    $this->artisan('shop:sync-torob-prices --sync')
        ->expectsOutputToContain('ARCaptcha')
        ->assertFailed();

    expect($firstSetter->fresh()->status)->toBe(TorobPriceSetter::STATUS_FETCH_FAILED)
        ->and($firstSetter->fresh()->last_error)->toContain('ARCaptcha')
        ->and($secondSetter->fresh()->status)->toBe(TorobPriceSetter::STATUS_IDLE)
        ->and($firstPrice->fresh()->price)->toBe($firstPrice->price)
        ->and($secondPrice->fresh()->price)->toBe($secondPrice->price);
});
