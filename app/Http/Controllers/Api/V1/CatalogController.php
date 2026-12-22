<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Shop\CatalogQueryService;
use App\Support\Shop\CatalogPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function __construct(private readonly CatalogQueryService $catalog) {}

    public function products(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:48'],
        ]);

        $paginator = $this->catalog->products(
            query: $validated['q'] ?? null,
            categoryId: isset($validated['category']) ? (int) $validated['category'] : null,
            perPage: (int) ($validated['per_page'] ?? 24),
        );

        return response()->json([
            'data' => collect($paginator->items())->map(fn ($product) => CatalogPayload::product($product))->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function product(int $id): JsonResponse
    {
        $product = $this->catalog->product($id);

        if (! $product) {
            return response()->json(['error' => 'Product not found.'], 404);
        }

        return response()->json([
            'data' => CatalogPayload::product($product, detailed: true),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function categories(): JsonResponse
    {
        return response()->json([
            'data' => $this->catalog->categories()->map(fn ($category) => CatalogPayload::category($category))->values(),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
