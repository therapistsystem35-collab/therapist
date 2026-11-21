<x-form-modal
    title="Message details"
    subtitle="Who it went to, what it was, and everything WhatsApp reported about it."
    alpine-show="detailOpen"
    alpine-close-method="closeDetail"
    dialog-id="whatsapp-message-details"
    overlay-class="tm-overlay--bounded"
    modal-class="tm-modal--bounded whatsapp-reminders-page__modal"
>
    <div class="whatsapp-reminders-page__detail-state" x-show="detailLoading" role="status">Loading message…</div>
    <div class="whatsapp-reminders-page__detail-state" x-show="!detailLoading && detailMissing" x-cloak role="status">This message could not be loaded.</div>

    <div class="whatsapp-reminders-page__detail" x-show="detail && !detailLoading" x-cloak>
        <div class="whatsapp-reminders-page__detail-left">
            <section aria-label="Message preview">
                <h3 class="whatsapp-reminders-page__section-title">Message</h3>
                <div class="whatsapp-reminders-page__chat">
                    <div class="whatsapp-reminders-page__bubble">
                        <p class="whatsapp-reminders-page__bubble-header" x-show="detail?.message?.header" x-text="detail?.message?.header"></p>
                        <template x-if="detail?.message?.stored">
                            <div>
                                <div class="whatsapp-reminders-page__bubble-body" dir="ltr" x-html="detail.message.ltr_html"></div>
                                <template x-if="detail.message.rtl_html">
                                    <div>
                                        <p class="whatsapp-reminders-page__bubble-divider" aria-hidden="true">━━━━━━━━━━</p>
                                        <div class="whatsapp-reminders-page__bubble-body" dir="rtl" lang="ar" x-html="detail.message.rtl_html"></div>
                                    </div>
                                </template>
                            </div>
                        </template>
                        <template x-if="detail && !detail.message?.stored">
                            <p class="whatsapp-reminders-page__bubble-missing" x-text="detail.message?.missing_note ?? 'The text of this message is not stored.'"></p>
                        </template>
                        <p class="whatsapp-reminders-page__bubble-footer" x-show="detail?.message?.footer" x-text="detail?.message?.footer"></p>
                        <span class="whatsapp-reminders-page__bubble-time" x-text="detail?.sent_label ?? ''"></span>
                    </div>
                    <ul class="whatsapp-reminders-page__bubble-buttons" aria-label="Message buttons">
                        <template x-for="label in (detail?.message?.buttons ?? [])" x-bind:key="label">
                            <li class="whatsapp-reminders-page__bubble-button">
                                <x-filament::icon icon="heroicon-m-arrow-top-right-on-square" aria-hidden="true" />
                                <span x-text="label"></span>
                            </li>
                        </template>
                    </ul>
                </div>
                <p class="whatsapp-reminders-page__muted" x-show="detail?.message?.copy_version">
                    <span x-text="detail?.template_name ?? ''"></span>, template text version <span x-text="detail?.message?.copy_version ?? ''"></span>
                </p>
            </section>
        </div>

        <div class="whatsapp-reminders-page__detail-right">
            <section class="whatsapp-reminders-page__detail-card" aria-label="From and to">
                <h3 class="whatsapp-reminders-page__section-title">From and to</h3>
                <dl class="whatsapp-reminders-page__dl">
                    <div>
                        <dt>From</dt>
                        <dd>
                            <template x-if="detail?.therapist_url">
                                <a x-bind:href="detail.therapist_url" class="whatsapp-reminders-page__link"><span x-text="detail.from_name"></span><x-filament::icon icon="heroicon-m-arrow-up-right" aria-hidden="true" /></a>
                            </template>
                            <template x-if="!detail?.therapist_url"><span x-text="detail?.from_name ?? ''"></span></template>
                            <small x-show="detail?.from_note" x-text="detail?.from_note ?? ''"></small>
                        </dd>
                    </div>
                    <div>
                        <dt>To</dt>
                        <dd>
                            <template x-if="detail?.patient_url">
                                <a x-bind:href="detail.patient_url" class="whatsapp-reminders-page__link"><span x-text="detail.to_name"></span><x-filament::icon icon="heroicon-m-arrow-up-right" aria-hidden="true" /></a>
                            </template>
                            <template x-if="!detail?.patient_url"><span x-text="detail?.to_name ?? ''"></span></template>
                            <small x-show="detail?.file_no" x-text="'File ' + (detail?.file_no ?? '')"></small>
                        </dd>
                    </div>
                    <div x-show="detail?.is_reminder">
                        <dt>Sent to</dt>
                        <dd>
                            <span x-text="detail?.recipient_kind_label ?? ''"></span>
                            <small x-show="detail?.is_guardian && detail?.recipient_name" x-text="detail?.recipient_name ?? ''"></small>
                        </dd>
                    </div>
                    <div>
                        <dt>Phone</dt>
                        <dd dir="ltr" x-text="detail?.phone ?? 'Not stored'"></dd>
                    </div>
                </dl>
            </section>

            <section class="whatsapp-reminders-page__detail-card" aria-label="Message type">
                <h3 class="whatsapp-reminders-page__section-title">Message</h3>
                <dl class="whatsapp-reminders-page__dl">
                    <div><dt>Type</dt><dd x-text="detail?.type_label ?? ''"></dd></div>
                    <div><dt>Status</dt><dd x-text="detail?.status_label ?? ''"></dd></div>
                    <div x-show="detail?.is_backfill"><dt>Source</dt><dd>Recorded from older records</dd></div>
                </dl>
            </section>

            <section class="whatsapp-reminders-page__detail-card" aria-label="Appointment" x-show="detail?.is_reminder" x-cloak>
                <h3 class="whatsapp-reminders-page__section-title">Appointment</h3>
                <dl class="whatsapp-reminders-page__dl">
                    <div><dt>When</dt><dd x-text="detail?.appointment_label ?? 'Not recorded'"></dd></div>
                    <div><dt>Where</dt><dd x-text="detail?.location ?? ''"></dd></div>
                </dl>
            </section>

            <section class="whatsapp-reminders-page__detail-card whatsapp-reminders-page__problem" aria-label="What went wrong" x-show="detail?.problem" x-cloak>
                <h3 class="whatsapp-reminders-page__section-title">
                    <x-filament::icon icon="heroicon-m-exclamation-triangle" aria-hidden="true" />
                    <span x-text="detail?.problem?.label ?? ''"></span>
                </h3>
                <p class="whatsapp-reminders-page__problem-stage" x-text="detail?.problem?.stage ?? ''"></p>
                <p x-text="detail?.problem?.explanation ?? ''"></p>
                <p><strong>What to do:</strong> <span x-text="detail?.problem?.what_to_do ?? ''"></span></p>
                <dl class="whatsapp-reminders-page__dl whatsapp-reminders-page__dl--compact">
                    <div x-show="detail?.problem?.code"><dt>Meta code</dt><dd x-text="detail?.problem?.code ?? ''"></dd></div>
                    <div x-show="detail?.problem?.title"><dt>Meta title</dt><dd x-text="detail?.problem?.title ?? ''"></dd></div>
                    <div x-show="detail?.problem?.message"><dt>Meta message</dt><dd x-text="detail?.problem?.message ?? ''"></dd></div>
                    <div x-show="detail?.problem?.details"><dt>Details</dt><dd x-text="detail?.problem?.details ?? ''"></dd></div>
                </dl>
                <a class="whatsapp-reminders-page__link" x-bind:href="detail?.problem?.reference_url ?? '#'" target="_blank" rel="noopener noreferrer">Meta error reference<x-filament::icon icon="heroicon-m-arrow-up-right" aria-hidden="true" /></a>
            </section>

            <section class="whatsapp-reminders-page__detail-card" aria-label="Not sent" x-show="detail?.not_sent_reason" x-cloak>
                <h3 class="whatsapp-reminders-page__section-title">Not sent</h3>
                <p x-text="detail?.not_sent_reason ?? ''"></p>
            </section>

            <section class="whatsapp-reminders-page__detail-card" aria-label="Timeline">
                <h3 class="whatsapp-reminders-page__section-title">Timeline</h3>
                <ol class="whatsapp-reminders-page__timeline">
                    <template x-for="step in (detail?.timeline ?? [])" x-bind:key="step.key">
                        <li x-bind:class="'whatsapp-reminders-page__timeline-step whatsapp-reminders-page__timeline-step--' + step.tone">
                            <span class="whatsapp-reminders-page__timeline-dot" aria-hidden="true"></span>
                            <div class="whatsapp-reminders-page__timeline-body">
                                <p class="whatsapp-reminders-page__timeline-label">
                                    <span x-text="step.label"></span>
                                    <template x-if="step.hint">
                                        <span class="whatsapp-reminders-page__hint" x-data="{ open: false }">
                                            <button type="button" class="whatsapp-reminders-page__hint-button" x-on:click="open = !open" x-bind:aria-expanded="open" aria-label="What does this mean?">
                                                <x-filament::icon icon="heroicon-m-information-circle" aria-hidden="true" />
                                            </button>
                                            <span class="whatsapp-reminders-page__hint-text" x-show="open" x-text="step.hint" role="note"></span>
                                        </span>
                                    </template>
                                </p>
                                <time class="whatsapp-reminders-page__timeline-time" x-show="step.at" x-bind:datetime="step.at_iso" x-text="step.at"></time>
                                <p class="whatsapp-reminders-page__timeline-note" x-show="step.note" x-text="step.note"></p>
                                <template x-if="step.raw">
                                    <details class="whatsapp-reminders-page__raw">
                                        <summary>Raw Meta data</summary>
                                        <pre x-text="step.raw"></pre>
                                    </details>
                                </template>
                                <p class="whatsapp-reminders-page__muted" x-show="step.raw_pruned">Raw data removed after {{ (int) config('whatsapp_reminder_log.raw_payload_retention_days') }} days</p>
                            </div>
                        </li>
                    </template>
                </ol>
            </section>

            <section class="whatsapp-reminders-page__detail-card" aria-label="Recipient actions">
                <h3 class="whatsapp-reminders-page__section-title">Recipient actions</h3>
                <template x-if="(detail?.taps ?? []).length === 0 && (detail?.clicks ?? []).length === 0">
                    <p class="whatsapp-reminders-page__muted">No button tap or link open has been reported yet.</p>
                </template>
                <ul class="whatsapp-reminders-page__actions">
                    <template x-for="(click, index) in (detail?.clicks ?? [])" x-bind:key="'click-' + index">
                        <li>
                            <span x-text="click.label"></span>
                            <time x-text="click.at"></time>
                            <span class="whatsapp-reminders-page__tag whatsapp-reminders-page__tag--muted" x-show="click.by_bot">Link preview, not a person</span>
                        </li>
                    </template>
                    <template x-for="(tap, index) in (detail?.taps ?? [])" x-bind:key="'tap-' + index">
                        <li><span x-text="'Tapped ' + tap.label"></span><time x-text="tap.at"></time></li>
                    </template>
                </ul>
            </section>

            <section class="whatsapp-reminders-page__detail-card" aria-label="Pricing" x-show="detail?.pricing" x-cloak>
                <h3 class="whatsapp-reminders-page__section-title">Pricing</h3>
                <dl class="whatsapp-reminders-page__dl">
                    <div><dt>Category</dt><dd x-text="detail?.pricing?.category ?? ''"></dd></div>
                    <div><dt>Billable</dt><dd x-text="detail?.pricing?.billable ?? ''"></dd></div>
                </dl>
            </section>
        </div>
    </div>
</x-form-modal>
