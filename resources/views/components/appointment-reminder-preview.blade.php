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
                    </div>
                </div>
                <div class="appt-phone__homebar" aria-hidden="true"></div>
            </div>
        </div>
    </div>
</div>
