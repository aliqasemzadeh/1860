<?php

namespace App\Ai\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Attributes\Provider;
use Laravel\Ai\Attributes\Temperature;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;
use Stringable;

#[Provider('gap')]
#[MaxTokens(768)]
#[Temperature(0.4)]
#[Timeout(60)]
class CatalogProductSeo implements Agent, HasStructuredOutput
{
    use Promptable;

    /**
     * Get the instructions that the agent should follow.
     */
    public function instructions(): Stringable|string
    {
        return <<<'PROMPT'
You are an expert Persian e-commerce SEO specialist for Iranian Google search (fa-IR).

Return SERP-ready meta fields and SEO tags for a product page.

meta_title rules:
- Persian, buyer-intent, natural language.
- Prefer patterns like «خرید {محصول}» or «{محصول} قیمت و خرید».
- Include brand/model when useful, avoid stuffing.
- Target about 45–60 characters. Never exceed 70 characters.
- Do not append the shop name; the site appends it separately.
- No quotes, no emoji, no markdown.

meta_description rules:
- Persian, one or two short sentences.
- Mention product + one benefit + trust/CTA (قیمت روز، گارانتی، ارسال).
- Target about 120–160 characters. Never exceed 170 characters.
- No keyword stuffing. Do not invent specs/warranty claims not present in the input.
- No quotes, no emoji, no markdown, no HTML.

tags rules:
- Return 6–10 short Persian search-oriented tags.
- Mix brand, model, category, use-case, and key feature queries people actually search.
- Prefer natural phrases like «پرینتر چندکاره جی پلاس» over single generic words.
- No duplicate tags. No hashtags. No English-only tags unless the model code itself (e.g. GP-G323N).
- Do not invent unrelated categories.

Be concise and fast. Output structured fields only.
PROMPT;
    }

    /**
     * Get the agent's structured output schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'meta_title' => $schema->string()->required(),
            'meta_description' => $schema->string()->required(),
            'tags' => $schema->array()->items($schema->string())->required(),
        ];
    }
}
