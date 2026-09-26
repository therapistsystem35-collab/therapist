<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/storage.css') }}?v={{ @filemtime(public_path('css/filament/Admin/Pages/storage.css')) }}" rel="stylesheet">
    @endpush

    <style>
        .strg-bar-track {
            width: 100%; height: 8px; background: #e5e7eb;
            border-radius: 99px; overflow: hidden; margin-top: 6px;
        }
        .strg-bar-fill { height: 100%; border-radius: 99px; transition: width 0.3s ease; }
        .strg-bar-fill.normal  { background: #1a7abf; }
        .strg-bar-fill.warning { background: #d97706; }
        .strg-bar-fill.full    { background: #dc2626; }

        .strg-badge {
            display: inline-block; padding: 2px 10px; border-radius: 99px;
            font-size: 11px; font-weight: 600; letter-spacing: 0.04em;
            text-transform: uppercase;
        }
        .strg-badge.normal  { background: #f0fdf4; color: #16a34a; }
        .strg-badge.warning { background: #fffbeb; color: #d97706; }
        .strg-badge.full    { background: #fef2f2; color: #dc2626; }

        .dark .strg-bar-track { background: rgba(148, 163, 184, 0.2); }
        .dark .strg-badge.normal  { background: rgba(22, 163, 74, 0.15); color: #4ade80; }
        .dark .strg-badge.warning { background: rgba(217, 119, 6, 0.15); color: #fbbf24; }
        .dark .strg-badge.full    { background: rgba(220, 38, 38, 0.15); color: #f87171; }

        .strg-quota-input {
            width: 100%; padding: 8px 12px; border: 1px solid #d1d5db;
            border-radius: 8px; font-size: 14px; outline: none; box-sizing: border-box;
        }
        .strg-quota-input:focus {
            border-color: #1a7abf; box-shadow: 0 0 0 3px rgba(26,122,191,0.12);
        }

        @media (max-width: 1024px) {
            .strg-col-quota { display: none; }
        }
        @media (max-width: 640px) {
            .strg-table-wrap { display: none; }
            .strg-cards-wrap { display: block; }
            .strg-stat-grid  { grid-template-columns: repeat(2, 1fr); }
        }
        @media (min-width: 641px) {
            .strg-cards-wrap { display: none; }
        }
    </style>

    @php
        $formatBytes = static function (int $bytes): string {
            if ($bytes <= 0) {
                return '0 B';
            }

            if ($bytes >= 1024 * 1024 * 1024) {
                return number_format($bytes / (1024 * 1024 * 1024), 1) . ' GB';
            }

            if ($bytes >= 1024 * 1024) {
                return number_format($bytes / (1024 * 1024), 1) . ' MB';
            }

            return number_format(max(1, (int) round($bytes / 1024)), 0) . ' KB';
        };

        $formatQuotaMb = static function (int $mb): string {
            if ($mb >= 1024) {
                return round($mb / 1024, 1) . ' GB';
            }

            return $mb . ' MB';
        };

        $totalUsedLabel = $formatBytes((int) $systemStats['total_used_bytes']);
    @endphp

    <div class="storage-page">
        <x-ui.admin-page-header
            title="Storage"
            subtitle="Monitor file storage usage across all therapists."
        />

    <div class="strg-stat-grid grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4 mb-7">

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500 mb-2">
                TOTAL USED
            </p>
            <p class="text-2xl font-bold tracking-tight text-gray-900 dark:text-white mb-1">
                {{ $totalUsedLabel }}
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                Across {{ $systemStats['total_therapists'] }} therapists
            </p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500 mb-2">
                NEAR LIMIT
            </p>
            <p class="text-2xl font-bold tracking-tight text-amber-600 dark:text-amber-500 mb-1">
                {{ $systemStats['near_limit_count'] }}
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400">Utilization above 80%</p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500 mb-2">
                AT LIMIT
            </p>
            <p class="text-2xl font-bold tracking-tight text-red-600 dark:text-red-500 mb-1">
                {{ $systemStats['at_limit_count'] }}
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400">Utilization above 95%</p>
        </div>
    </div>

    <div class="strg-filters" role="search" aria-label="Storage filters">
        <div class="strg-filters__field strg-filters__field--search">
            <label class="strg-filters__label" for="storage-search">Search</label>
            <input
                id="storage-search"
                type="search"
                class="strg-filters__input"
                wire:model.live.debounce.300ms="search"
                placeholder="Search by name, email, phone..."
                autocomplete="off"
            />
        </div>

        <div class="strg-filters__field strg-filters__field--actions">
            <span class="strg-filters__label strg-filters__label--spacer" aria-hidden="true">&nbsp;</span>
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                wire:click="clearFilters"
            >
                <span class="pcd-btn__label">Clear filters</span>
            </button>
        </div>
    </div>

    <div class="strg-table-wrap rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900 overflow-hidden shadow-sm">

        @if($therapists->isEmpty())
            <div class="py-12 text-center text-gray-400 dark:text-gray-500">
                <p class="text-sm font-medium text-gray-900 dark:text-white mb-1.5">
                    No therapists found.
                </p>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    Try adjusting your search.
                </p>
            </div>
        @else
            <table class="w-full border-collapse">
                <thead>
                    <tr class="bg-gray-50 dark:bg-white/5 border-b border-gray-200 dark:border-white/10">
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            THERAPIST
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            FILES
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            USED
                        </th>
                        <th class="strg-col-quota px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            QUOTA
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 min-w-[160px]">
                            USAGE
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            STATUS
                        </th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            ACTIONS
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                    @foreach($therapists as $therapist)
                        @php
                            $usedPercent = (float) ($therapist->used_percent ?? 0);
                            $status = $usedPercent >= 95 ? 'full'
                                    : ($usedPercent >= 80 ? 'warning' : 'normal');
                            $usedLabel = $formatBytes((int) $therapist->storage_used_bytes);
                            $quotaLabel = $formatQuotaMb((int) $therapist->max_storage);
                            $fileCount = (int) ($therapist->file_count ?? 0);
                            $encId = \App\Core\Support\EncryptedId::encode((int) $therapist->id);
                            $viewUrl = \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl(
                                ['therapist_id' => encrypt((int) $therapist->id)],
                                panel: 'admin',
                            );
                        @endphp
                        <tr class="transition-colors hover:bg-gray-50/75 dark:hover:bg-white/[0.02]">

                            <td class="px-4 py-3.5">
                                <div class="flex items-center gap-2.5">
                                    <div class="size-9 rounded-full bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300 flex items-center justify-center text-xs font-semibold shrink-0">
                                        {{ strtoupper(substr((string) $therapist->full_name, 0, 1)) }}
                                    </div>
                                    <div>
                                        <p class="text-sm font-semibold text-gray-900 dark:text-white">
                                            {{ $therapist->full_name }}
                                        </p>
                                        <p class="text-xs text-gray-500 dark:text-gray-400">
                                            {{ $therapist->email ?? '—' }}
                                        </p>
                                    </div>
                                </div>
                            </td>

                            <td class="px-4 py-3.5 text-sm font-medium text-gray-700 dark:text-gray-300">
                                {{ number_format($fileCount) }}
                            </td>

                            <td class="px-4 py-3.5 text-sm font-medium text-gray-700 dark:text-gray-300">
                                {{ $usedLabel }}
                            </td>

                            <td class="strg-col-quota px-4 py-3.5 text-sm text-gray-700 dark:text-gray-300">
                                {{ $quotaLabel }}
                            </td>

                            <td class="px-4 py-3.5 min-w-[160px]">
                                <div class="flex items-center justify-between mb-0.5">
                                    <span class="text-xs font-semibold text-gray-900 dark:text-white">
                                        {{ $usedPercent }}%
                                    </span>
                                    <span class="text-[11px] text-gray-400 dark:text-gray-500">
                                        Utilized
                                    </span>
                                </div>
                                <div class="strg-bar-track">
                                    <div class="strg-bar-fill {{ $status }}"
                                         style="width:{{ min(100, $usedPercent) }}%;">
                                    </div>
                                </div>
                            </td>

                            <td class="px-4 py-3.5">
                                <span class="strg-badge {{ $status }}">
                                    {{ strtoupper($status) }}
                                </span>
                            </td>

                            <td class="px-4 py-3.5 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <button
                                        type="button"
                                        disabled
                                        aria-disabled="true"
                                        title="Adjust quota is not available from this page yet"
                                        class="pcd-btn pcd-btn--secondary pcd-btn--section-edit pcd-btn--compact"
                                    >
                                        <span class="pcd-btn__label">Adjust quota</span>
                                    </button>
                                    <a href="{{ $viewUrl }}"
                                       class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact">
                                        <span class="pcd-btn__label">View</span>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="strg-cards-wrap">
        @forelse($therapists as $therapist)
            @php
                $usedPercent = (float) ($therapist->used_percent ?? 0);
                $status = $usedPercent >= 95 ? 'full'
                        : ($usedPercent >= 80 ? 'warning' : 'normal');
                $usedLabel = $formatBytes((int) $therapist->storage_used_bytes);
                $quotaLabel = $formatQuotaMb((int) $therapist->max_storage);
                $fileCount = (int) ($therapist->file_count ?? 0);
                $encId = \App\Core\Support\EncryptedId::encode((int) $therapist->id);
                $viewUrl = \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl(
                    ['therapist_id' => encrypt((int) $therapist->id)],
                    panel: 'admin',
                );
            @endphp
            <div class="rounded-xl border border-gray-200 bg-white p-4 mb-3 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <div class="flex items-center justify-between mb-3">
                    <div class="flex items-center gap-2.5">
                        <div class="size-9 rounded-full bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300 flex items-center justify-center text-xs font-semibold shrink-0">
                            {{ strtoupper(substr((string) $therapist->full_name, 0, 1)) }}
                        </div>
                        <div>
                            <p class="text-sm font-semibold text-gray-900 dark:text-white">
                                {{ $therapist->full_name }}
                            </p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                {{ $therapist->email ?? '—' }}
                            </p>
                        </div>
                    </div>
                    <span class="strg-badge {{ $status }}">
                        {{ strtoupper($status) }}
                    </span>
                </div>

                <div class="mb-3">
                    <div class="flex justify-between mb-1">
                        <span class="text-xs text-gray-700 dark:text-gray-300">
                            {{ $usedLabel }} / {{ $quotaLabel }}
                        </span>
                        <span class="text-xs font-semibold text-gray-900 dark:text-white">
                            {{ $usedPercent }}%
                        </span>
                    </div>
                    <div class="strg-bar-track">
                        <div class="strg-bar-fill {{ $status }}"
                             style="width:{{ min(100, $usedPercent) }}%;">
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-between">
                    <span class="text-xs text-gray-500 dark:text-gray-400">
                        {{ number_format($fileCount) }} files
                    </span>
                    <div class="flex gap-2">
                        <button
                            type="button"
                            disabled
                            aria-disabled="true"
                            title="Adjust quota is not available from this page yet"
                            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit pcd-btn--compact"
                        >
                            <span class="pcd-btn__label">Adjust quota</span>
                        </button>
                        <a href="{{ $viewUrl }}"
                           class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact">
                            <span class="pcd-btn__label">View</span>
                        </a>
                    </div>
                </div>
            </div>
        @empty
            <div class="py-12 text-center text-gray-400 dark:text-gray-500">
                <p class="text-sm font-medium text-gray-900 dark:text-white">
                    No therapists found.
                </p>
            </div>
        @endforelse
    </div>

    @include('filament.shared.adjust-storage-quota-modal', [
        'showProperty' => 'showQuotaModal',
        'inputProperty' => 'quotaInput',
        'errorProperty' => 'quotaError',
        'closeMethod' => 'closeQuotaModal',
        'saveMethod' => 'saveQuota',
        'currentMb' => $quotaModalCurrentMb,
        'therapistName' => $quotaModalTherapistName,
    ])
    </div>
</x-filament::page>
