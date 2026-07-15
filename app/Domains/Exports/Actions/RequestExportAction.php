<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Domains\Exports\DTO\RequestExportData;
use App\Domains\Exports\Enums\GeneratedExportStatus;
use App\Domains\Exports\Jobs\ProcessExportJob;
use App\Domains\Exports\Models\GeneratedExport;
use App\Domains\Exports\Support\ExportPayloadHasher;
use Illuminate\Support\Str;

final class RequestExportAction
{
    private const int DEDUPE_READY_MINUTES = 5;

    public function execute(RequestExportData $data): GeneratedExport
    {
        $payloadHash = ExportPayloadHasher::hash($data->payload);

        $existing = GeneratedExport::query()
            ->where('user_id', $data->userId)
            ->where('kind', $data->kind->value)
            ->whereIn('status', [
                GeneratedExportStatus::Pending->value,
                GeneratedExportStatus::Ready->value,
            ])
            ->orderByDesc('id')
            ->get()
            ->first(function (GeneratedExport $export) use ($payloadHash): bool {
                if (ExportPayloadHasher::hash($export->payload ?? []) !== $payloadHash) {
                    return false;
                }

                if ($export->status === GeneratedExportStatus::Pending->value) {
                    return true;
                }

                return $export->created_at !== null
                    && $export->created_at->gte(now()->subMinutes(self::DEDUPE_READY_MINUTES));
            });

        if ($existing instanceof GeneratedExport) {
            if ($existing->status === GeneratedExportStatus::Pending->value) {
                return $existing;
            }

            return $existing;
        }

        $export = GeneratedExport::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $data->userId,
            'kind' => $data->kind->value,
            'status' => GeneratedExportStatus::Pending->value,
            'payload' => $data->payload,
        ]);

        ProcessExportJob::dispatch($export->id);

        return $export;
    }
}
