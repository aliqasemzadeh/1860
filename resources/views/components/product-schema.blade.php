@props(['product', 'price' => null, 'images' => []])

@php
    use App\Support\Seo\Seo;
    use App\Support\Seo\SeoSchema;

    $schema = SeoSchema::product(
        $product,
        $price,
        $images !== [] ? $images : [['file_path' => $product->file_path]],
        Seo::productSchemaDescription($product),
    );
@endphp

<script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
