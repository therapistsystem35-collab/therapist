{{-- The WhatsApp reminder as the patient sees it, for the provider that sends it ($meta).
     Twilio: the Content Templates, one language at a time (the language toggle).
     Meta: one message, English half then Arabic half (Levantine months, Western digits), the clinic
     address as text, and the template's URL buttons. Text copied verbatim from the approved Meta
     templates; change both together. Clinic (appointment_reminder): 1 patient, 2 date, 3 time,
     4 therapist, 5 address, 6 phone, 7 to 12 the Arabic half; buttons: map, contact. Private
     (appointment_reminder_private): 1 to 5 without the address, 6 to 10 Arabic; button: contact. --}}
@props(['meta' => false])

<div class="appt-preview-grid">
    <div class="appt-preview-stage">
        <div class="appt-phone-shell" aria-label="WhatsApp reminder phone preview">
            <div class="appt-phone">
                <div class="appt-phone__speaker" aria-hidden="true"></div>
                <div class="appt-phone__screen">
                    <div class="appt-phone__topbar">
                        <div class="appt-phone__avatar" aria-hidden="true">
                            <img
                                src="{{ asset('Images/icon.png') }}"
                                alt=""
                                class="appt-phone__avatar-logo"
                                width="34"
                                height="34"
                                loading="lazy"
                                decoding="async"
                            />
                        </div>
                        <div>
                            <p>TheraLink</p>
                            <span>WhatsApp Business</span>
                        </div>
                    </div>

                    <div class="appt-phone__chat">
                        @if ($meta)
                        {{-- *bold* in the template renders bold in WhatsApp: the <strong> values below. --}}
                        <div class="appt-phone__bubble appt-phone__bubble--meta" data-preview-message>
                            <p class="appt-phone__headline">Appointment Reminder · <span lang="ar">تذكير بالموعد</span></p>
                            <p>
                                Hello <strong x-text="samplePatientName"></strong>, this is a reminder that you have an appointment on
                                <strong x-text="sampleAppointmentDate"></strong> at <strong x-text="sampleAppointmentTime"></strong> with
                                <strong x-text="previewTherapistName()"></strong>.
                            </p>
                            <p x-show="template === 'clinic'">📍 Location: <strong x-text="previewLocationLine()"></strong></p>
                            <p>
                                <span x-text="template === 'clinic' ? 'Please arrive on time.' : 'Please be ready on time.'"></span><br>
                                For questions or rescheduling, contact your therapist directly at <strong x-text="previewPhone()"></strong>.
                            </p>
                            <p aria-hidden="true">━━━━━━━━━━</p>
                            {{-- Every value in <bdi>, as the real message isolates them (U+2068 … U+2069):
                                 "123 Hamra Street, Beirut" and "+961 70 111 111" keep their order in RTL.
                                 The phone is dir="ltr": a <bdi> with no letters takes the RTL parent's
                                 direction, while an isolate with no letters falls back to left to right. --}}
                            <div dir="rtl" lang="ar">
                                <p class="appt-phone__rtl">
                                    مرحباً <strong><bdi x-text="samplePatientName"></bdi></strong>، نذكّرك بموعدك يوم <strong><bdi x-text="sampleAppointmentDateAr"></bdi></strong>
                                    الساعة <strong><bdi x-text="sampleAppointmentTimeAr"></bdi></strong> مع <strong><bdi x-text="previewTherapistName()"></bdi></strong>.
                                </p>
                                <p class="appt-phone__rtl" x-show="template === 'clinic'">📍 المكان: <strong><bdi x-text="previewLocationLine()"></bdi></strong></p>
                                <p class="appt-phone__rtl">
                                    <span x-text="template === 'clinic' ? 'يرجى الحضور في الموعد المحدد.' : 'يرجى الاستعداد في الموعد المحدد.'"></span><br>
                                    للاستفسار أو تغيير الموعد، يرجى التواصل مباشرة مع المعالج على <strong><bdi dir="ltr" x-text="previewPhone()"></bdi></strong>.
                                </p>
                                <p class="appt-phone__rtl">شكراً لكم،<br>فريق TheraLink</p>
                            </div>
                            <p class="appt-phone__footer">Automated message · <span lang="ar">رسالة تلقائية</span></p>
                        </div>
                        <div class="appt-phone__buttons" aria-label="Message buttons">
                            <div class="appt-phone__button" x-show="template === 'clinic'" data-preview-button="map">
                                <x-heroicon-o-arrow-top-right-on-square aria-hidden="true" />
                                Map · <span lang="ar">الخريطة</span>
                            </div>
                            <div class="appt-phone__button" data-preview-button="contact">
                                <x-heroicon-o-arrow-top-right-on-square aria-hidden="true" />
                                Therapist · <span lang="ar">المعالج</span>
                            </div>
                        </div>
                        @else
                        {{-- Clinic template: {{1}} patient, {{2}} date, {{3}} time, {{4}} therapist, {{5}} location, {{6}} phone --}}
                        <div class="appt-phone__bubble" x-show="template === 'clinic'">
                            <div x-show="lang === 'en'">
                            <p class="appt-phone__headline">Appointment Reminder</p>
                            <p>
                                Hello <span x-text="samplePatientName"></span>, this is a reminder that you have an appointment on
                                <span x-text="sampleAppointmentDate"></span> at <span x-text="sampleAppointmentTime"></span> with
                                <span x-text="previewTherapistName()"></span>.
                            </p>
                            <p>Location: <span x-text="previewLocationLine()"></span></p>
                            <p>Please arrive 15 minutes early.</p>
                            <p>For questions or rescheduling, call <span x-text="previewPhone()"></span>.</p>
                            <p>Thank you,<br>TheraLink Team</p>
                            </div>
                            <div x-show="lang === 'ar'" x-cloak>
                            <p class="appt-phone__rtl" dir="rtl">تذكير بالموعد</p>
                            <p class="appt-phone__rtl" dir="rtl">
                                مرحباً <span x-text="samplePatientName"></span>، هذا تذكير بأن لديك موعدًا يوم
                                <span x-text="sampleAppointmentDate"></span> الساعة <span x-text="sampleAppointmentTime"></span> مع
                                <span x-text="previewTherapistName()"></span>.
                            </p>
                            <p class="appt-phone__rtl" dir="rtl">الموقع: <span x-text="previewLocationLine()"></span></p>
                            <p class="appt-phone__rtl" dir="rtl">يرجى الحضور قبل 15 دقيقة من الموعد.</p>
                            <p class="appt-phone__rtl" dir="rtl">لأي استفسار أو لإعادة الجدولة، اتصل على <span x-text="previewPhone()"></span>.</p>
                            <p class="appt-phone__rtl" dir="rtl">شكرًا لك،<br>فريق TheraLink</p>
                            </div>
                        </div>

                        {{-- Private template: {{1}} patient, {{2}} date, {{3}} time, {{4}} therapist, {{5}} phone --}}
                        <div class="appt-phone__bubble" x-show="template === 'private'" x-cloak>
                            <div x-show="lang === 'en'">
                            <p>
                                Hello <span x-text="samplePatientName"></span>, this is a reminder that you have an appointment on
                                <span x-text="sampleAppointmentDate"></span> at <span x-text="sampleAppointmentTime"></span> with
                                <span x-text="previewTherapistName()"></span>.
                            </p>
                            <p>For questions or rescheduling, call <span x-text="previewPhone()"></span>.</p>
                            <p>Thank you,<br>TheraLink Team</p>
                            </div>
                            <div x-show="lang === 'ar'" x-cloak>
                            <p class="appt-phone__rtl" dir="rtl">
                                مرحباً <span x-text="samplePatientName"></span>، هذا تذكير بأن لديك موعدًا يوم
                                <span x-text="sampleAppointmentDate"></span> الساعة <span x-text="sampleAppointmentTime"></span> مع
                                <span x-text="previewTherapistName()"></span>.
                            </p>
                            <p class="appt-phone__rtl" dir="rtl">لأي استفسار أو لإعادة الجدولة، اتصل على <span x-text="previewPhone()"></span>.</p>
                            <p class="appt-phone__rtl" dir="rtl">شكرًا لك،<br>فريق TheraLink Team</p>
                            </div>
                        </div>
                        @endif
                    </div>
                </div>
                <div class="appt-phone__homebar" aria-hidden="true"></div>
            </div>
        </div>
    </div>
</div>
