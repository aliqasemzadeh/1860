<?php

use App\Mcp\Servers\CatalogServer;
use App\Mcp\Tools\GetProductTool;
use App\Mcp\Tools\SearchProductsTool;
use App\Models\Content\Post;
use App\Models\Shop\Brand;
use App\Models\Shop\Category;
use App\Models\Shop\Product;
use App\Models\Shop\ProductPrice;
use App\Models\Shop\Unit;
use App\Services\Shop\SitemapService;

function createAgentProduct(array $attributes = []): Product
{
    $suffix = uniqid();
    $category = Category::create([
        'name' => 'Agent category '.$suffix,
        'slug' => 'agent-category-'.$suffix,
        'slug_fa' => 'agent-category-fa-'.$suffix,
        'main_category_id' => 0,
    ]);
    $brand = Brand::create([
        'name' => 'Agent brand '.$suffix,
        'slug' => 'agent-brand-'.$suffix,
        'slug_fa' => 'agent-brand-fa-'.$suffix,
    ]);
    $unit = Unit::create(['name' => 'Unit '.$suffix]);

    $product = Product::create(array_merge([
        'name' => 'Agent product '.$suffix,
        'slug' => 'agent-product-'.$suffix,
        'slug_fa' => 'agent-product-fa-'.$suffix,
        'file_path' => 'products/agent.jpg',
        'file_name' => 'agent.jpg',
        'description' => 'Agent catalog product description',
        'category_id' => $category->id,
        'brand_id' => $brand->id,
        'unit_id' => $unit->id,
        'is_active' => true,
    ], $attributes));

    ProductPrice::create([
        'product_id' => $product->id,
        'price' => 1250000,
        'quantity' => 0,
        'is_default' => 1,
    ]);

    return $product->fresh(['category', 'brand']);
}

test('robots.txt exposes sitemap llms and content signals', function () {
    $this->get('/robots.txt')
        ->assertOk()
        ->assertSee('Content-Signal: search=yes, ai-input=yes, ai-train=yes', false)
        ->assertSee('Sitemap:', false)
        ->assertSee('Llms-txt:', false)
        ->assertSee('Disallow: /search', false);
});

test('llms.txt lists the store catalog endpoints', function () {
    $this->get('/llms.txt')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('#', false)
        ->assertSee('/sitemap.xml', false)
        ->assertSee('/mcp', false)
        ->assertSee('/openapi.json', false);
});

test('ai catalog and openapi documents are published', function () {
    $this->get('/.well-known/ai-catalog.json')
        ->assertOk()
        ->assertJsonPath('resources.2.type', 'mcp');

    $this->get('/openapi.json')
        ->assertOk()
        ->assertJsonPath('openapi', '3.1.0')
        ->assertJsonPath('paths./api/v1/products.get.operationId', 'listProducts');
});

test('home page includes search action schema and discovery links', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('rel="describedby"', false)
        ->assertSee('/llms.txt', false)
        ->assertSee('"@type":"SearchAction"', false)
        ->assertSee('name="q"', false)
        ->assertSee('<h1', false);
});

test('out of stock products remain visible on category pages', function () {
    $product = createAgentProduct();

    $this->get($product->category->url)
        ->assertOk()
        ->assertSee($product->name)
        ->assertSee('<h1', false)
        ->assertSee(__('general.out_of_stock'));
});

test('product markdown mirror includes price stock and canonical url', function () {
    $product = createAgentProduct([
        'name' => 'Markdown Monitor',
    ]);

    $this->get($product->url.'?format=md')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
        ->assertSee('# Markdown Monitor', false)
        ->assertSee($product->url, false)
        ->assertSee(__('general.out_of_stock'));
});

test('search page accepts a get query form', function () {
    $product = createAgentProduct([
        'name' => 'Searchable Agent Keyboard',
    ]);

    $this->get('/search?q=Searchable')
        ->assertOk()
        ->assertSee('Searchable Agent Keyboard')
        ->assertSee('method="get"', false);
});

test('published post page includes article schema', function () {
    $post = Post::create([
        'title' => 'Agent Article',
        'slug' => 'agent-article',
        'summary' => 'Summary for agents',
        'content' => '<p>Body text for agents.</p>',
        'status' => 'published',
        'published_at' => now()->subDay(),
    ]);

    $this->get($post->url)
        ->assertOk()
        ->assertSee('"@type":"Article"', false)
        ->assertSee('Agent Article');
});

test('catalog api returns products and categories', function () {
    $product = createAgentProduct([
        'name' => 'API Agent Mouse',
    ]);

    $this->getJson('/api/v1/products?q=API Agent')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'API Agent Mouse')
        ->assertJsonPath('data.0.available', false);

    $this->getJson('/api/v1/products/'.$product->id)
        ->assertOk()
        ->assertJsonPath('data.id', $product->id)
        ->assertJsonPath('data.price_toman', 1250000);

    $this->getJson('/api/v1/categories')
        ->assertOk()
        ->assertJsonFragment(['name' => $product->category->name]);
});

test('sitemap includes category urls used by agents', function () {
    $product = createAgentProduct();

    expect(collect(app(SitemapService::class)->refresh())->pluck('loc'))
        ->toContain($product->category->url)
        ->toContain($product->url);
});

test('mcp catalog tools can search and read a product', function () {
    $product = createAgentProduct([
        'name' => 'MCP Agent Headset',
    ]);

    CatalogServer::tool(SearchProductsTool::class, [
        'query' => 'MCP Agent Headset',
    ])
        ->assertOk()
        ->assertSee('MCP Agent Headset');

    CatalogServer::tool(GetProductTool::class, [
        'id' => $product->id,
    ])
        ->assertOk()
        ->assertSee('MCP Agent Headset')
        ->assertSee((string) $product->id);
});

test('mcp http endpoint initializes the catalog server', function () {
    $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2025-03-26',
            'capabilities' => (object) [],
            'clientInfo' => [
                'name' => 'agent-readiness-test',
                'version' => '1.0.0',
            ],
        ],
    ], [
        'Accept' => 'application/json, text/event-stream',
    ])
        ->assertOk()
        ->assertSee('1860 Catalog', false);
});
