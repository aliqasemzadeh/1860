<?php

use App\Models\Shop\Brand;
use App\Models\Shop\Category;
use App\Models\Shop\Product;
use App\Models\Shop\ProductPrice;
use App\Models\Shop\Unit;
use App\Support\Seo\Seo;
use App\Support\Seo\SeoSchema;
use Illuminate\Support\Facades\Blade;

function createTestProduct(array $attributes = []): Product
{
    $category = Category::create([
        'name' => 'Category '.uniqid(),
        'slug' => 'cat-'.uniqid(),
        'slug_fa' => 'cat-fa-'.uniqid(),
    ]);

    $brand = Brand::create([
        'name' => 'Brand '.uniqid(),
        'slug' => 'brand-'.uniqid(),
        'slug_fa' => 'brand-fa-'.uniqid(),
    ]);

    $unit = Unit::create([
        'name' => 'عدد',
    ]);

    $id = uniqid();

    return Product::create(array_merge([
        'name' => 'Product '.$id,
        'slug' => 'product-'.$id,
        'slug_fa' => 'product-fa-'.$id,
        'file_path' => 'products/sample.jpg',
        'file_name' => 'sample.jpg',
        'description' => 'Product description',
        'category_id' => $category->id,
        'brand_id' => $brand->id,
        'unit_id' => $unit->id,
    ], $attributes));
}

test('product model accessors work as expected', function () {
    $brand = Brand::create(['name' => 'Acme Brand', 'slug' => 'acme-brand', 'slug_fa' => 'acme-brand-fa']);
    $category = Category::create(['name' => 'Electronics', 'slug' => 'electronics', 'slug_fa' => 'electronics-fa']);
    $unit = Unit::create(['name' => 'عدد']);

    $product = Product::create([
        'name' => 'Awesome Smartphone',
        'en_name' => 'Awesome Smartphone EN',
        'slug' => 'awesome-smartphone',
        'slug_fa' => 'awesome-smartphone-fa',
        'description' => '<p>Super fast and durable smartphone.</p>',
        'file_path' => 'products/sample.jpg',
        'file_name' => 'sample.jpg',
        'brand_id' => $brand->id,
        'category_id' => $category->id,
        'unit_id' => $unit->id,
    ]);

    ProductPrice::create([
        'product_id' => $product->id,
        'price' => 500000,
        'sale_price' => 450000,
        'quantity' => 10,
        'is_default' => 1,
    ]);

    expect($product->image_url)->not->toBeNull()
        ->and($product->sku)->toBe((string) $product->id)
        ->and($product->stock)->toBe(10.0)
        ->and($product->in_stock)->toBeTrue()
        ->and($product->price)->toBe('500000')
        ->and($product->brand_name)->toBe('Acme Brand')
        ->and($product->category_name)->toBe('Electronics');
});

test('product schema component renders valid json-ld with required fields', function () {
    $brand = Brand::create(['name' => 'TechCorp', 'slug' => 'techcorp', 'slug_fa' => 'techcorp-fa']);
    $category = Category::create(['name' => 'Gadgets', 'slug' => 'gadgets', 'slug_fa' => 'gadgets-fa']);
    $product = createTestProduct([
        'name' => 'Super Gadget',
        'description' => 'A wonderful gadget for all purposes.',
        'brand_id' => $brand->id,
        'category_id' => $category->id,
    ]);

    ProductPrice::create([
        'product_id' => $product->id,
        'price' => 1000000,
        'quantity' => 5,
        'is_default' => 1,
    ]);

    $html = Blade::render('<x-product-schema :product="$product" />', ['product' => $product]);

    expect($html)->toContain('application/ld+json')
        ->and($html)->toContain('"@type":"Product"')
        ->and($html)->toContain('"name":"Super Gadget"')
        ->and($html)->toContain('"sku":"'.$product->id.'"')
        ->and($html)->toContain('"category":"Gadgets"')
        ->and($html)->toContain('"@type":"Brand"')
        ->and($html)->toContain('"name":"TechCorp"')
        ->and($html)->toContain('"@type":"Offer"')
        ->and($html)->toContain('"priceCurrency":"IRR"')
        ->and($html)->toContain('"price":"10000000"')
        ->and($html)->toContain('"@type":"UnitPriceSpecification"')
        ->and($html)->toContain('"priceValidUntil":"'.now()->addDays(30)->toDateString().'"')
        ->and($html)->toContain('https://schema.org/InStock')
        ->and($html)->toContain('"@type":"MerchantReturnPolicy"')
        ->and($html)->toContain('"applicableCountry":"IR"')
        ->and($html)->toContain('https://schema.org/MerchantReturnFiniteReturnWindow')
        ->and($html)->toContain('"merchantReturnDays":7')
        ->and($html)->toContain('https://schema.org/ReturnByMail')
        ->and($html)->toContain('https://schema.org/FreeReturn')
        ->and($html)->toContain('"@type":"OfferShippingDetails"')
        ->and($html)->toContain('"@type":"ShippingDeliveryTime"');
});

