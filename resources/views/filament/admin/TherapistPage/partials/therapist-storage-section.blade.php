<div
    wire:key="therapist-storage-{{ $storageStatsVersion }}"
    class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900 mt-6"
>
    <div class="tsd-section-header flex items-center justify-between mb-5">
        <h3 class="therapist-details__section-title m-0">Storage</h3>
        @if ($adjustStorageQuotaEnabled)
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                x-on:click="openAdjustStorageQuotaModal()"
            >
                <span class="pcd-btn__label">Adjust quota</span>
            </button>
        @else
            <div class="flex flex-col items-end gap-1">
                <button
                    type="button"
                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                    disabled
                    aria-disabled="true"
                >
                    <span class="pcd-btn__label">Adjust quota</span>
                </button>
                <span class="text-[11px] text-gray-400 dark:text-gray-500">Available in a later phase</span>
            </div>
        @endif
    </div>

    <div class="flex items-center gap-4">
        <div class="flex-1">
            <div class="flex items-center justify-between mb-1">
                <span
                    class="text-[13px] font-medium text-gray-700 dark:text-gray-300"
                    x-text="storageStats?.used_label ?? @js($storageStats['used_label'])"
                ></span>
                <span
                    class="text-[13px] font-bold text-gray-900 dark:text-white"
                    x-text="`${storageStats?.used_percent ?? @js($storageStats['used_percent'])}%`"
                ></span>
            </div>
            <div class="tsd-bar-track">
                <div x-bind:class="'tsd-bar-fill ' + (storageStats?.status ?? 'normal')"
                     x-bind:style="`width: ${storageStats?.used_percent ?? 0}%;`">
                </div>
            </div>
        </div>
        <div class="shrink-0">
            <span x-bind:class="'tsd-badge ' + (storageStats?.status ?? 'normal')"
                  x-text="(storageStats?.status ?? 'normal').toUpperCase()"></span>
        </div>
    </div>

    <div class="tsd-stats-row flex gap-8 mt-5 pt-4 border-t border-gray-100 dark:border-white/10">
        <div>
            <p class="tsd-stat-label">Storage limit</p>
            <p class="tsd-stat-value"
               x-text="storageStats?.quota_label ?? @js($storageStats['quota_label'] ?? '')"></p>
        </div>
        <div>
            <p class="tsd-stat-label">Files</p>
            <p class="tsd-stat-value" x-text="storageFileCount()"></p>
        </div>
        <div>
            <p class="tsd-stat-label">Remaining</p>
            <p class="tsd-stat-value"
               x-text="storageStats?.remaining_label ?? @js($storageStats['remaining_label'])"></p>
        </div>
    </div>
</div>
