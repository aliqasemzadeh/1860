<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\GetCategoryProductsTool;
use App\Mcp\Tools\GetProductTool;
use App\Mcp\Tools\GetStoreInfoTool;
use App\Mcp\Tools\ListCategoriesTool;
use App\Mcp\Tools\ListPostsTool;
use App\Mcp\Tools\SearchProductsTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('1860 Catalog')]
#[Version('1.0.0')]
#[Instructions('Read-only catalog for the 1860 store. Search products, read prices and stock, list categories, store contact info, and published articles. Cart, checkout, accounts, and admin actions are not available.')]
class CatalogServer extends Server
{
    protected array $tools = [
        SearchProductsTool::class,
        GetProductTool::class,
        ListCategoriesTool::class,
        GetCategoryProductsTool::class,
        GetStoreInfoTool::class,
        ListPostsTool::class,
    ];
}
