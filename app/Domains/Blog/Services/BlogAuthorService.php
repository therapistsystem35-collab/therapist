<?php

declare(strict_types=1);

namespace App\Domains\Blog\Services;

use App\Domains\Blog\Models\BlogAuthor;
use App\Domains\Blog\Repositories\BlogAuthorRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Creates, updates and deletes blog authors; the slug comes from the name unless one is given, and must be free. */
final class BlogAuthorService
{
    public function __construct(
        private readonly BlogAuthorRepository $authors,
        private readonly BlogAuthorPhotoService $photos,
    ) {}

    /** @param array<string,mixed> $data */
    public function create(array $data, ?UploadedFile $photo): BlogAuthor
    {
        $attributes = $this->attributes($data, null);
        $attributes['uuid'] = (string) Str::uuid();

        return DB::transaction(function () use ($attributes, $photo): BlogAuthor {
            $author = BlogAuthor::query()->create($attributes);
            if ($photo !== null) {
                $author->forceFill(['photo_path' => $this->photos->store($author, $photo)])->save();
            }

            return $author;
        });
    }

    /** @param array<string,mixed> $data */
    public function update(BlogAuthor $author, array $data, ?UploadedFile $photo, bool $removePhoto): BlogAuthor
    {
        $attributes = $this->attributes($data, $author);

        return DB::transaction(function () use ($author, $attributes, $photo, $removePhoto): BlogAuthor {
            if ($photo !== null) {
                $attributes['photo_path'] = $this->photos->store($author, $photo);
            } elseif ($removePhoto && filled($author->photo_path)) {
                $this->photos->delete($author);
                $attributes['photo_path'] = null;
            }
            $author->fill($attributes);
            // A new photo has the same key: touch updated_at so the photo URL's version changes.
            $photo !== null ? $author->touch() : $author->save();

            return $author->refresh();
        });
    }

    public function setActive(BlogAuthor $author, bool $active): BlogAuthor
    {
        $author->forceFill(['is_active' => $active])->save();

        return $author;
    }

    /** An author credited on posts (trashed ones included) cannot be deleted; turn them off instead. */
    public function delete(BlogAuthor $author): void
    {
        $count = $author->posts()->withTrashed()->count();
        if ($count > 0) {
            throw ValidationException::withMessages(['author' => sprintf(
                'This author is credited on %d %s and cannot be deleted. Choose another author on those posts, or turn this author off.',
                $count,
                $count === 1 ? 'post' : 'posts',
            )]);
        }

        DB::transaction(function () use ($author): void {
            $author->deleteOrFail();
            DB::afterCommit(fn () => $this->photos->delete($author));
        });
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     */
    private function attributes(array $data, ?BlogAuthor $author): array
    {
        $name = trim((string) $data['name']);
        $slug = Str::slug(filled($data['slug'] ?? null) ? (string) $data['slug'] : $name);
        if ($slug === '') {
            throw ValidationException::withMessages(['slug' => 'Enter a slug made of letters, numbers and dashes.']);
        }
        if ($this->authors->slugTaken($slug, $author?->id !== null ? (int) $author->id : null)) {
            throw ValidationException::withMessages([filled($data['slug'] ?? null) ? 'slug' : 'name' => 'Another author already uses this slug.']);
        }

        $text = static fn (string $key): ?string => filled($data[$key] ?? null) ? trim((string) $data[$key]) : null;

        return [
            'name' => $name,
            'slug' => $slug,
            'job_title' => $text('job_title'),
            'credentials' => $text('credentials'),
            'bio_en' => $text('bio_en'),
            'bio_ar' => $text('bio_ar'),
            'bio_fr' => $text('bio_fr'),
            'linkedin_url' => $text('linkedin_url'),
            'is_active' => (bool) ($data['is_active'] ?? $author->is_active ?? true),
        ];
    }
}
