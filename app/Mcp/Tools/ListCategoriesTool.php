<?php

namespace App\Mcp\Tools;

use App\Services\Shop\CatalogQueryService;
use App\Support\Shop\CatalogPayload;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List store categories and their child categories with public URLs.')]
#[IsReadOnly]
class ListCategoriesTool extends Tool
{
    public function handle(Request $request, CatalogQueryService $catalog): Response
    {
        return Response::json([
            'categories' => $catalog->categories()->map(fn ($category) => CatalogPayload::category($category))->values(),
        ]);
    }
}
