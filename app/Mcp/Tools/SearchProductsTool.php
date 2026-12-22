<?php

namespace App\Mcp\Tools;

use App\Services\Shop\CatalogQueryService;
use App\Support\Shop\CatalogPayload;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Search active store products by name, English name, or description. Returns price in Toman, stock, and product URL.')]
#[IsReadOnly]
class SearchProductsTool extends Tool
{
    public function handle(Request $request, CatalogQueryService $catalog): Response
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'max:120'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:24'],
        ]);

        $products = $catalog->products(
            query: $validated['query'],
            categoryId: isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            perPage: (int) ($validated['limit'] ?? 12),
        );

        return Response::json([
            'total' => $products->total(),
            'products' => collect($products->items())->map(fn ($product) => CatalogPayload::product($product))->values(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Product search text.')->required(),
            'category_id' => $schema->integer()->description('Optional category id to narrow results.'),
            'limit' => $schema->integer()->description('Maximum products to return, up to 24.'),
        ];
    }
}
