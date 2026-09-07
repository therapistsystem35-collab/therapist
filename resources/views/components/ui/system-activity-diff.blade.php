@props(['previous', 'current'])

@php
    $old = json_decode($previous, true);
    $new = json_decode($current, true);
    $old = is_array($old) ? $old : [];
    $new = is_array($new) ? $new : [];
    $fields = array_unique(array_merge(array_keys($old), array_keys($new)));
    $labels = [
        'reffered_by' => 'Referred By', 'medicationm_name' => 'Medication Name',
        'eequipment' => 'Equipment', 'target_munscle' => 'Target Muscle',
        'difficulety_klevel' => 'Difficulty Level', 'diagnose' => 'Diagnosis',
        'alchohol_use' => 'Alcohol Use',
    ];
    $formatValue = static function ($value): string {
        if ($value === null) return 'Not set (null)';
        if (is_bool($value)) return $value ? 'Yes' : 'No';
        if ($value === '') return 'Empty text';
        return is_array($value)
            ? (json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]')
            : (string) $value;
    };
@endphp

<section class="system-activity-page__details-section" aria-label="Recorded values">
    <h3 class="system-activity-page__details-section-title">Recorded values</h3>
    @if ($fields === [])
        <p class="system-activity-page__metadata">This event has no previous or new values recorded.</p>
    @else
        <div class="system-activity-page__diff-wrap" role="region" aria-label="Previous and new values" tabindex="0">
            <table class="system-activity-page__diff">
                <caption class="system-activity-page__sr-only">Audit values at the time of this event. Not recorded means the field is absent from that snapshot.</caption>
                <thead><tr><th scope="col">Field</th><th scope="col">Previous value</th><th scope="col">New value</th></tr></thead>
                <tbody>
                    @foreach ($fields as $field)
                        @php
                            $hasOld = array_key_exists($field, $old);
                            $hasNew = array_key_exists($field, $new);
                            $changed = $hasOld !== $hasNew || ($hasOld && $hasNew && $old[$field] !== $new[$field]);
                        @endphp
                        <tr @class(['system-activity-page__diff-row--changed' => $changed])>
                            <th scope="row">
                                {{ $labels[$field] ?? \Illuminate\Support\Str::headline((string) $field) }}
                                <span class="system-activity-page__metadata">{{ $changed ? 'Different snapshots' : 'Unchanged' }}</span>
                            </th>
                            <td><pre>{{ $hasOld ? $formatValue($old[$field]) : 'Not recorded' }}</pre></td>
                            <td><pre>{{ $hasNew ? $formatValue($new[$field]) : 'Not recorded' }}</pre></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
