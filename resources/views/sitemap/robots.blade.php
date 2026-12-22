# Content-Signal declares search, AI input, and training preferences.
User-agent: *
Content-Signal: search=yes, ai-input=yes, ai-train=yes
Allow: /
@foreach (config('seo.robots.disallow', []) as $path)
Disallow: {{ $path }}
@endforeach

Sitemap: {{ route('sitemap') }}
Llms-txt: {{ $llms }}
