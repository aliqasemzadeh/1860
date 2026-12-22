<?php

namespace App\Support\Seo;

use App\Models\Content\Post;
use App\Models\Shop\Category;
use App\Models\Shop\Product;
use App\Models\Shop\ProductPrice;
use App\Models\Shop\ProductReview;
use App\Settings\ContactSettings;
use App\Settings\GeneralSettings;
use App\Settings\SocialSettings;
use App\Support\Shop\ProductSpecs;
use Illuminate\Support\Facades\Storage;

class SeoSchema
{
    /**
     * @return array<string, mixed>
     */
    public static function organization(): array
    {
        $general = app(GeneralSettings::class);
        $contact = app(ContactSettings::class);
        $socials = array_values(app(SocialSettings::class)->active());

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => $general->title ?: config('app.name'),
            'url' => route('home'),
        ];

        $logo = $general->logoUrl() ?? asset('images/logo.png');
        if ($logo) {
            $schema['logo'] = url($logo);
        }

        if ($socials !== []) {
            $schema['sameAs'] = $socials;
        }

        $telephone = $contact->mobile ?: $contact->phone;
        $contactPoint = array_filter([
            '@type' => 'ContactPoint',
            'telephone' => $telephone,
            'email' => $contact->email,
            'contactType' => 'customer service',
        ], fn ($value) => filled($value));

        if (count($contactPoint) > 2) {
            $schema['contactPoint'] = $contactPoint;
        }

        if (filled($contact->address)) {
            $schema['address'] = [
                '@type' => 'PostalAddress',
                'streetAddress' => $contact->address,
                'addressCountry' => 'IR',
            ];
        }

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    public static function website(): array
    {
        $general = app(GeneralSettings::class);

        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => $general->title ?: config('app.name'),
            'url' => route('home'),
            'inLanguage' => 'fa-IR',
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => route('search.index').'?q={search_term_string}',
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }

    /**
     * @param  iterable<int, array{file_path?: string}|object>  $images
     * @return array<string, mixed>
     */
    public static function product(Product $product, ?ProductPrice $price, iterable $images, string $description): array
    {
        $canonicalUrl = $product->url;

        $imageUrls = [];
        foreach ($images as $image) {
            $path = is_array($image) ? ($image['file_path'] ?? null) : ($image->file_path ?? null);
            if (filled($path)) {
                $imageUrls[] = url(Storage::url($path));
            }
        }

        if ($imageUrls === [] && filled($product->file_path)) {
            $imageUrls[] = url(Storage::url($product->file_path));
        }

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => self::productName($product),
            'description' => $description,
            'sku' => (string) ($product->sku ?? $product->id),
            'mpn' => self::productMpn($product),
            'url' => $canonicalUrl,
        ];

        if ($product->tags && $product->tags->isNotEmpty()) {
            $schema['keywords'] = $product->tags->pluck('name')->implode(', ');
        }

        if ($imageUrls !== []) {
            $schema['image'] = count($imageUrls) === 1 ? $imageUrls[0] : $imageUrls;
        }

        $schema['brand'] = [
            '@type' => 'Brand',
            'name' => $product->brand?->name ?? 'Default Brand',
        ];

        if ($product->category) {
            $schema['category'] = $product->category->name;
        }

        $additionalProperties = ProductSpecs::additionalProperties($product);
        if ($additionalProperties !== []) {
            $schema['additionalProperty'] = array_map(fn (array $property) => [
                '@type' => 'PropertyValue',
                'name' => $property['name'],
                'value' => $property['value'],
            ], $additionalProperties);
        }

        $merchantReturnPolicy = [
            '@type' => 'MerchantReturnPolicy',
            'applicableCountry' => 'IR',
            'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
            'merchantReturnDays' => 7,
            'returnMethod' => 'https://schema.org/ReturnByMail',
            'returnFees' => 'https://schema.org/FreeReturn',
        ];

        $shippingDetails = [
            '@type' => 'OfferShippingDetails',
            'shippingRate' => [
                '@type' => 'MonetaryAmount',
                'value' => '0',
                'currency' => 'IRR',
            ],
            'shippingDestination' => [
                '@type' => 'DefinedRegion',
                'addressCountry' => 'IR',
            ],
            'deliveryTime' => [
                '@type' => 'ShippingDeliveryTime',
                'handlingTime' => [
                    '@type' => 'QuantitativeValue',
                    'minValue' => 0,
                    'maxValue' => 1,
                    'unitCode' => 'd',
                ],
                'transitTime' => [
                    '@type' => 'QuantitativeValue',
                    'minValue' => 1,
                    'maxValue' => 3,
                    'unitCode' => 'd',
                ],
            ],
        ];

        if ($product->is_active) {
            [$tomanPrice, $quantity] = self::resolveOfferPrice($product, $price);

            // Google requires Offer.price or priceSpecification.price; never emit offers with "0"/empty.
            if ($tomanPrice > 0) {
                $currency = config('seo.currency', 'IRR');
                $irrPrice = (string) ($tomanPrice * (float) config('seo.currency_multiplier', 10));

                $schema['offers'] = [
                    '@type' => 'Offer',
                    'url' => $canonicalUrl,
                    'priceCurrency' => $currency,
                    // Prices are stored in Toman; Schema.org expects IRR (Rial).
                    'price' => $irrPrice,
                    'priceSpecification' => [
                        '@type' => 'UnitPriceSpecification',
                        'price' => $irrPrice,
                        'priceCurrency' => $currency,
                    ],
                    'priceValidUntil' => now()->addDays(30)->toDateString(),
                    'availability' => $quantity > 0
                        ? 'https://schema.org/InStock'
                        : 'https://schema.org/OutOfStock',
                    'itemCondition' => 'https://schema.org/NewCondition',
                    'hasMerchantReturnPolicy' => $merchantReturnPolicy,
                    'shippingDetails' => $shippingDetails,
                    'seller' => [
                        '@type' => 'Organization',
                        'name' => app(GeneralSettings::class)->title ?: config('app.name'),
                    ],
                ];
            }
        }

