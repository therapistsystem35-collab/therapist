<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Blog;

use App\Core\Support\EncryptedId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A parsed Markdown article (BlogArticleImporter::parse): the form `values` it fills and the `filled` field names.
 */
final class BlogArticleImportResource extends JsonResource
{
    /**
     * @param  array<string, mixed>  $result  BlogArticleImporter::parse()
     */
    public function __construct(array $result)
    {
        parent::__construct($result);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $result */
        $result = $this->resource;

        if (isset($result['values']['blog_category_id'])) {
            $result['values']['blog_category_id'] = EncryptedId::encode((int) $result['values']['blog_category_id']);
        }

        return $result;
    }
}
