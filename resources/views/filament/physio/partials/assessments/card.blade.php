@once
@push('styles')
<link rel="stylesheet" href="{{ asset('css/filament/Physio/assessments.css') }}?v={{ filemtime(public_path('css/filament/Physio/assessments.css')) }}">
@endpush
@endonce
@php
    $assessmentPanels = [
        ['key' => 'physical', 'label' => 'Physical', 'match' => ['physical']],
        ['key' => 'lifestyle', 'label' => 'Lifestyle', 'match' => ['lifestyle']],
        ['key' => 'psychological', 'label' => 'Psychological', 'match' => ['psychological', 'psych']],
    ];

    $panelFilled = static function (string $key, $assessments) use ($assessmentPanels): bool {
        $panel = collect($assessmentPanels)->firstWhere('key', $key);
        if (! $panel) {
            return false;
        }
        return $assessments->contains(function ($entry) use ($panel) {
            $name = strtolower((string) ($entry->template?->name ?? ''));
            foreach ($panel['match'] as $needle) {
                if (str_contains($name, $needle)) {
                    return true;
                }
            }
            return false;
        });
    };
@endphp

<div style="background:#ffffff;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;margin-bottom:12px;">
    <div class="flex! flex-col md:flex-row md:items-center! md:justify-between! gap-2 p-4! md:p-6!" style="display:flex;justify-content:space-between;align-items:center;padding:16px 24px;border-bottom:1px solid #f3f4f6;">
        <p style="font-size:11px;font-weight:600;color:#9CA3AF;text-transform:uppercase;letter-spacing:0.07em;margin:0;">Custom Assessment Forms</p>
        <button type="button" wire:click="openTemplatePicker" class="w-full! md:w-auto! min-h-[44px] md:min-h-0" style="font-size:11px;padding:4px 12px;color:#1d4ed8;border:1px solid #93c5fd;border-radius:8px;background:transparent;cursor:pointer;">+ Add Form</button>
    </div>

    <div class="cd-assessment-panels" style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;padding:16px 24px 24px;">
        @foreach ($assessmentPanels as $panel)
            @php $filled = $panelFilled($panel['key'], $assessments); @endphp
            <div style="border:1px solid #e5e7eb;border-radius:10px;padding:16px;text-align:center;background:#fafafa;">
                <p style="font-size:13px;font-weight:600;color:#111827;margin:0 0 4px;">{{ $panel['label'] }}</p>
                <p style="font-size:11px;color:#9ca3af;margin:0 0 12px;">assessment</p>
                @if ($filled)
                    <span style="display:inline-block;font-size:11px;font-weight:500;background:#d1fae5;color:#065f46;border-radius:99px;padding:3px 10px;margin-bottom:10px;">Filled ✓</span>
                    <button type="button" wire:click="openTemplatePicker" style="font-size:11px;color:#1d4ed8;background:#fff;border:1px solid #93c5fd;border-radius:6px;padding:6px 12px;cursor:pointer;width:100%;">View / Edit</button>
                @else
                    <p style="font-size:12px;color:#9ca3af;margin:0 0 12px;">Not filled</p>
                    <button type="button" wire:click="openTemplatePicker" style="font-size:11px;color:#1d4ed8;background:#fff;border:1px solid #93c5fd;border-radius:6px;padding:6px 12px;cursor:pointer;width:100%;">Fill</button>
                @endif
            </div>
        @endforeach
    </div>
</div>
