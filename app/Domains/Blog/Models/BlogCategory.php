<?php

declare(strict_types=1);

namespace App\Domains\Blog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $slug
 * @property string $name_en
 * @property null|string $name_ar
 * @property null|string $name_fr
 * @property null|string $description_en
 * @property null|string $description_ar
 * @property null|string $description_fr
 * @property null|string $meta_title
 * @property null|string $meta_description
 * @property bool $is_active
 * @property int $sort_order
 */
final class BlogCategory extends Model
{
    protected $fillable = [
        'slug', 'name_en', 'name_ar', 'name_fr', 'description_en', 'description_ar', 'description_fr', 'meta_title', 'meta_description', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    /** The category's name in $locale; an Arabic or French name left empty reads the English one. */
    public function name(string $locale): string
    {
        $name = in_array($locale, ['ar', 'fr'], true) ? $this->getAttribute('name_'.$locale) : null;

        return (string) (filled($name) ? $name : $this->name_en);
    }

    /**
     * The category's description written in $locale, or null: the page then shows the blog's own description in its
     * language rather than another language's text.
     */
    public function description(string $locale): ?string
    {
        $description = in_array($locale, ['en', 'ar', 'fr'], true) ? $this->getAttribute('description_'.$locale) : null;

        return filled($description) ? (string) $description : null;
    }

    /** @return HasMany<BlogPost, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(BlogPost::class);
    }
}
