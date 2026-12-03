<?php

namespace App\Livewire\Panel\Content\Post;

use App\Models\Content\Post;
use App\Services\Shop\SitemapService;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    protected const SORTABLE = ['title', 'status', 'published_at', 'created_at'];

    public string $search = '';

    public string $statusFilter = '';

    public string $sortBy = 'created_at';

    public string $sortDirection = 'desc';

    public function mount(): void
    {
        $this->authorize('content_post_index');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function sort(string $column): void
    {
        if (! in_array($column, self::SORTABLE, true)) {
            return;
        }

        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = 'asc';
        }
    }

    public const CACHE_VERSION_KEY = 'panel.content.post.index.version';

    #[Computed]
    public function posts(): LengthAwarePaginator
    {
        $sortBy = in_array($this->sortBy, self::SORTABLE, true) ? $this->sortBy : 'created_at';
        $sortDirection = $this->sortDirection === 'asc' ? 'asc' : 'desc';
        $page = $this->getPage();
        $version = (int) Cache::get(self::CACHE_VERSION_KEY, 1);

        $cacheKey = sprintf(
            'panel.content.post.index.v%d.%s',
            $version,
            md5(implode('|', [$this->search, $this->statusFilter, $sortBy, $sortDirection, $page]))
        );

        return Cache::remember($cacheKey, 60, function () use ($sortBy, $sortDirection) {
            return Post::query()
                ->with('tags')
                ->withCount('products')
                ->when($this->search, function ($query) {
                    $search = '%'.$this->search.'%';
                    $query->where(function ($q) use ($search) {
                        $q->where('title', 'like', $search)
                            ->orWhere('slug', 'like', $search);
                    });
                })
                ->when($this->statusFilter !== '', fn ($query) => $query->where('status', $this->statusFilter))
                ->orderBy($sortBy, $sortDirection)
                ->paginate(10);
        });
    }

    public static function bumpCacheVersion(): void
    {
        $version = (int) Cache::get(self::CACHE_VERSION_KEY, 1);
        Cache::forever(self::CACHE_VERSION_KEY, $version + 1);
    }

    public function delete(int $id): void
    {
        $this->authorize('content_post_delete');

        $post = Post::query()->with('products:id')->find($id);

        if ($post === null) {
            return;
        }

        $productIds = $post->products->pluck('id')->map(fn ($id) => (int) $id)->all();

        $post->delete();

        foreach ($productIds as $productId) {
            Cache::forget("product.{$productId}.related_posts");
        }

        app(SitemapService::class)->forget();
        self::bumpCacheVersion();
        unset($this->posts);

        $this->dispatch('panel.content.post.index.render');
        Flux::toast(variant: 'success', text: __('general.post_deleted'));
    }

    #[On('panel.content.post.index.render')]
    public function refreshPosts(): void
    {
        unset($this->posts);
    }

    #[Layout('layouts.panels.content')]
    public function render()
    {
        $this->authorize('content_post_index');

        return view('livewire.panel.content.post.index');
    }
}
