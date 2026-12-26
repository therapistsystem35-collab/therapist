<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Core\Support\EncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The answer of a write endpoint that returns no record: `{data: {id}}` (201),
 * `{data: {updated: true}}`, `{data: {deleted: true}}`, or an endpoint's own flags (`of`).
 */
final class MutationResultResource extends JsonResource
{
    /**
     * @param  array<string, bool|int|string|null>  $fields  Scalars only, e.g. `['queued' => true]`
     */
    public static function of(array $fields, int $status = 200): JsonResponse
    {
        return (new self($fields))->response()->setStatusCode($status);
    }

    public static function created(int $id): JsonResponse
    {
        return (new self(['id' => EncryptedId::encode($id)]))->response()->setStatusCode(201);
    }

    public static function updated(): JsonResponse
    {
        return (new self(['updated' => true]))->response();
    }

    public static function deleted(): JsonResponse
    {
        return (new self(['deleted' => true]))->response();
    }
}
