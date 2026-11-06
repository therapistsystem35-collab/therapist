<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Analytics;

use App\Core\Support\EncryptedId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /api/admin/analytics/sections/{section}: the section view of AdminAnalyticsService, with every
 * nested `profile_id` replaced by an encrypted `therapist_id`.
 */
final class AnalyticsSectionResource extends JsonResource
{
    /**
     * @return array<mixed>
     */
    public function toArray(Request $request): array
    {
        $view = self::present($this->resource);

        return is_array($view) ? $view : [];
    }

    private static function present(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (isset($value['profile_id']) && is_numeric($value['profile_id'])) {
            $value['therapist_id'] = EncryptedId::encode((int) $value['profile_id']);
            unset($value['profile_id']);
        }

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::present($item);
            }
        }

        return $value;
    }
}
