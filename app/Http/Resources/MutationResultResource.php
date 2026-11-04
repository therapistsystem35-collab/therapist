<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Core\Support\EncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The answer of a write endpoint that returns no record: `{data: {id}}` (201),
 * `{data: {updated: true}}` or `{data: {deleted: true}}`.
 */
final class MutationResultResource extends JsonResource
{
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
