<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\System;

use App\Core\Support\ByteFormatter;
use App\Core\Support\EncryptedId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The admin storage page: the system totals and one page of therapists with their usage.
 */
final class StorageOverviewResource extends JsonResource
{
    /**
     * @param  array<string, mixed>  $stats  StorageService::getSystemStats()
     * @param  Collection<int, object>  $therapists  StorageService::pageTherapistsWithUsage() rows
     */
    public function __construct(
        private readonly array $stats,
        private readonly Collection $therapists,
    ) {
        parent::__construct($therapists);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'total_used_label' => ByteFormatter::compact((int) $this->stats['total_used_bytes']),
            'total_therapists' => (int) $this->stats['total_therapists'],
            'near_limit_count' => (int) $this->stats['near_limit_count'],
            'at_limit_count' => (int) $this->stats['at_limit_count'],
            'therapists' => $this->therapists
                ->map(fn (object $therapist): array => $this->therapistRow($therapist))
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function therapistRow(object $therapist): array
    {
        $usedPercent = (float) ($therapist->used_percent ?? 0);
        $name = (string) $therapist->full_name;
        $quotaMb = (int) $therapist->max_storage;

        return [
            'id' => EncryptedId::encode((int) $therapist->id),
            'name' => $name,
            'initial' => $name === '' ? '' : mb_strtoupper(mb_substr($name, 0, 1)),
            'email' => filled($therapist->email) ? (string) $therapist->email : null,
            'file_count' => (int) $therapist->file_count,
            'used_label' => ByteFormatter::compact((int) $therapist->storage_used_bytes),
            'quota_label' => $quotaMb >= 1024 ? round($quotaMb / 1024, 1).' GB' : $quotaMb.' MB',
            'used_percent' => $usedPercent,
            'used_percent_label' => (string) ($therapist->used_percent ?? '0'),
            'status' => $usedPercent >= 95 ? 'full' : ($usedPercent >= 80 ? 'warning' : 'normal'),
        ];
    }
}
