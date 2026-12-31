<?php

declare(strict_types=1);

namespace App\Domains\Blog\Support;

use App\Domains\Blog\Models\BlogPost;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns the validated admin post form (`data.*`, category id already decoded) into the attributes
 * BlogPostData reads: author, ids, the languages the post is written in and the BlogPostDefaults fallbacks.
 *
 * A language counts once its title or body is filled, and then needs both; one left blank is not saved (an existing
 * one is removed). At least one language must be written.
 */
final class BlogPostFormInput
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data, ?BlogPost $record, int $actorId, bool $hasNewFeaturedImage): array
    {
        $data['author_id'] = $record instanceof BlogPost ? $record->author_id : $actorId;
        $data['uuid'] = filled($data['uuid'] ?? null) ? (string) $data['uuid'] : (string) ($record->uuid ?? Str::uuid());
        $data['robots'] = ! empty($data['hide_from_search']) ? 'noindex,follow' : 'index,follow';
        $data['translations'] = self::translations((array) ($data['translations'] ?? []), $record);

        if (blank($data['featured_alt'] ?? null)) {
            $first = reset($data['translations']);
            $data['featured_alt'] = is_array($first) ? (string) $first['title'] : '';
        }
        if ($hasNewFeaturedImage && trim((string) $data['featured_alt']) === '') {
            throw ValidationException::withMessages(['data.featured_alt' => 'Add alt text for the featured image.']);
        }

        return $data;
    }

    /**
     * The written languages with their defaults, in BlogLocale::CONTENT order (English first, so the cover's alt
     * text defaults to the English title).
     *
     * @param  array<array-key, mixed>  $input
     * @return array<string, array<string, mixed>>
     */
    private static function translations(array $input, ?BlogPost $record): array
    {
        $errors = [];
        $written = [];
        $publishedLanguages = $record?->published_at !== null ? $record->languages() : [];

        foreach (BlogLocale::CONTENT as $locale) {
            $text = $input[$locale] ?? null;
            if (! is_array($text)) {
                continue;
            }
            $title = trim((string) ($text['title'] ?? ''));
            $body = trim((string) ($text['body'] ?? ''));
            if ($title === '' && $body === '') {
                continue;
            }
            if ($title === '') {
                $errors["data.translations.{$locale}.title"] = 'Add the title in this language, or clear its body.';
            }
            if ($body === '') {
                $errors["data.translations.{$locale}.body"] = 'Add the body in this language, or clear its title.';
            }

            $text = BlogPostDefaults::apply($text, $locale, $record?->getKey(), in_array($locale, $publishedLanguages, true));
            $text['slug'] = (string) ($text['slug'] ?? '');
            $text['excerpt'] = (string) ($text['excerpt'] ?? '');
            $text['tldr'] = (string) ($text['tldr'] ?? '');
            $written[$locale] = $text;
        }

        if ($written === [] && $errors === []) {
            $errors['data.translations'] = 'Write the title and body in at least one language.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $written;
    }
}