        $reviewStats = ProductReview::statsForProduct((int) $product->id);

        if ($reviewStats['count'] > 0) {
            $schema['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => number_format($reviewStats['average'], 1, '.', ''),
                'reviewCount' => (string) $reviewStats['count'],
                'bestRating' => '5',
                'worstRating' => '1',
            ];

            $approvedReviews = ProductReview::query()
                ->approved()
                ->with('user:id,first_name,last_name')
                ->where('product_id', $product->id)
                ->latest()
                ->limit(5)
                ->get();

            if ($approvedReviews->isNotEmpty()) {
                $schema['review'] = $approvedReviews->map(function (ProductReview $review) {
                    $authorName = trim((string) ($review->user?->name ?? ''));

                    return array_filter([
                        '@type' => 'Review',
                        'author' => [
                            '@type' => 'Person',
                            'name' => $authorName !== '' ? $authorName : __('general.customer'),
                        ],
                        'datePublished' => $review->created_at?->toDateString(),
                        'reviewBody' => $review->body,
                        'name' => $review->title,
                        'reviewRating' => [
                            '@type' => 'Rating',
                            'ratingValue' => (string) $review->rating,
                            'bestRating' => '5',
                            'worstRating' => '1',
                        ],
                    ], fn ($value) => $value !== null && $value !== '');
                })->values()->all();
            }
        }

        return $schema;
    }

    /**
     * Resolve a sellable Toman price and stock quantity for Product offers.
     *
     * @return array{0: float, 1: float} [tomanPrice, quantity]
     */
    protected static function resolveOfferPrice(Product $product, ?ProductPrice $price): array
    {
        $record = $price ?? ($product->default_price['record'] ?? null);

        if ($record) {
            $listPrice = self::numericAmount($record->price);
            $salePrice = self::numericAmount($record->sale_price);
            $toman = ($salePrice > 0 && $listPrice > 0 && $salePrice < $listPrice)
                ? $salePrice
                : $listPrice;

            if ($toman <= 0) {
                $toman = self::numericAmount($product->price);
            }

            return [$toman, self::numericAmount($record->quantity)];
        }

        return [
            self::numericAmount($product->price),
            self::numericAmount($product->stock),
        ];
    }

    protected static function numericAmount(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        return (float) $value;
    }

    /**
     * @param  iterable<int, Product>  $products
     * @return array<string, mixed>
     */
    public static function collectionPage(Category $category, iterable $products, string $description): array
    {
        $itemList = [];
        $position = 1;

        foreach ($products as $product) {
            $itemList[] = [
                '@type' => 'ListItem',
                'position' => $position++,
                'url' => $product->url,
                'name' => $product->name,
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => $category->name,
            'description' => $description,
            'url' => $category->url,
            'mainEntity' => [
                '@type' => 'ItemList',
                'numberOfItems' => count($itemList),
                'itemListElement' => $itemList,
            ],
        ];
    }

    /**
     * @param  list<array{name: string, url: string}>  $items
     * @return array<string, mixed>
     */
    public static function breadcrumbs(array $items): array
    {
        $elements = [];

        foreach (array_values($items) as $index => $item) {
            $elements[] = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $item['name'],
                'item' => $item['url'],
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $elements,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function contactPage(): array
    {
        $organization = self::organization();
        unset($organization['@context']);

        return [
            '@context' => 'https://schema.org',
            '@type' => 'ContactPage',
            'name' => __('general.contact_us'),
            'url' => route('contact.index'),
            'mainEntity' => $organization,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function article(Post $post): array
    {
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $post->title,
            'description' => $post->summary ?: $post->title,
            'url' => $post->url,
            'inLanguage' => 'fa-IR',
            'mainEntityOfPage' => $post->url,
            'publisher' => [
                '@type' => 'Organization',
                'name' => app(GeneralSettings::class)->title ?: config('app.name'),
            ],
        ];

        if ($post->published_at) {
            $schema['datePublished'] = $post->published_at->toAtomString();
        }

        if ($post->updated_at) {
            $schema['dateModified'] = $post->updated_at->toAtomString();
        }

        if (filled($post->featured_image_url)) {
            $schema['image'] = $post->featured_image_url;
        }

        return $schema;
    }

    public static function productName(Product $product): string
    {
        $name = trim((string) $product->name);

        if ($name !== '') {
            return $name;
        }

        return trim((string) $product->en_name);
    }

    public static function productMpn(Product $product): string
    {
        $enName = trim((string) $product->en_name);

        if ($enName !== '' && preg_match('/\b([A-Z]{1,12}[- ]?[A-Z]?\d{2,}[A-Z0-9-]*)\b/i', $enName, $matches)) {
            return strtoupper(str_replace(' ', '-', $matches[1]));
        }

        if ($enName !== '') {
            return $enName;
        }

        return (string) ($product->sku ?? $product->id);
    }
}
