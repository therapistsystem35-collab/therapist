<div style="background:#ffffff; border:1px solid #e5e7eb; border-radius:12px; overflow:hidden; margin-bottom:12px;">
    <div class="flex! flex-col md:flex-row md:items-center! md:justify-between! gap-2 p-4! md:p-6!" style="display:flex; justify-content:space-between; align-items:center; padding:16px 24px; border-bottom:1px solid #f3f4f6;">
        <p style="font-size:11px; font-weight:500; color:#9ca3af; text-transform:uppercase; letter-spacing:0.07em; margin:0;">
            Assessments
        </p>
        <button type="button" wire:click="openTemplatePicker"
            class="w-full! md:w-auto! min-h-[44px] md:min-h-0"
            style="font-size:11px; padding:4px 12px; color:#185FA5; border:1px solid #B5D4F4; border-radius:8px; background:transparent; cursor:pointer;">
            + Fill Assessment
        </button>
    </div>

    @if ($assessments->count() > 0)
        @foreach ($assessments->groupBy('template.name') as $templateName => $entries)
            <div style="padding:16px 24px; border-bottom:1px solid #f9fafb;">
                <p style="font-size:13px; font-weight:500; color:#111827; margin-bottom:8px;">
                    {{ $templateName ?? 'Unknown Template' }}
                </p>
                <div style="display:flex; flex-direction:column; gap:6px;">
                    @foreach ($entries as $entry)
                        <div style="display:flex; justify-content:space-between; align-items:center;">
                            <p style="font-size:12px; color:#6b7280; margin:0;">
                                {{ $entry->filled_at?->format('M d, Y') ?? '—' }}
                            </p>
                            <button type="button" wire:click="viewEntry({{ $entry->id }})"
                                style="font-size:11px; color:#185FA5; background:none; border:1px solid #B5D4F4; border-radius:6px; padding:3px 10px; cursor:pointer;">
                                View
                            </button>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    @else
        <div style="padding:32px 24px; text-align:center;">
            <p style="font-size:13px; color:#9ca3af; font-style:italic; margin:0;">
                No assessments filled yet.
            </p>
        </div>
    @endif
</div>
