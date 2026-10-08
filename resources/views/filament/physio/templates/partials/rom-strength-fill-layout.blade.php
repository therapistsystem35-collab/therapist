{{-- Custom ROM & Strength fill layout for the seeded system template. --}}
@php
    /** @var \App\Domains\Templates\Models\FormEntry $fillingEntry */
    $romField = $this->fieldForEntryByKey($fillingEntry, 'range_of_motion');
    $strengthField = $this->fieldForEntryByKey($fillingEntry, 'muscle_strength');
@endphp

@if ($romField === null || $strengthField === null)
    <p class="tpl-fillout-preview tpl-fillout-preview--subtle">ROM layout is unavailable for this template version.</p>
@else
    @php
        $romFieldId = (int) $romField->id;
        $strengthFieldId = (int) $strengthField->id;
        $romConfig = $this->gridConfigForField($romField);
        $strengthConfig = $this->gridConfigForField($strengthField);
        $romValue = is_array($fillAnswers[$romFieldId] ?? null) ? $fillAnswers[$romFieldId] : [];
        $strengthValue = is_array($fillAnswers[$strengthFieldId] ?? null) ? $fillAnswers[$strengthFieldId] : [];
        $romSuffix = (string) ($romConfig['input']['suffix'] ?? '°');
        $strengthSuffix = (string) ($strengthConfig['input']['suffix'] ?? '/5');
        $romEditable = $canEdit && ! $this->fillFieldIsReadOnly($fillingEntry, $romField);
        $strengthEditable = $canEdit && ! $this->fillFieldIsReadOnly($fillingEntry, $strengthField);
    @endphp

    <div class="rom-strength-fill" aria-label="Range of motion and muscle strength">
        <div class="rom-strength-fill__grid">
            <section class="rom-strength-fill__panel" aria-labelledby="rom-strength-rom-heading">
                <h3 id="rom-strength-rom-heading" class="rom-strength-fill__title">R.O.M. — Range of Motion</h3>
                <div class="tpl-fillout-grid-wrap">
                    <table class="tpl-fillout-grid-table">
                        <thead>
                            <tr>
                                <th scope="col">Joint</th>
                                @foreach ($romConfig['columns'] as $column)
                                    <th scope="col">{{ $column['label'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($romConfig['rows'] as $row)
                                <tr>
                                    <td>{{ $row['label'] }}</td>
                                    @foreach ($romConfig['columns'] as $column)
                                        @php
                                            $cellValue = (string) ($romValue[$row['key']][$column['key']] ?? '');
                                        @endphp
                                        <td data-label="{{ $column['label'] }}">
                                            @if ($romEditable)
                                                <input
                                                    type="number"
                                                    class="tpl-fillout-grid-input @if(isset($fillFieldErrors[$romFieldId])) is-invalid @endif"
                                                    wire:model.live.debounce.600ms="fillAnswers.{{ $romFieldId }}.{{ $row['key'] }}.{{ $column['key'] }}"
                                                    min="{{ $romConfig['input']['min'] }}"
                                                    max="{{ $romConfig['input']['max'] }}"
                                                    placeholder="{{ $romSuffix }}"
                                                >
                                            @else
                                                <span @class(['tpl-fillout-grid-empty' => $cellValue === ''])>
                                                    {{ $cellValue === '' ? '—' : $cellValue.$romSuffix }}
                                                </span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($canEdit && ! $romEditable)
                    <button type="button" class="tpl-fillout-delete" x-on:click="openDeleteAnswer({{ $romFieldId }})">
                        Delete answer
                    </button>
                @endif
                @if ($romEditable && isset($fillFieldErrors[$romFieldId]))
                    <p class="rom-strength-fill__error">{{ $fillFieldErrors[$romFieldId] }}</p>
                @endif
            </section>

            <section class="rom-strength-fill__panel" aria-labelledby="rom-strength-strength-heading">
                <h3 id="rom-strength-strength-heading" class="rom-strength-fill__title">Muscle Strength — / 5</h3>
                <div class="tpl-fillout-grid-wrap">
                    <table class="tpl-fillout-grid-table">
                        <thead>
                            <tr>
                                <th scope="col">Muscle</th>
                                @foreach ($strengthConfig['columns'] as $column)
                                    <th scope="col">{{ $column['label'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($strengthConfig['rows'] as $row)
                                <tr>
                                    <td>{{ $row['label'] }}</td>
                                    @foreach ($strengthConfig['columns'] as $column)
                                        @php
                                            $cellValue = (string) ($strengthValue[$row['key']][$column['key']] ?? '');
                                        @endphp
                                        <td data-label="{{ $column['label'] }}">
                                            @if ($strengthEditable)
                                                <input
                                                    type="number"
                                                    class="tpl-fillout-grid-input @if(isset($fillFieldErrors[$strengthFieldId])) is-invalid @endif"
                                                    wire:model.live.debounce.600ms="fillAnswers.{{ $strengthFieldId }}.{{ $row['key'] }}.{{ $column['key'] }}"
                                                    min="{{ $strengthConfig['input']['min'] }}"
                                                    max="{{ $strengthConfig['input']['max'] }}"
                                                    placeholder="{{ $strengthSuffix }}"
                                                >
                                            @else
                                                <span @class(['tpl-fillout-grid-empty' => $cellValue === ''])>
                                                    {{ $cellValue === '' ? '—' : $cellValue.$strengthSuffix }}
                                                </span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($canEdit && ! $strengthEditable)
                    <button type="button" class="tpl-fillout-delete" x-on:click="openDeleteAnswer({{ $strengthFieldId }})">
                        Delete answer
                    </button>
                @endif
                @if ($strengthEditable && isset($fillFieldErrors[$strengthFieldId]))
                    <p class="rom-strength-fill__error">{{ $fillFieldErrors[$strengthFieldId] }}</p>
                @endif
            </section>
        </div>
    </div>
@endif
