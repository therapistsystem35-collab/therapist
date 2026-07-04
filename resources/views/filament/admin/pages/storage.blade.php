<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/storage.css') }}?v={{ @filemtime(public_path('css/filament/Admin/Pages/storage.css')) }}" rel="stylesheet">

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

    @include('filament.shared.notify-toast')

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
        <header class="storage-page__header">
            <div>
                <h1 class="storage-page__title">Storage</h1>
                <p class="storage-page__subtitle">Monitor file storage usage across all therapists.</p>
            </div>
        </header>

    <div class="strg-stat-grid"
         style="display:grid; grid-template-columns:repeat(3,1fr);
                gap:16px; margin-bottom:28px;">

        <div style="background:#fff; border:1px solid #e5e7eb; border-radius:12px; padding:20px;">
            <p style="font-size:11px; font-weight:600; text-transform:uppercase;
                      letter-spacing:0.06em; color:#9ca3af; margin:0 0 8px;">
                TOTAL USED
            </p>
            <p style="font-size:24px; font-weight:700; color:#111827; margin:0 0 4px;">
                {{ $totalUsedLabel }}
            </p>
            <p style="font-size:12px; color:#6b7280; margin:0;">
                Across {{ $systemStats['total_therapists'] }} therapists
            </p>
        </div>

        <div style="background:#fff; border:1px solid #e5e7eb; border-radius:12px; padding:20px;">
            <p style="font-size:11px; font-weight:600; text-transform:uppercase;
                      letter-spacing:0.06em; color:#9ca3af; margin:0 0 8px;">
                NEAR LIMIT
            </p>
            <p style="font-size:24px; font-weight:700; color:#d97706; margin:0 0 4px;">
                {{ $systemStats['near_limit_count'] }}
            </p>
            <p style="font-size:12px; color:#6b7280; margin:0;">Utilization above 80%</p>
        </div>

        <div style="background:#fff; border:1px solid #e5e7eb; border-radius:12px; padding:20px;">
            <p style="font-size:11px; font-weight:600; text-transform:uppercase;
                      letter-spacing:0.06em; color:#9ca3af; margin:0 0 8px;">
                AT LIMIT
            </p>
            <p style="font-size:24px; font-weight:700; color:#dc2626; margin:0 0 4px;">
                {{ $systemStats['at_limit_count'] }}
            </p>
            <p style="font-size:12px; color:#6b7280; margin:0;">Utilization above 95%</p>
        </div>
    </div>

    <div style="display:flex; align-items:center; justify-content:space-between;
                gap:12px; margin-bottom:16px; flex-wrap:wrap;">
        <input
            type="text"
            wire:model.live.debounce.300ms="search"
            placeholder="Search by name, email, phone..."
            style="flex:1; min-width:200px; max-width:360px; padding:8px 12px;
                   border:1px solid #d1d5db; border-radius:8px; font-size:14px; outline:none;" />

        <select wire:model.live="perPage"
                style="padding:8px 12px; border:1px solid #d1d5db;
                       border-radius:8px; font-size:14px; color:#374151;">
            <option value="15">15 per page</option>
            <option value="25">25 per page</option>
            <option value="50">50 per page</option>
        </select>
    </div>

    <div class="strg-table-wrap"
         style="background:#fff; border:1px solid #e5e7eb; border-radius:12px;
                overflow:hidden;">

        @if($therapists->isEmpty())
            <div style="padding:48px; text-align:center; color:#9ca3af;">
                <p style="font-size:15px; font-weight:500; margin:0 0 6px;">
                    No therapists found.
                </p>
                <p style="font-size:13px; margin:0;">
                    Try adjusting your search.
                </p>
            </div>
        @else
            <table style="width:100%; border-collapse:collapse;">
                <thead>
                    <tr style="background:#f9fafb; border-bottom:1px solid #e5e7eb;">
                        <th style="padding:12px 16px; text-align:left; font-size:11px;
                                   font-weight:600; text-transform:uppercase;
                                   letter-spacing:0.06em; color:#6b7280;">
                            THERAPIST
                        </th>
                        <th style="padding:12px 16px; text-align:left; font-size:11px;
                                   font-weight:600; text-transform:uppercase;
                                   letter-spacing:0.06em; color:#6b7280;">
                            FILES
                        </th>
                        <th style="padding:12px 16px; text-align:left; font-size:11px;
                                   font-weight:600; text-transform:uppercase;
                                   letter-spacing:0.06em; color:#6b7280;">
                            USED
                        </th>
                        <th class="strg-col-quota"
                            style="padding:12px 16px; text-align:left; font-size:11px;
                                   font-weight:600; text-transform:uppercase;
                                   letter-spacing:0.06em; color:#6b7280;">
                            QUOTA
                        </th>
                        <th style="padding:12px 16px; text-align:left; font-size:11px;
                                   font-weight:600; text-transform:uppercase;
                                   letter-spacing:0.06em; color:#6b7280; min-width:160px;">
                            USAGE
                        </th>
                        <th style="padding:12px 16px; text-align:left; font-size:11px;
                                   font-weight:600; text-transform:uppercase;
                                   letter-spacing:0.06em; color:#6b7280;">
                            STATUS
                        </th>
                        <th style="padding:12px 16px; text-align:right; font-size:11px;
                                   font-weight:600; text-transform:uppercase;
                                   letter-spacing:0.06em; color:#6b7280;">
                            ACTIONS
                        </th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($therapists as $therapist)
                        @php
                            $usedPercent = (float) ($therapist->used_percent ?? 0);
                            $status = $usedPercent >= 95 ? 'full'
                                    : ($usedPercent >= 80 ? 'warning' : 'normal');
                            $usedLabel = $formatBytes((int) $therapist->storage_used_bytes);
                            $quotaLabel = $formatQuotaMb((int) $therapist->max_storage);
                            $fileCount = $this->therapistFileCount((int) $therapist->id);
                            $encId = \App\Core\Support\EncryptedId::encode((int) $therapist->id);
                            $viewUrl = \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl(
                                ['therapist_id' => encrypt((int) $therapist->id)],
                                panel: 'admin',
                            );
                        @endphp
                        <tr style="border-bottom:1px solid #f3f4f6;"
                            onmouseover="this.style.background='#f9fafb'"
                            onmouseout="this.style.background=''">

                            <td style="padding:14px 16px;">
                                <div style="display:flex; align-items:center; gap:10px;">
                                    <div style="width:36px; height:36px; border-radius:50%;
                                                background:#dbeafe; color:#1a7abf;
                                                display:flex; align-items:center;
                                                justify-content:center; font-size:13px;
                                                font-weight:600; flex-shrink:0;">
                                        {{ strtoupper(substr((string) $therapist->full_name, 0, 1)) }}
                                    </div>
                                    <div>
                                        <p style="font-size:14px; font-weight:600;
                                                   color:#111827; margin:0;">
                                            {{ $therapist->full_name }}
                                        </p>
                                        <p style="font-size:12px; color:#6b7280; margin:0;">
                                            {{ $therapist->email ?? '—' }}
                                        </p>
                                    </div>
                                </div>
                            </td>

                            <td style="padding:14px 16px; font-size:14px; color:#374151;
                                       font-weight:500;">
                                {{ number_format($fileCount) }}
                            </td>

                            <td style="padding:14px 16px; font-size:14px;
                                       color:#374151; font-weight:500;">
                                {{ $usedLabel }}
                            </td>

                            <td class="strg-col-quota"
                                style="padding:14px 16px; font-size:14px; color:#374151;">
                                {{ $quotaLabel }}
                            </td>

                            <td style="padding:14px 16px; min-width:160px;">
                                <div style="display:flex; align-items:center;
                                            justify-content:space-between; margin-bottom:2px;">
                                    <span style="font-size:12px; font-weight:600;
                                                 color:#111827;">
                                        {{ $usedPercent }}%
                                    </span>
                                    <span style="font-size:11px; color:#9ca3af;">
                                        Utilized
                                    </span>
                                </div>
                                <div class="strg-bar-track">
                                    <div class="strg-bar-fill {{ $status }}"
                                         style="width:{{ min(100, $usedPercent) }}%;">
                                    </div>
                                </div>
                            </td>

                            <td style="padding:14px 16px;">
                                <span class="strg-badge {{ $status }}">
                                    {{ strtoupper($status) }}
                                </span>
                            </td>

                            <td style="padding:14px 16px; text-align:right;">
                                <div style="display:flex; align-items:center;
                                            justify-content:flex-end; gap:8px;">
                                    <button
                                        type="button"
                                        wire:click="openQuotaModal(
                                            @js($encId),
                                            @js($therapist->full_name),
                                            {{ (int) $therapist->max_storage }}
                                        )"
                                        style="font-size:12px; padding:5px 12px;
                                               border-radius:6px; border:1px solid #e5e7eb;
                                               background:#f9fafb; color:#374151;
                                               cursor:pointer; font-weight:500;">
                                        Adjust quota
                                    </button>
                                    <a href="{{ $viewUrl }}"
                                       style="font-size:12px; padding:5px 12px;
                                              border-radius:6px; border:1px solid #bfdbfe;
                                              background:#eff6ff; color:#1a7abf;
                                              text-decoration:none; font-weight:500;">
                                        View
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div style="padding:16px; border-top:1px solid #f3f4f6;
                        display:flex; align-items:center; justify-content:space-between;">
                <p style="font-size:13px; color:#6b7280; margin:0;">
                    Showing {{ $therapists->firstItem() }}–{{ $therapists->lastItem() }}
                    of {{ number_format($therapists->total()) }} therapists
                </p>
                {{ $therapists->links() }}
            </div>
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
                $fileCount = $this->therapistFileCount((int) $therapist->id);
                $encId = \App\Core\Support\EncryptedId::encode((int) $therapist->id);
                $viewUrl = \App\Filament\Admin\Pages\Therapist\TherapistDetails::getUrl(
                    ['therapist_id' => encrypt((int) $therapist->id)],
                    panel: 'admin',
                );
            @endphp
            <div style="background:#fff; border:1px solid #e5e7eb; border-radius:12px;
                        padding:16px; margin-bottom:12px;">
                <div style="display:flex; align-items:center;
                            justify-content:space-between; margin-bottom:12px;">
                    <div style="display:flex; align-items:center; gap:10px;">
                        <div style="width:36px; height:36px; border-radius:50%;
                                    background:#dbeafe; color:#1a7abf; display:flex;
                                    align-items:center; justify-content:center;
                                    font-size:13px; font-weight:600;">
                            {{ strtoupper(substr((string) $therapist->full_name, 0, 1)) }}
                        </div>
                        <div>
                            <p style="font-size:14px; font-weight:600;
                                       color:#111827; margin:0;">
                                {{ $therapist->full_name }}
                            </p>
                            <p style="font-size:12px; color:#6b7280; margin:0;">
                                {{ $therapist->email ?? '—' }}
                            </p>
                        </div>
                    </div>
                    <span class="strg-badge {{ $status }}">
                        {{ strtoupper($status) }}
                    </span>
                </div>

                <div style="margin-bottom:12px;">
                    <div style="display:flex; justify-content:space-between;
                                margin-bottom:4px;">
                        <span style="font-size:13px; color:#374151;">
                            {{ $usedLabel }} / {{ $quotaLabel }}
                        </span>
                        <span style="font-size:13px; font-weight:600;
                                     color:#111827;">
                            {{ $usedPercent }}%
                        </span>
                    </div>
                    <div class="strg-bar-track">
                        <div class="strg-bar-fill {{ $status }}"
                             style="width:{{ min(100, $usedPercent) }}%;">
                        </div>
                    </div>
                </div>

                <div style="display:flex; align-items:center;
                            justify-content:space-between;">
                    <span style="font-size:12px; color:#6b7280;">
                        {{ number_format($fileCount) }} files
                    </span>
                    <div style="display:flex; gap:8px;">
                        <button
                            type="button"
                            wire:click="openQuotaModal(
                                @js($encId),
                                @js($therapist->full_name),
                                {{ (int) $therapist->max_storage }}
                            )"
                            style="font-size:12px; padding:5px 12px; border-radius:6px;
                                   border:1px solid #e5e7eb; background:#f9fafb;
                                   color:#374151; cursor:pointer;">
                            Adjust quota
                        </button>
                        <a href="{{ $viewUrl }}"
                           style="font-size:12px; padding:5px 12px; border-radius:6px;
                                  border:1px solid #bfdbfe; background:#eff6ff;
                                  color:#1a7abf; text-decoration:none;">
                            View
                        </a>
                    </div>
                </div>
            </div>
        @empty
            <div style="padding:48px; text-align:center; color:#9ca3af;">
                <p style="font-size:15px; font-weight:500; margin:0;">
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
