<?php

namespace App\Http\Controllers;

use App\Services\Shop\LlmsTxtService;
use App\Support\Seo\Seo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class AgentDiscoveryController extends Controller
{
    public function llms(LlmsTxtService $llms): Response
    {
        return response($llms->render(), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function catalog(): JsonResponse
    {
        $siteName = Seo::siteName();

        return response()->json([
            'name' => $siteName,
            'url' => route('home'),
            'description' => Seo::home()->description,
            'resources' => [
                [
                    'type' => 'llms.txt',
                    'url' => url('/llms.txt'),
                ],
                [
                    'type' => 'openapi',
                    'url' => url('/openapi.json'),
                ],
                [
                    'type' => 'mcp',
                    'url' => url('/mcp'),
                    'transport' => 'streamable-http',
                ],
                [
                    'type' => 'sitemap',
                    'url' => route('sitemap'),
                ],
                [
                    'type' => 'catalog-api',
                    'url' => url('/api/v1/products'),
                ],
            ],
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ->header('Cache-Control', 'public, max-age=3600');
    }

    public function openapi(): JsonResponse
    {
        $base = rtrim((string) config('app.url'), '/');

        return response()->json([
            'openapi' => '3.1.0',
            'info' => [
                'title' => Seo::siteName().' Catalog API',
                'version' => '1.0.0',
                'description' => 'Read-only public catalog for products, categories, and availability.',
            ],
            'servers' => [
                ['url' => $base],
            ],
            'paths' => [
                '/api/v1/products' => [
                    'get' => [
                        'operationId' => 'listProducts',
                        'summary' => 'Search and list active products',
                        'parameters' => [
                            ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string']],
                            ['name' => 'category', 'in' => 'query', 'schema' => ['type' => 'integer']],
                            ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer']],
                            ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer', 'maximum' => 48]],
                        ],
                        'responses' => [
                            '200' => ['description' => 'Paginated product list'],
                        ],
                    ],
                ],
                '/api/v1/products/{id}' => [
                    'get' => [
                        'operationId' => 'getProduct',
                        'summary' => 'Get a product with price, stock, and specs',
                        'parameters' => [
                            ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                        ],
                        'responses' => [
                            '200' => ['description' => 'Product detail'],
                            '404' => ['description' => 'Product not found'],
                        ],
                    ],
                ],
                '/api/v1/categories' => [
                    'get' => [
                        'operationId' => 'listCategories',
                        'summary' => 'List root categories and children',
                        'responses' => [
                            '200' => ['description' => 'Category tree'],
                        ],
                    ],
                ],
            ],
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ->header('Cache-Control', 'public, max-age=3600');
    }
}
