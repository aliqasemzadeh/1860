<?php

namespace App\Services\Shop;

use App\Models\Content\Box;
use App\Models\Content\Post;
use App\Models\Shop\Category;
use App\Models\Shop\Product;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Tags\Tag;

class SitemapService
{
    public const CACHE_KEY = 'sitemap.urls.v4';

    public const CACHE_TTL_HOURS = 12;

    /**
     * @return list<array{loc: string, lastmod: Carbon|CarbonInterface, changefreq: string, priority: string, images?: list<string>}>
     */
    public function urls(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addHours(self::CACHE_TTL_HOURS), fn () => $this->build());
    }

    /**
     * @return list<array{loc: string, lastmod: Carbon|CarbonInterface, changefreq: string, priority: string, images?: list<string>}>
     */
    public function refresh(): array
    {
        $urls = $this->build();

        Cache::put(self::CACHE_KEY, $urls, now()->addHours(self::CACHE_TTL_HOURS));

        return $urls;
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        app(LlmsTxtService::class)->forget();
    }

    /**
     * @return list<array{loc: string, lastmod: Carbon|CarbonInterface, changefreq: string, priority: string, images?: list<string>}>
     */
    protected function build(): array
    {
        $categories = Category::query()
            ->select(['id', 'slug', 'slug_fa', 'updated_at'])
            ->orderBy('id')
            ->get();

        $products = Product::query()
            ->active()
            ->select(['id', 'slug', 'slug_fa', 'file_path', 'updated_at'])
            ->orderBy('id')
            ->get();

        $posts = Post::query()
            ->published()
            ->select(['id', 'slug', 'updated_at', 'published_at', 'status'])
            ->orderBy('id')
            ->get();

        $boxes = Box::query()
            ->where('is_active', true)
            ->select(['id', 'title_en', 'title_fa', 'updated_at', 'is_active'])
            ->orderBy('id')
            ->get();

        $tags = Tag::query()
            ->select(['id', 'slug', 'updated_at'])
            ->orderBy('id')
            ->get();

        $latestUpdate = collect([
            $categories->max('updated_at'),
            $products->max('updated_at'),
            $posts->max('updated_at'),
        ])
            ->filter()
            ->max();

        $settingsUpdatedAt = null;
        try {
            $raw = DB::table('settings')->max('updated_at');
            $settingsUpdatedAt = $raw ? Carbon::parse($raw) : null;
        } catch (\Throwable) {
            // settings table may not exist in some environments
        }

        $urls = [
            [
                'loc' => route('home'),
                'lastmod' => $latestUpdate ?? now(),
                'changefreq' => 'daily',
                'priority' => '1.0',
            ],
            [
                'loc' => route('contact.index'),
                'lastmod' => $settingsUpdatedAt ?? $latestUpdate ?? now(),
                'changefreq' => 'yearly',
                'priority' => '0.5',
            ],
            [
                'loc' => route('post.index'),
                'lastmod' => $posts->max('updated_at') ?? $latestUpdate ?? now(),
                'changefreq' => 'daily',
                'priority' => '0.7',
            ],
        ];

        foreach ($categories as $category) {
            $urls[] = [
                'loc' => $category->url,
                'lastmod' => $category->updated_at,
                'changefreq' => 'weekly',
                'priority' => '0.8',
            ];
        }

        foreach ($products as $product) {
            $entry = [
                'loc' => $product->url,
                'lastmod' => $product->updated_at,
                'changefreq' => 'weekly',
                'priority' => '0.6',
            ];

            if (filled($product->file_path)) {
                $entry['images'] = [url(Storage::url($product->file_path))];
            }

            $urls[] = $entry;
        }

        foreach ($posts as $post) {
            $urls[] = [
                'loc' => route('post.view', ['slug' => $post->slug]),
                'lastmod' => $post->updated_at,
                'changefreq' => 'weekly',
                'priority' => '0.6',
            ];
        }

        foreach ($boxes as $box) {
            $urls[] = [
                'loc' => route('content.box.view', ['id' => $box->id, 'slug' => $box->title_en ?: $box->title_fa]),
                'lastmod' => $box->updated_at,
                'changefreq' => 'weekly',
                'priority' => '0.5',
            ];
        }

        foreach ($tags as $tag) {
            $urls[] = [
                'loc' => route('tag.view', ['id' => $tag->id, 'slug' => self::tagSlug($tag)]),
                'lastmod' => $tag->updated_at ?? now(),
                'changefreq' => 'weekly',
                'priority' => '0.4',
            ];
        }

        return $urls;
    }

    protected static function tagSlug(Tag $tag): string
    {
        $slug = $tag->slug;

        if (is_array($slug)) {
            $slug = $slug[app()->getLocale()] ?? reset($slug);
        }

        return filled($slug) ? (string) $slug : (string) $tag->id;
    }
}
