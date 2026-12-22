<?php

namespace App\Services\Shop;

use App\Models\Content\Post;
use App\Models\Shop\Category;
use App\Settings\ContactSettings;
use App\Settings\GeneralSettings;
use App\Support\Seo\Seo;
use Illuminate\Support\Facades\Cache;

class LlmsTxtService
{
    public const CACHE_KEY = 'llms.txt.v1';

    public const CACHE_TTL_HOURS = 12;

    public function render(): string
    {
        return Cache::remember(self::CACHE_KEY, now()->addHours(self::CACHE_TTL_HOURS), fn () => $this->build());
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    protected function build(): string
    {
        $general = app(GeneralSettings::class);
        $contact = app(ContactSettings::class);
        $siteName = Seo::siteName();
        $description = filled($general->description)
            ? $general->description
            : __('general.seo_home_description', ['name' => $siteName]);

        $lines = [
            '# '.$siteName,
            '',
            '> '.$description,
            '',
            __('general.llms_intro', ['name' => $siteName]),
            '',
            '## '.__('general.llms_store'),
            '- ['.__('general.home').']('.route('home').'): '.__('general.llms_home_desc'),
            '- ['.__('general.blog').']('.route('post.index').'): '.__('general.llms_blog_desc'),
            '- ['.__('general.contact_us').']('.route('contact.index').'): '.__('general.llms_contact_desc'),
            '- [Sitemap]('.route('sitemap').')',
            '- [Catalog API]('.url('/api/v1/products').')',
            '- [OpenAPI]('.url('/openapi.json').')',
            '- [MCP]('.url('/mcp').'): '.__('general.llms_mcp_desc'),
            '',
        ];

        $contactBits = array_filter([
            $contact->phone,
            $contact->mobile,
            $contact->email,
            $contact->address,
        ]);

        if ($contactBits !== []) {
            $lines[] = '## '.__('general.contact_us');
            foreach ($contactBits as $bit) {
                $lines[] = '- '.$bit;
            }
            $lines[] = '';
        }

        $categories = Category::query()
            ->where('main_category_id', 0)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'slug_fa']);

        if ($categories->isNotEmpty()) {
            $lines[] = '## '.__('general.categories');
            foreach ($categories as $category) {
                $lines[] = '- ['.$category->name.']('.$category->url.')';
            }
            $lines[] = '';
        }

        $posts = Post::query()
            ->published()
            ->orderByDesc('published_at')
            ->limit(12)
            ->get(['id', 'title', 'slug', 'summary']);

        if ($posts->isNotEmpty()) {
            $lines[] = '## '.__('general.blog');
            foreach ($posts as $post) {
                $summary = filled($post->summary) ? ': '.$post->summary : '';
                $lines[] = '- ['.$post->title.']('.$post->url.')'.$summary;
            }
            $lines[] = '';
        }

        $lines[] = '## Optional';
        $lines[] = '- ['.__('general.search').']('.route('search.index').'?q=)';
        $lines[] = '- Markdown: send `Accept: text/markdown` or add `?format=md` to public pages.';

        return implode("\n", $lines)."\n";
    }
}
