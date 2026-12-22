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

#[Description('Get one active product by id, including price in Toman, availability, description, and technical specifications.')]
#[IsReadOnly]
class GetProductTool extends Tool
{
    public function handle(Request $request, CatalogQueryService $catalog): Response
    {
        $validated = $request->validate([
            'id' => ['required', 'integer', 'min:1'],
        ]);

        $product = $catalog->product((int) $validated['id']);

        if (! $product) {
            return Response::error('Product not found.');
        }

        return Response::json(CatalogPayload::product($product, detailed: true));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Product id.')->required(),
        ];
    }
}
