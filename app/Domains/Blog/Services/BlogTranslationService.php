<?php

declare(strict_types=1);

namespace App\Domains\Blog\Services;

use App\Domains\Blog\Models\BlogPost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Links an English post and an Arabic post through a shared translation_group_id. */
final class BlogTranslationService
{
    public static function otherLocale(string $locale): string
    {
        return $locale === 'ar' ? 'en' : 'ar';
    }

    /**
     * Posts in the OTHER locale that are alone in their translation group.
     *
     * @return Builder<BlogPost>
     */
    public function candidates(string $locale, ?BlogPost $except = null): Builder
    {
        $other = self::otherLocale($locale);

        return BlogPost::query()
            ->where('locale', $other)
            ->whereNotIn('translation_group_id', function ($query) use ($other): void {
                $query->select('translation_group_id')->from('blog_posts')
                    ->where('locale', '<>', $other);
            })
            ->when($except !== null, fn (Builder $query) => $query->whereKeyNot($except->getKey()))
            ->orderBy('title');
    }

    /** The group a post should join when the editor picks "Translation of"; a new group otherwise. */
    public function groupFor(?int $translationOfPostId, string $locale): string
    {
        if ($translationOfPostId !== null) {
            $source = $this->candidates($locale)->whereKey($translationOfPostId)->first();
            if ($source !== null) {
                return $source->translation_group_id;
            }
        }

        return (string) Str::uuid();
    }

    /** The other-language post that shares this post's group, if any. */
    public function counterpart(BlogPost $post): ?BlogPost
    {
        return BlogPost::query()
            ->where('translation_group_id', $post->translation_group_id)
            ->whereKeyNot($post->getKey())
            ->first();
    }
}
