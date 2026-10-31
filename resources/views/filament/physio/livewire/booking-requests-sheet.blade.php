{{-- Booking requests (spec 10). The sheet and its two dialogs are modal: focus stays inside, Escape closes the
     top one, and focus goes back to the button that opened it (brs-restore-focus). The poll and a check when the
     tab is shown again keep the count and the calendar placeholders current. --}}
<div
    class="brs"
    wire:poll.{{ $pollSeconds }}s
    x-data="{
        returnTo: null,
        remember(id) { this.returnTo = id; },
        restore() {
            // After Livewire has drawn the change: the opener if it is still there, else the sheet, else the toolbar button.
            setTimeout(() => {
                const target = [this.returnTo, 'brs-close', 'brs-trigger']
                    .map((id) => id ? document.getElementById(id) : null)
                    .find((el) => el && ! el.disabled);
                target?.focus();
            }, 60);
        },
    }"
    x-on:visibilitychange.document="document.hidden || $wire.$refresh()"
    x-on:brs-restore-focus.window="restore()"
>
    <button
        type="button"
        id="brs-trigger"
        class="appt-icon-btn brs__trigger"
        wire:click="openSheet"
        x-on:click="remember('brs-trigger')"
        wire:loading.attr="aria-busy"
        wire:target="openSheet"
        title="{{ __('booking.sheet.button') }}"
        aria-label="{{ $pendingCount > 0 ? __('booking.sheet.button_waiting', ['count' => $pendingCount]) : __('booking.sheet.button') }}"
    >
        <x-heroicon-o-inbox class="appt-icon appt-icon--sm" aria-hidden="true" />
        <span class="brs__trigger-label">{{ __('booking.sheet.button') }}</span>
        @if ($pendingCount > 0)
            <span class="brs__badge" aria-hidden="true">{{ $pendingCount }}</span>
        @endif
    </button>

    @if ($open)
        <div class="brs__overlay" wire:click="closeSheet" aria-hidden="true"></div>
        <aside
            class="brs__sheet"
            role="dialog"
            aria-modal="true"
            aria-labelledby="brs-title"
            x-data="{ destroy() { window.dispatchEvent(new CustomEvent('brs-restore-focus')); } }"
            x-trap.noscroll.noreturn="true"
            x-on:keydown.escape.prevent="$wire.closeSheet()"
        >
            <header class="brs__head">
                <h2 id="brs-title" class="brs__title">{{ __('booking.sheet.title') }}</h2>
                <button type="button" id="brs-close" class="brs__close" wire:click="closeSheet" aria-label="{{ __('booking.sheet.close') }}">
                    <x-heroicon-o-x-mark class="brs__close-icon" aria-hidden="true" />
                </button>
            </header>

            @if ($loadFailed)
                <div class="brs__state brs__state--error" role="alert">
                    <p>{{ __('booking.sheet.load_failed') }}</p>
                    <button type="button" class="tm-btn brs__btn" wire:click="retryLoad" wire:loading.attr="disabled" wire:target="retryLoad">
                        <span wire:loading.remove wire:target="retryLoad">{{ __('booking.sheet.retry') }}</span>
                        <span wire:loading wire:target="retryLoad">{{ __('booking.sheet.loading') }}</span>
                    </button>
                </div>
            @elseif ($rows === [])
                <x-ui.empty-state
                    icon="inbox"
                    size="compact"
                    :title="__('booking.sheet.empty_title')"
                    :description="__('booking.sheet.empty_lead')"
                />
            @else
                <div class="brs__bulk">
                    <button type="button" class="brs__link" wire:click="selectAll">{{ __('booking.sheet.select_all') }}</button>
                    @if ($selected !== [])
                        <button type="button" class="brs__link" wire:click="clearSelection">{{ __('booking.sheet.clear') }}</button>
                        <button type="button" id="brs-bulk-reject" class="tm-btn tm-btn--danger brs__btn brs__bulk-btn" wire:click="startBulkReject" x-on:click="remember($el.id)">{{ __('booking.sheet.reject_selected', ['count' => count($selected)]) }}</button>
                    @endif
                </div>

                <ul class="brs__list" aria-label="{{ __('booking.sheet.list_label') }}">
                    @foreach ($rows as $row)
                        @php($rid = $row['id'])
                        <li class="brs__row @if ($row['conflict']) brs__row--conflict @endif @if ($row['expiresSoon']) brs__row--soon @endif" wire:key="brs-row-{{ $rid }}" aria-labelledby="brs-name-{{ $rid }}">
                            <div class="brs__row-top">
                                <label class="brs__check">
                                    <input type="checkbox" wire:click="toggleSelected({{ $rid }})" @checked(in_array($rid, $selected, true)) aria-label="{{ __('booking.sheet.select_row', ['name' => $row['name']]) }}">
                                </label>
                                <div class="brs__who">
                                    <h3 id="brs-name-{{ $rid }}" class="brs__name">{{ $row['name'] }}</h3>
                                    <span class="brs__tag @if ($row['returning']) brs__tag--returning @endif">{{ $row['typeLabel'] }}</span>
                                </div>
                            </div>

                            <dl class="brs__facts">
                                <div class="brs__fact">
                                    <dt>{{ __('booking.sheet.fact_date') }}</dt>
                                    <dd>{{ $row['dateLabel'] }}</dd>
                                </div>
                                <div class="brs__fact">
                                    <dt>{{ __('booking.sheet.fact_time') }}</dt>
                                    <dd>{{ $row['timeLabel'] }}</dd>
                                </div>
                                <div class="brs__fact">
                                    <dt>{{ __('booking.sheet.fact_length') }}</dt>
                                    <dd>{{ $row['durationLabel'] }}</dd>
                                </div>
                                <div class="brs__fact">
                                    <dt>{{ __('booking.sheet.fact_location') }}</dt>
                                    <dd>
                                        {{ $row['locationName'] !== '' ? $row['locationName'] : __('booking.sheet.location_removed') }}
                                        @if ($row['locationDeleted']) <span class="brs__tag brs__tag--warn">{{ __('booking.sheet.location_unavailable') }}</span> @endif
                                    </dd>
                                </div>
                                <div class="brs__fact">
                                    <dt>{{ __('booking.sheet.fact_phone') }}</dt>
                                    <dd><span dir="ltr">{{ $row['phone'] }}</span></dd>
                                </div>
                                <div class="brs__fact">
                                    <dt>{{ __('booking.sheet.fact_strikes') }}</dt>
                                    <dd>
                                        <span @class(['brs__strikes' => $row['strikes'] > 0])>{{ $row['strikesLabel'] }}</span>
                                        @if ($row['strikes'] > 0)
                                            <button type="button" class="brs__link brs__link--inline" wire:click="resetStrikes({{ $rid }})" wire:loading.attr="disabled" wire:target="resetStrikes({{ $rid }})">{{ __('booking.sheet.reset_strikes') }}</button>
                                        @endif
                                    </dd>
                                </div>
                                <div class="brs__fact">
                                    <dt>{{ __('booking.sheet.fact_time_left') }}</dt>
                                    <dd>
                                        <span @class(['brs__left', 'brs__left--soon' => $row['expiresSoon']])>{{ $row['timeLeft'] }}</span>
                                        @if ($row['expiresSoon']) <span class="brs__tag brs__tag--soon">{{ __('booking.sheet.expires_soon') }}</span> @endif
                                    </dd>
                                </div>
                            </dl>

                            @if ($row['ownerFileNo'])
                                <p class="brs__hint brs__hint--warn">{{ __('booking.sheet.owner_file', ['file' => $row['ownerFileNo']]) }}</p>
                            @endif
                            @if ($row['ownerPatientName'])
                                <p class="brs__hint">{{ __('booking.sheet.owner_patient', ['name' => $row['ownerPatientName']]) }}</p>
                            @elseif ($row['ownerHasAccount'])
                                <p class="brs__hint">{{ __('booking.sheet.owner_account') }}</p>
                            @endif
                            @if ($row['removedFile'])
                                <p class="brs__hint brs__hint--warn">{{ __('booking.accept.hint_removed') }}</p>
                            @elseif ($row['unresolvable'])
                                <p class="brs__hint brs__hint--warn">{{ __('booking.accept.hint_unreachable') }}</p>
                            @endif
                            @if ($row['conflictText'])
                                <p id="brs-conflict-{{ $rid }}" class="brs__conflict">{{ $row['conflictText'] }}</p>
                            @endif
                            @if ($row['sameTimeText'])
                                <p class="brs__hint">{{ $row['sameTimeText'] }}</p>
                            @endif

                            {{-- Contact the patient from your own phone. TheraLink sends nothing (spec 10.7). --}}
                            @if ($row['whatsAppUrl'] || $row['callUrl'])
                                <div class="brs__contact">
                                    @if ($row['whatsAppUrl'])
                                        <a class="tm-btn brs__btn brs__contact-btn" href="{{ $row['whatsAppUrl'] }}" target="_blank" rel="noopener noreferrer" aria-label="{{ __('booking.sheet.whatsapp_label', ['name' => $row['name']]) }}"><x-heroicon-o-chat-bubble-left-ellipsis class="brs__contact-icon" aria-hidden="true" />{{ __('booking.sheet.whatsapp') }}</a>
                                    @endif
                                    @if ($row['callUrl'])
                                        <a class="tm-btn brs__btn brs__contact-btn" href="{{ $row['callUrl'] }}" aria-label="{{ __('booking.sheet.call_label', ['name' => $row['name']]) }}"><x-heroicon-o-phone class="brs__contact-icon" aria-hidden="true" />{{ __('booking.sheet.call') }}</a>
                                    @endif
                                </div>
                            @endif

                            <div class="brs__actions">
                                <button
                                    type="button"
                                    id="brs-accept-{{ $rid }}"
                                    class="tm-btn tm-btn--primary brs__btn"
                                    wire:click="startAccept({{ $rid }})"
                                    x-on:click="remember($el.id)"
                                    aria-label="{{ __('booking.sheet.accept_label', ['name' => $row['name']]) }}"
                                    @if ($row['conflictText']) aria-describedby="brs-conflict-{{ $rid }}" @endif
                                    @disabled(! $row['canAccept'])
                                    @if ($row['canAccept']) wire:loading.attr="disabled" wire:target="startAccept({{ $rid }})" @endif
                                >
                                    <span wire:loading.remove wire:target="startAccept({{ $rid }})">{{ __('booking.sheet.accept') }}</span>
                                    <span wire:loading wire:target="startAccept({{ $rid }})">{{ __('booking.sheet.accepting') }}</span>
                                </button>
                                <button
                                    type="button"
                                    id="brs-reject-{{ $rid }}"
                                    class="tm-btn tm-btn--cancel brs__btn"
                                    wire:click="startReject({{ $rid }})"
                                    x-on:click="remember($el.id)"
                                    aria-label="{{ __('booking.sheet.reject_label', ['name' => $row['name']]) }}"
                                >{{ __('booking.sheet.reject') }}</button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </aside>
    @endif

    @if ($rejectOpen)
        @php($reasonError = $errors->has('reason') || $errors->has('reason_text'))
        <div class="brs__dialog-wrap" x-on:keydown.escape.prevent.stop="$wire.closeDialogs()">
            <div
                class="brs__dialog"
                role="dialog"
                aria-modal="true"
                aria-labelledby="brs-reject-title"
                aria-describedby="brs-reject-lead"
                x-data="{ destroy() { window.dispatchEvent(new CustomEvent('brs-restore-focus')); } }"
                x-trap.noreturn="true"
            >
                <h3 id="brs-reject-title" class="brs__dialog-title">{{ count($rejectIds) > 1 ? __('booking.sheet.reject_title_many', ['count' => count($rejectIds)]) : __('booking.sheet.reject_title_one') }}</h3>
                <p id="brs-reject-lead" class="brs__hint">{{ __('booking.sheet.reject_lead') }}</p>
                <fieldset class="brs__fieldset" @if ($errors->has('reason')) aria-describedby="brs-reject-reason-error" @endif>
                    <legend class="brs__label">{{ __('booking.sheet.reject_reason') }}</legend>
                    @foreach ($rejectReasons as $reason)
                        <label class="brs__radio">
                            <input type="radio" name="brs-reject-reason" wire:model.live="rejectReason" value="{{ $reason['value'] }}">
                            <span>{{ $reason['label'] }}</span>
                        </label>
                    @endforeach
                </fieldset>
                @error('reason') <p id="brs-reject-reason-error" class="brs__error" role="alert">{{ $message }}</p> @enderror
                @if ($rejectReason === 'other')
                    <label class="brs__label" for="brs-reject-text">{{ __('booking.sheet.reject_text_label', ['max' => \App\Domains\Booking\Enums\BookingRejectReason::OTHER_MAX_LENGTH]) }}</label>
                    <textarea
                        id="brs-reject-text"
                        class="brs__textarea"
                        rows="3"
                        maxlength="{{ \App\Domains\Booking\Enums\BookingRejectReason::OTHER_MAX_LENGTH }}"
                        wire:model="rejectText"
                        @error('reason_text') aria-invalid="true" aria-describedby="brs-reject-text-error" @enderror
                    ></textarea>
                    @error('reason_text') <p id="brs-reject-text-error" class="brs__error" role="alert">{{ $message }}</p> @enderror
                @endif
                <div class="brs__dialog-actions">
                    <button type="button" class="tm-btn tm-btn--cancel brs__btn" wire:click="closeDialogs">{{ __('booking.sheet.cancel') }}</button>
                    <button type="button" class="tm-btn tm-btn--danger brs__btn" wire:click="confirmReject" wire:loading.attr="disabled" wire:target="confirmReject">
                        <span wire:loading.remove wire:target="confirmReject">{{ __('booking.sheet.reject') }}</span>
                        <span wire:loading wire:target="confirmReject">{{ __('booking.sheet.rejecting') }}</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if ($acceptRow)
        @php($acceptError = $errors->has('accept'))
        <div class="brs__dialog-wrap" x-on:keydown.escape.prevent.stop="$wire.closeDialogs()">
            <div
                class="brs__dialog brs__dialog--accept"
                role="dialog"
                aria-modal="true"
                aria-labelledby="brs-accept-title"
                aria-describedby="brs-accept-lead"
                x-data="{ destroy() { window.dispatchEvent(new CustomEvent('brs-restore-focus')); } }"
                x-trap.noreturn="true"
            >
                <h3 id="brs-accept-title" class="brs__dialog-title">{{ __('booking.accept.title', ['name' => $acceptRow['name']]) }}</h3>
                <p id="brs-accept-lead" class="brs__hint">{{ $acceptRow['accept']['lead'] }}</p>
                {{-- No choice is picked for the therapist (spec 11.1 step 4): Accept stays off until one is. --}}
                <fieldset class="brs__fieldset" @error('acceptChoice') aria-describedby="brs-accept-choice-error" @enderror>
                    <legend class="brs__sr">{{ __('booking.accept.choices_legend') }}</legend>
                    @foreach ($acceptRow['accept']['choices'] as $option)
                        @php($choiceId = 'brs-choice-'.$acceptRow['id'].'-'.$loop->index)
                        <label class="brs__choice" for="{{ $choiceId }}" wire:key="brs-accept-{{ $acceptRow['id'] }}-{{ $option['value'] }}">
                            <input id="{{ $choiceId }}" type="radio" name="brs-accept-choice" wire:model.live="acceptChoice" value="{{ $option['value'] }}" aria-describedby="{{ $choiceId }}-hint">
                            <span class="brs__choice-text">
                                <span class="brs__choice-title">{{ $option['label'] }}</span>
                                <span id="{{ $choiceId }}-hint" class="brs__choice-hint">{{ $option['hint'] }}</span>
                            </span>
                        </label>
                    @endforeach
                </fieldset>
                @error('acceptChoice') <p id="brs-accept-choice-error" class="brs__error" role="alert">{{ $message }}</p> @enderror
                @if ($acceptPicked && $acceptPicked['needsName'])
                    <label class="brs__label" for="brs-accept-name">{{ __('booking.accept.name_label') }}</label>
                    <input id="brs-accept-name" type="text" class="brs__input" wire:model="acceptName" maxlength="100" autocomplete="off" @if ($acceptError) aria-invalid="true" aria-describedby="brs-accept-error" @endif>
                @endif
                @if ($acceptPicked && $acceptPicked['needsRelationship'])
                    <label class="brs__label" for="brs-accept-rel">{{ __('booking.accept.relationship_label') }}</label>
                    <select id="brs-accept-rel" class="brs__input" wire:model="acceptRelationship" @if ($acceptError) aria-describedby="brs-accept-error" @endif>
                        <option value="">{{ __('booking.accept.relationship_pick') }}</option>
                        @foreach ($relationships as $relationship)
                            <option value="{{ $relationship['value'] }}">{{ $relationship['label'] }}</option>
                        @endforeach
                    </select>
                    <label class="brs__label" for="brs-accept-note">{{ __('booking.accept.note_label') }}</label>
                    <input id="brs-accept-note" type="text" class="brs__input" wire:model="acceptRelationshipNote" maxlength="{{ $noteMax }}" autocomplete="off" aria-describedby="brs-accept-note-hint @if ($acceptError) brs-accept-error @endif">
                    <p id="brs-accept-note-hint" class="brs__hint">{{ __('booking.accept.note_hint', ['max' => $noteMax]) }}</p>
                @endif
                @error('accept') <p id="brs-accept-error" class="brs__error" role="alert">{{ $message }}</p> @enderror
                <div class="brs__dialog-actions">
                    <button type="button" class="tm-btn tm-btn--cancel brs__btn" wire:click="closeDialogs">{{ __('booking.accept.cancel') }}</button>
                    <button type="button" class="tm-btn tm-btn--danger brs__btn" wire:click="rejectFromAccept">{{ __('booking.accept.reject') }}</button>
                    <button type="button" class="tm-btn tm-btn--primary brs__btn" wire:click="confirmAccept" @disabled($acceptChoice === '') @if ($acceptChoice !== '') wire:loading.attr="disabled" wire:target="confirmAccept" @endif>
                        <span wire:loading.remove wire:target="confirmAccept">{{ __('booking.accept.submit') }}</span>
                        <span wire:loading wire:target="confirmAccept">{{ __('booking.sheet.accepting') }}</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
