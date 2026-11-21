<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Analytics;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /api/admin/analytics/sections/{section}: the section view of AdminAnalyticsService, with every
 * nested `profile_id` replaced by an encrypted `therapist_id`.
 */
final class AnalyticsSectionResource extends JsonResource
{
    /** Tracking-start days the services send as `Y-m-d`; the page shows them as text. */
    private const array DATE_KEYS = ['tracking_started_on', 'delivery_started_on'];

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
            } elseif (in_array($key, self::DATE_KEYS, true) && is_string($item) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $item) === 1) {
                $value[$key] = CarbonImmutable::parse($item)->format(DisplayDate::FORMAT);
            }
        }

        return $value;
    }
}
