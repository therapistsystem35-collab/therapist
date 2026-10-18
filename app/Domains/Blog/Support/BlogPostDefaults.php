<?php

declare(strict_types=1);

namespace App\Domains\Blog\Support;

use Illuminate\Support\Str;

final class BlogPostDefaults
{
    /** @param array<string,mixed> $data @return array<string,mixed> */
    public static function apply(array $data, ?int $recordId = null, bool $slugLocked = false): array
    {
        $data['locale'] = filled($data['locale'] ?? null) ? (string) $data['locale'] : 'en';
        $title = trim((string) ($data['title'] ?? ''));

        if (! $slugLocked && blank($data['slug'] ?? null) && $title !== '') {
            $data['slug'] = BlogSlug::unique(BlogSlug::fromTitle($title, $data['locale']), $recordId);
        }
        if (blank($data['excerpt'] ?? null)) {
            $data['excerpt'] = self::excerpt((string) ($data['body'] ?? ''));
        }
        if (blank($data['meta_title'] ?? null)) {
            $data['meta_title'] = $title;
        }
        if (blank($data['meta_description'] ?? null)) {
            $data['meta_description'] = (string) ($data['excerpt'] ?? '');
        }
        if (blank($data['featured_alt'] ?? null)) {
            $data['featured_alt'] = $title;
        }

        return $data;
    }

    public static function excerpt(string $markdown): string
    {
        $markdown = preg_replace('/```.*?```/su', ' ', $markdown) ?? $markdown;
        $markdown = preg_replace('/!\[[^]]*]\([^)]*\)/u', ' ', $markdown) ?? $markdown;
        $html = Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

        if (mb_strlen($text) <= 160) {
            return $text;
        }

        $cut = mb_substr($text, 0, 161);
        $boundary = mb_strrpos($cut, ' ');

        return rtrim(mb_substr($cut, 0, $boundary === false ? 160 : $boundary), " \t\n\r\0\x0B,;:-");
    }
}
