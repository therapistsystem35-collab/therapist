<?php

declare(strict_types=1);

namespace App\Domains\Blog\Support;

use Illuminate\Support\Str;

/** The text a translation gets when the editor leaves a field empty: a slug from the title, an excerpt from the body… */
final class BlogPostDefaults
{
    /**
     * @param  array<string,mixed>  $text  one language's fields
     * @param  bool  $slugLocked  the language is already published under a slug, which is then never made up again
     * @return array<string,mixed>
     */
    public static function apply(array $text, string $locale, ?int $recordId = null, bool $slugLocked = false): array
    {
        $title = trim((string) ($text['title'] ?? ''));

        if (! $slugLocked && blank($text['slug'] ?? null) && $title !== '') {
            $text['slug'] = BlogSlug::unique(BlogSlug::fromTitle($title, $locale), $locale, $recordId);
        }
        if (blank($text['excerpt'] ?? null)) {
            $text['excerpt'] = self::excerpt((string) ($text['body'] ?? ''));
        }
        if (blank($text['meta_title'] ?? null)) {
            $text['meta_title'] = $title;
        }
        if (blank($text['meta_description'] ?? null)) {
            $text['meta_description'] = (string) ($text['excerpt'] ?? '');
        }

        return $text;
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