test('product schema handles out of stock product', function () {
    $product = createTestProduct([
        'name' => 'Soldout Item',
        'brand_id' => 0,
        'category_id' => 0,
    ]);

    ProductPrice::create([
        'product_id' => $product->id,
        'price' => 200000,
        'quantity' => 0,
        'is_default' => 1,
    ]);

    $html = Blade::render('<x-product-schema :product="$product" />', ['product' => $product]);

    expect($html)->toContain('https://schema.org/OutOfStock')
        ->and($html)->toContain('"name":"Default Brand"')
        ->and($html)->not->toContain('"category":');
});

test('product view page contains comprehensive product schema in head', function () {
    $product = createTestProduct([
        'name' => 'Wireless Headphones',
    ]);

    ProductPrice::create([
        'product_id' => $product->id,
        'price' => 3500000,
        'quantity' => 15,
        'is_default' => 1,
    ]);

    $response = $this->get($product->url);

    $response->assertStatus(200)
        ->assertSee('application/ld+json', false)
        ->assertSee('"@type":"Product"', false)
        ->assertSee('Wireless Headphones')
        ->assertSee('"@type":"Offer"', false)
        ->assertSee('35000000', false)
        ->assertSee('"@type":"MerchantReturnPolicy"', false)
        ->assertSee('"@type":"OfferShippingDetails"', false)
        ->assertSee('"@type":"BreadcrumbList"', false);
});

test('seo schema generator creates product schema with return policy and shipping', function () {
    $brand = Brand::create(['name' => 'Apple', 'slug' => 'apple', 'slug_fa' => 'apple-fa']);
    $product = createTestProduct([
        'name' => 'iPhone 15',
        'brand_id' => $brand->id,
    ]);

    $price = ProductPrice::create([
        'product_id' => $product->id,
        'price' => 2500000,
        'quantity' => 0,
        'is_default' => 1,
    ]);

    $schema = SeoSchema::product($product, $price, [], 'iPhone 15 description');

    expect($schema['@type'])->toBe('Product')
        ->and($schema['brand']['name'])->toBe('Apple')
        ->and($schema['offers'])->toBeArray()
        ->and($schema['offers']['@type'])->toBe('Offer')
        ->and($schema['offers']['priceCurrency'])->toBe('IRR')
        ->and($schema['offers']['price'])->toBe('25000000')
        ->and($schema['offers']['priceSpecification']['@type'])->toBe('UnitPriceSpecification')
        ->and($schema['offers']['priceSpecification']['price'])->toBe('25000000')
        ->and($schema['offers']['availability'])->toBe('https://schema.org/OutOfStock')
        ->and($schema['offers']['hasMerchantReturnPolicy'])->toBeArray()
        ->and($schema['offers']['hasMerchantReturnPolicy']['@type'])->toBe('MerchantReturnPolicy')
        ->and($schema['offers']['shippingDetails'])->toBeArray()
        ->and($schema['offers']['shippingDetails']['@type'])->toBe('OfferShippingDetails');
});

