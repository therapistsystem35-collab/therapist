@props([
    'therapistName' => 'Therapist',
])

<div class="appt-preview-grid">
    <div class="appt-reminder-preview" x-bind:class="{ 'appt-reminder-preview--private': template === 'private' }">
        <div class="appt-reminder-preview__header">
            <div>
                <p class="appt-reminder-preview__eyebrow">Template Variables</p>
                <h3 x-text="template === 'clinic' ? 'Clinic reminder' : 'Private reminder'"></h3>
            </div>
        </div>

        <div class="appt-preview-fields">
            <div class="tm-field">
                <label for="appointment-preview-address" class="tm-label">Location</label>
                <input
                    id="appointment-preview-address"
                    type="text"
                    class="tm-input @error('formPreviewLocation.address') is-invalid @enderror"
                    placeholder="Clinic address"
                    x-model="location"
                />
                @error('formPreviewLocation.address')
                    <span class="tm-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="tm-field">
                <label for="appointment-preview-phone" class="tm-label">Phone</label>
                <input
                    id="appointment-preview-phone"
                    type="text"
                    class="tm-input @error('formPreviewLocation.phone') is-invalid @enderror"
                    placeholder="Clinic phone"
                    x-model="phone"
                />
                @error('formPreviewLocation.phone')
                    <span class="tm-error">{{ $message }}</span>
                @enderror
            </div>
        </div>

        <dl class="appt-reminder-preview__vars">
            <div>
                <dt>@{{1}}</dt>
                <dd>x</dd>
            </div>
            <div>
                <dt>@{{2}}</dt>
                <dd>x</dd>
            </div>
            <div>
                <dt>@{{3}}</dt>
                <dd>{{ $therapistName }}</dd>
            </div>
            <template x-if="template === 'clinic'">
                <div>
                    <dt>@{{4}}</dt>
                    <dd x-text="value(location)"></dd>
                </div>
            </template>
            <div>
                <dt x-text="template === 'clinic' ? '@{{5}}' : '@{{4}}'"></dt>
                <dd x-text="value(phone)"></dd>
            </div>
        </dl>
    </div>

    <div class="appt-preview-stage">
        <div class="appt-phone-shell" aria-label="WhatsApp reminder phone preview">
            <div class="appt-phone">
                <div class="appt-phone__speaker" aria-hidden="true"></div>
                <div class="appt-phone__screen">
                    <div class="appt-phone__topbar">
                        <div class="appt-phone__avatar" aria-hidden="true">T</div>
                        <div>
                            <p>TheraLink</p>
                            <span>WhatsApp Business</span>
                        </div>
                    </div>

                    <div class="appt-phone__chat">
                        <div class="appt-phone__bubble" x-show="template === 'clinic'">
                            <p class="appt-phone__headline">Appointment Reminder</p>
                            <p>Hello x, this is a reminder that you have an appointment tomorrow at x with {{ $therapistName }}.</p>
                            <p>Location: <span x-text="value(location)"></span></p>
                            <p>Please arrive 15 minutes early.</p>
                            <p>For questions or rescheduling, call <span x-text="value(phone)"></span>.</p>
                            <p>Thank you,<br>TheraLink Team</p>
                            <hr>
                            <p class="appt-phone__rtl" dir="rtl">تذكير بالموعد</p>
                            <p class="appt-phone__rtl" dir="rtl">مرحباً x، هذا تذكير بأن لديك موعدًا غدًا الساعة x مع {{ $therapistName }}.</p>
                            <p class="appt-phone__rtl" dir="rtl">الموقع: <span x-text="value(location)"></span></p>
                            <p class="appt-phone__rtl" dir="rtl">يرجى الحضور قبل 15 دقيقة من الموعد.</p>
                            <p class="appt-phone__rtl" dir="rtl">لأي استفسار أو لإعادة الجدولة، اتصل على <span x-text="value(phone)"></span>.</p>
                            <p class="appt-phone__rtl" dir="rtl">شكرًا لك،<br>فريق TheraLink</p>
                        </div>

                        <div class="appt-phone__bubble" x-show="template === 'private'" x-cloak>
                            <p>Hello x, this is a reminder that you have an appointment tomorrow at x with {{ $therapistName }}.</p>
                            <p>For questions or rescheduling, call <span x-text="value(phone)"></span>.</p>
                            <p>Thank you,<br>TheraLink Team</p>
                            <hr>
                            <p class="appt-phone__rtl" dir="rtl">مرحباً x، هذا تذكير بأن لديك موعدًا غدًا الساعة x مع {{ $therapistName }}.</p>
                            <p class="appt-phone__rtl" dir="rtl">لأي استفسار أو لإعادة الجدولة، اتصل على <span x-text="value(phone)"></span>.</p>
                            <p class="appt-phone__rtl" dir="rtl">شكرًا لك،<br>فريق TheraLink Team</p>
                        </div>
                    </div>
                </div>
                <div class="appt-phone__homebar" aria-hidden="true"></div>
            </div>
        </div>
    </div>
</div>
