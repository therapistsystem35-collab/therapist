@props(['posts', 'canonical', 'title', 'description'])
@php
    $schema = [
        '@context' => 'https://schema.org', '@type' => 'CollectionPage',
        'name' => $title, 'description' => $description, 'url' => $canonical,
        'inLanguage' => $locale ?? app()->getLocale(),
        'mainEntity' => [
            '@type' => 'ItemList', 'numberOfItems' => $posts->count(),
            'itemListElement' => $posts->values()->map(fn ($post, $index) => [
                '@type' => 'ListItem', 'position' => $index + 1,
                'url' => route('blog.show', ['locale' => $post->locale, 'slug' => $post->slug]),
                'name' => $post->title,
            ])->all(),
        ],
    ];
@endphp
<x-blog-json-ld :data="$schema" />