test('seo schema omits offers when product has no valid price', function () {
    $product = createTestProduct([
        'name' => 'Priceless Item',
    ]);

    $schema = SeoSchema::product($product, null, [], 'No price description');

    expect($schema['@type'])->toBe('Product')
        ->and($schema)->not->toHaveKey('offers');
});

test('seo schema omits offers when product price is zero', function () {
    $product = createTestProduct([
        'name' => 'Zero Price Item',
    ]);

    $price = ProductPrice::create([
        'product_id' => $product->id,
        'price' => 0,
        'sale_price' => null,
        'quantity' => 5,
        'is_default' => 1,
    ]);

    $schema = SeoSchema::product($product, $price, [], 'Zero price description');

    expect($schema)->not->toHaveKey('offers');
});

test('seo product prefers editable meta title and description', function () {
    $brand = Brand::create(['name' => 'جی پلاس', 'slug' => 'gplus', 'slug_fa' => 'gplus-fa']);
    $product = createTestProduct([
        'name' => 'پرینتر چند کاره جی پلاس مدل Gplus GP-G323N',
        'en_name' => 'Gplus GP-G323N Multifunction Printer',
        'description' => '<p>'.str_repeat('متن توضیحات محصول برای تست سئو. ', 20).'</p>',
        'meta_title' => 'خرید پرینتر چندکاره جی پلاس GP-G323N',
        'meta_description' => 'خرید پرینتر چندکاره جی پلاس مدل GP-G323N با قیمت روز، گارانتی معتبر و ارسال سریع.',
        'brand_id' => $brand->id,
    ]);
    $product->load('brand', 'category', 'tags');

    $price = ProductPrice::create([
        'product_id' => $product->id,
        'price' => 34700000,
        'quantity' => 3,
        'is_default' => 1,
    ]);

    $seo = Seo::product($product, $price, []);

    expect($seo->title)->toBe('خرید پرینتر چندکاره جی پلاس GP-G323N')
        ->and($seo->description)->toBe('خرید پرینتر چندکاره جی پلاس مدل GP-G323N با قیمت روز، گارانتی معتبر و ارسال سریع.')
        ->and($seo->schemas[0]['mpn'])->toBe('GP-G323N')
        ->and($seo->schemas[0]['name'])->toBe('پرینتر چند کاره جی پلاس مدل Gplus GP-G323N')
        ->and(mb_strlen($seo->schemas[0]['description']))->toBeGreaterThan(160);
});

test('seo product title falls back to short name without duplicate brand and en name', function () {
    $brand = Brand::create(['name' => 'جی پلاس', 'slug' => 'gplus-2', 'slug_fa' => 'gplus-2-fa']);
    $product = createTestProduct([
        'name' => 'پرینتر چند کاره جی پلاس مدل Gplus GP-G323N',
        'en_name' => 'Gplus GP-G323N Multifunction Printer',
        'brand_id' => $brand->id,
    ]);
    $product->load('brand', 'category', 'tags');

    $seo = Seo::product($product, null, []);

    expect($seo->title)->toBe('پرینتر چند کاره جی پلاس مدل Gplus GP-G323N')
        ->and($seo->title)->not->toContain('Multifunction Printer');
});

test('seo clean truncates on word boundaries', function () {
    $text = 'پرینتر چندکاره جی پلاس مدل GP-G323N برای انجام امور چاپ و اسکن اسناد در خانه یا محیط کار قابل بررسی است';

    $cleaned = Seo::clean($text, 60);

    expect($cleaned)->toEndWith('...')
        ->and(mb_strlen($cleaned))->toBeLessThanOrEqual(63)
        ->and($cleaned)->toContain('پرینتر چندکاره')
        ->and($cleaned)->not->toContain('بررسی است');
});
