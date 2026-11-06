<?php

declare(strict_types=1);

namespace App\Domains\Blog\Support;

use App\Domains\Blog\Models\BlogPost;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns the validated admin post form (`data.*`, category id already decoded) into the attributes
 * BlogPostData reads: locale, author, ids and the BlogPostDefaults fallbacks.
 */
final class BlogPostFormInput
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data, ?BlogPost $record, int $actorId, bool $arabicEnabled, bool $hasNewFeaturedImage): array
    {
        if ($record === null || ! $arabicEnabled) {
            $data['locale'] = $record instanceof BlogPost && ! $arabicEnabled ? $record->locale : (string) ($data['locale'] ?? 'en');
        }
        $data['author_id'] = $record instanceof BlogPost ? $record->author_id : $actorId;
        $data['uuid'] = filled($data['uuid'] ?? null) ? (string) $data['uuid'] : (string) ($record->uuid ?? Str::uuid());
        $data['translation_group_id'] = filled($data['translation_group_id'] ?? null)
            ? (string) $data['translation_group_id']
            : (string) ($record->translation_group_id ?? Str::uuid());
        $data = BlogPostDefaults::apply($data, $record?->getKey(), $record?->published_at !== null);
        $data['slug'] = (string) ($data['slug'] ?? '');
        $data['excerpt'] = (string) ($data['excerpt'] ?? '');
        $data['summary'] = (string) ($data['summary'] ?? '');
        $data['robots'] = ! empty($data['hide_from_search']) ? 'noindex,follow' : 'index,follow';

        if ($hasNewFeaturedImage && trim((string) ($data['featured_alt'] ?? '')) === '') {
            throw ValidationException::withMessages(['data.featured_alt' => 'Add alt text for the featured image.']);
        }

        return $data;
    }
}
