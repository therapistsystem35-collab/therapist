<?php

declare(strict_types=1);

namespace App\Domains\Blog\Support;

use App\Domains\Blog\Models\BlogCategory;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

final class BlogArticleImporter
{
    public const int MAX_BYTES = 204800;

    /** @return array{values:array<string,mixed>,filled:list<string>} */
    public function parse(string $input): array
    {
        if (strlen($input) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('The article is larger than 200 KB. Shorten it and try again.');
        }
        if (! preg_match('/\A---[ \t]*\R(.*?)\R---[ \t]*(?:\R|\z)(.*)\z/s', $input, $parts)) {
            throw new \InvalidArgumentException('Add YAML front matter between opening and closing --- lines.');
        }

        try {
            $front = Yaml::parse($parts[1], Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
        } catch (ParseException $exception) {
            throw new \InvalidArgumentException('The YAML front matter is malformed: '.$exception->getMessage(), previous: $exception);
        }
        if ($front !== null && ! is_array($front)) {
            throw new \InvalidArgumentException('The YAML front matter must be a mapping of field names to values.');
        }
        $front ??= [];

        $values = [];
        $map = [
            'title' => 'title', 'slug' => 'slug', 'language' => 'locale', 'excerpt' => 'excerpt',
            // `summary` is the older front-matter name of the TL;DR and still imports.
            'summary' => 'tldr', 'tldr' => 'tldr', 'meta_title' => 'meta_title', 'meta_description' => 'meta_description',
            'reviewer_name' => 'reviewer_name', 'reviewer_credentials' => 'reviewer_credentials',
            'reviewed_at' => 'reviewed_at', 'canonical_url' => 'canonical_url', 'primary_keyword' => 'primary_keyword',
        ];
        if (! config('blog.arabic_enabled')) {
            unset($map['language']);
        }
        foreach ($map as $source => $target) {
            if (array_key_exists($source, $front) && $front[$source] !== null && ! is_scalar($front[$source])) {
                throw new \InvalidArgumentException("{$source} must be plain text.");
            }
            if (array_key_exists($source, $front) && filled($front[$source])) {
                $values[$target] = trim((string) $front[$source]);
            }
        }

        // YAML reads an unquoted 2026-12-01 as a Unix timestamp.
        if (isset($values['reviewed_at']) && ctype_digit($values['reviewed_at'])) {
            $values['reviewed_at'] = gmdate('Y-m-d', (int) $values['reviewed_at']);
        }

        if (isset($values['locale']) && ! in_array($values['locale'], ['en', 'ar'], true)) {
            throw new \InvalidArgumentException('Language must be en or ar.');
        }

        if (filled($front['category'] ?? null)) {
            if (! is_scalar($front['category'])) {
                throw new \InvalidArgumentException('Category must be a slug or English name.');
            }
            $category = BlogCategory::query()
                ->where('slug', trim((string) $front['category']))
                ->orWhereRaw('LOWER(name_en) = ?', [mb_strtolower(trim((string) $front['category']))])
                ->first();
            if ($category === null) {
                throw new \InvalidArgumentException('Unknown category: '.trim((string) $front['category']).'.');
            }
            $values['blog_category_id'] = $category->getKey();
        }

        if (array_key_exists('faqs', $front) && $front['faqs'] !== null) {
            if (! is_array($front['faqs']) || ! array_is_list($front['faqs'])) {
                throw new \InvalidArgumentException('FAQs must be a list of {q, a} items.');
            }
            $values['faqs'] = array_map(function (mixed $faq): array {
                if (! is_array($faq) || ! is_scalar($faq['q'] ?? null) || ! is_scalar($faq['a'] ?? null)) {
                    throw new \InvalidArgumentException('Each FAQ must contain plain-text q and a values.');
                }

                return ['question' => trim((string) $faq['q']), 'answer' => trim((string) $faq['a'])];
            }, $front['faqs']);
        }

        if (trim($parts[2]) !== '') {
            $values['body'] = trim($parts[2]);
        }

        return ['values' => $values, 'filled' => array_keys($values)];
    }
}
