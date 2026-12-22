<?php

namespace App\Http\Middleware;

use App\Services\Shop\MarkdownPageService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ServeMarkdownForAgents
{
    public function __construct(private readonly MarkdownPageService $markdown) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->wantsMarkdown($request) || ! $response->isSuccessful()) {
            return $response;
        }

        $body = $this->markdown->forRequest($request);

        if ($body === null) {
            return $response;
        }

        return response($body, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Cache-Control' => 'public, max-age=300',
            'Vary' => 'Accept',
        ]);
    }

    protected function wantsMarkdown(Request $request): bool
    {
        if ($request->query('format') === 'md') {
            return true;
        }

        $accept = strtolower((string) $request->header('Accept', ''));

        return str_contains($accept, 'text/markdown');
    }
}
