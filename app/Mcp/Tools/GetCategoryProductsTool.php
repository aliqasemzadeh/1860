<?php

namespace App\Mcp\Tools;

use App\Models\Shop\Category;
use App\Services\Shop\CatalogQueryService;
use App\Support\Shop\CatalogPayload;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List active products in a category, including out-of-stock items, with price and availability.')]
#[IsReadOnly]
class GetCategoryProductsTool extends Tool
{
    public function handle(Request $request, CatalogQueryService $catalog): Response
    {
        $validated = $request->validate([
            'category_id' => ['required', 'integer', 'min:1'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:48'],
        ]);

        $category = Category::query()->find((int) $validated['category_id']);

        if (! $category) {
            return Response::error('Category not found.');
        }

        $products = $catalog->products(
            categoryId: (int) $category->id,
            perPage: (int) ($validated['limit'] ?? 24),
        );

        return Response::json([
            'category' => CatalogPayload::category($category),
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
            'category_id' => $schema->integer()->description('Category id.')->required(),
            'limit' => $schema->integer()->description('Maximum products to return, up to 48.'),
        ];
    }
}
