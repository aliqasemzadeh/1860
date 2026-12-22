<?php

namespace App\Mcp\Tools;

use App\Models\Content\Post;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List published blog articles with title, summary, and URL.')]
#[IsReadOnly]
class ListPostsTool extends Tool
{
    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:24'],
        ]);

        $posts = Post::query()
            ->published()
            ->orderByDesc('published_at')
            ->limit((int) ($validated['limit'] ?? 12))
            ->get(['id', 'title', 'slug', 'summary', 'published_at']);

        return Response::json([
            'posts' => $posts->map(fn (Post $post) => [
                'id' => (int) $post->id,
                'title' => $post->title,
                'summary' => $post->summary,
                'url' => $post->url,
                'published_at' => $post->published_at?->toDateString(),
            ])->values(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'limit' => $schema->integer()->description('Maximum articles to return, up to 24.'),
        ];
    }
}
