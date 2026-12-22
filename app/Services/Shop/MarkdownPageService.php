<?php

namespace App\Services\Shop;

use App\Models\Content\Post;
use App\Models\Shop\Category;
use App\Models\Shop\Product;
use App\Models\Shop\ProductReview;
use App\Settings\ContactSettings;
use App\Support\Seo\Seo;
use App\Support\Shop\CatalogPayload;
use App\Support\Shop\ProductSpecs;
use Illuminate\Http\Request;

class MarkdownPageService
{
    public function __construct(private readonly CatalogQueryService $catalog) {}

    public function forRequest(Request $request): ?string
    {
        $route = $request->route()?->getName();

        return match ($route) {
            'home' => $this->home(),
            'contact.index' => $this->contact(),
            'post.index' => $this->blog(),
            'post.view' => $this->post((string) $request->route('slug')),
            'category.view' => $this->category((int) $request->route('id')),
            'product.view' => $this->product((int) $request->route('id')),
            default => null,
        };
    }

    public function home(): string
    {
        $siteName = Seo::siteName();
        $lines = [
            '# '.$siteName,
            '',
            Seo::home()->description,
            '',
            '## '.__('general.categories'),
        ];

        foreach ($this->catalog->categories() as $category) {
            $lines[] = '- ['.$category->name.']('.$category->url.')';
        }

        $products = Product::query()
            ->active()
            ->with(['category:id,name,slug,slug_fa', 'brand:id,name'])
            ->withEffectivePrice()
            ->orderByAvailability()
            ->orderByDesc('created_at')
            ->limit(12)
            ->get();

        $lines[] = '';
        $lines[] = '## '.__('general.newest_products');
        foreach ($products as $product) {
            $lines[] = $this->productLine($product);
        }

        $posts = Post::query()->published()->orderByDesc('published_at')->limit(6)->get();
        if ($posts->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '## '.__('general.blog');
            foreach ($posts as $post) {
                $lines[] = '- ['.$post->title.']('.$post->url.')';
            }
        }

        return implode("\n", $lines)."\n";
    }

    public function contact(): string
    {
        $contact = app(ContactSettings::class);
        $lines = [
            '# '.__('general.contact_us'),
            '',
            __('general.contact_description'),
            '',
        ];

        foreach ([
            __('general.landline') => $contact->phone,
            __('general.mobile') => $contact->mobile,
            __('general.email') => $contact->email,
            __('general.address') => $contact->address,
        ] as $label => $value) {
            if (filled($value)) {
                $lines[] = '- **'.$label.'**: '.$value;
            }
        }

        return implode("\n", $lines)."\n";
    }

    public function blog(): string
    {
        $lines = ['# '.__('general.blog'), ''];

        foreach (Post::query()->published()->orderByDesc('published_at')->limit(24)->get() as $post) {
            $lines[] = '- ['.$post->title.']('.$post->url.')';
            if (filled($post->summary)) {
                $lines[] = '  '.$post->summary;
            }
        }

        return implode("\n", $lines)."\n";
    }

    public function post(string $slug): ?string
    {
        $post = Post::query()->published()->where('slug', $slug)->first();

        if (! $post) {
            return null;
        }

        $body = trim(html_entity_decode(strip_tags((string) $post->content), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return implode("\n", array_filter([
            '# '.$post->title,
            '',
            $post->summary,
            '',
            $body,
            '',
            '['.__('general.llms_canonical').']('.$post->url.')',
        ], fn ($line) => $line !== null))."\n";
    }

    public function category(int $id): ?string
    {
        $category = Category::query()->with('children')->find($id);

        if (! $category) {
            return null;
        }

        $lines = [
            '# '.$category->name,
            '',
            __('general.category_seo_description', ['name' => $category->name]),
            '',
        ];

        if ($category->children->isNotEmpty()) {
            $lines[] = '## '.__('general.categories');
            foreach ($category->children as $child) {
                $lines[] = '- ['.$child->name.']('.$child->url.')';
            }
            $lines[] = '';
        }

        $products = $this->catalog->products(categoryId: $category->id, perPage: 48);

        $lines[] = '## '.__('general.products');
        foreach ($products as $product) {
            $lines[] = $this->productLine($product);
        }

        $lines[] = '';
        $lines[] = '['.__('general.llms_canonical').']('.$category->url.')';

        return implode("\n", $lines)."\n";
    }

    public function product(int $id): ?string
    {
        $product = $this->catalog->product($id);

        if (! $product) {
            return null;
        }

        $payload = CatalogPayload::product($product, detailed: true);
        $availability = $payload['available'] ? __('general.in_stock_ready') : __('general.out_of_stock');
        $price = $payload['price_toman']
            ? number_format((float) $payload['price_toman'], 0).' '.__('general.toman')
            : __('general.price_not_available');

        $lines = [
            '# '.$product->name,
            '',
            filled($product->en_name) ? $product->en_name : null,
            '- SKU: '.$product->sku,
            '- '.__('general.brand').': '.($product->brand?->name ?: '-'),
            '- '.__('general.category').': '.($product->category?->name ?: '-'),
            '- '.__('general.final_price').': '.$price,
            '- '.$availability,
            '- URL: '.$product->url,
            '',
        ];

        if (filled($payload['description'])) {
            $lines[] = '## '.__('general.description');
            $lines[] = $payload['description'];
            $lines[] = '';
        }

        $groups = ProductSpecs::groups($product);
        if ($groups->isNotEmpty()) {
            $lines[] = '## '.__('general.technical_specifications');
            foreach ($groups as $group => $rows) {
                $lines[] = '### '.$group;
                foreach ($rows as $row) {
                    $lines[] = '- **'.$row['label'].'**: '.$row['value'];
                }
                $lines[] = '';
            }
        }

        $reviews = ProductReview::query()
            ->approved()
            ->where('product_id', $product->id)
            ->latest()
            ->limit(10)
            ->get(['rating', 'title', 'body']);

        if ($reviews->isNotEmpty()) {
            $lines[] = '## '.__('general.user_reviews');
            foreach ($reviews as $review) {
                $title = filled($review->title) ? $review->title.': ' : '';
                $lines[] = '- '.$review->rating.'/5 — '.$title.$review->body;
            }
            $lines[] = '';
        }

        return implode("\n", array_filter($lines, fn ($line) => $line !== null))."\n";
    }

    protected function productLine(Product $product): string
    {
        $payload = CatalogPayload::product($product);
        $price = $payload['price_toman']
            ? number_format((float) $payload['price_toman'], 0).' '.__('general.toman')
            : __('general.price_not_available');
        $stock = $payload['available'] ? __('general.remaining') : __('general.out_of_stock');

        return '- ['.$product->name.']('.$product->url.') — '.$price.' — '.$stock;
    }
}
