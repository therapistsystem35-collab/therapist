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
                        <div class="appt-phone__bubble" x-show="template === 'clinic'">
                            <p class="appt-phone__headline">Appointment Reminder</p>
                            <p>Hello x, this is a reminder that you have an appointment tomorrow at x with <span x-text="value(therapistName)"></span>.</p>
                            <p>Location: <span x-text="value(formattedLocation())"></span></p>
                            <p>Please arrive 15 minutes early.</p>
                            <p>For questions or rescheduling, call <span x-text="value(phone)"></span>.</p>
                            <p>Thank you,<br>TheraLink Team</p>
                            <hr>
                            <p class="appt-phone__rtl" dir="rtl">تذكير بالموعد</p>
                            <p class="appt-phone__rtl" dir="rtl">مرحباً x، هذا تذكير بأن لديك موعدًا غدًا الساعة x مع <span x-text="value(therapistName)"></span>.</p>
                            <p class="appt-phone__rtl" dir="rtl">الموقع: <span x-text="value(formattedLocation())"></span></p>
                            <p class="appt-phone__rtl" dir="rtl">يرجى الحضور قبل 15 دقيقة من الموعد.</p>
                            <p class="appt-phone__rtl" dir="rtl">لأي استفسار أو لإعادة الجدولة، اتصل على <span x-text="value(phone)"></span>.</p>
                            <p class="appt-phone__rtl" dir="rtl">شكرًا لك،<br>فريق TheraLink</p>
                        </div>

                        <div class="appt-phone__bubble" x-show="template === 'private'" x-cloak>
                            <p>Hello x, this is a reminder that you have an appointment tomorrow at x with <span x-text="value(therapistName)"></span>.</p>
                            <p>For questions or rescheduling, call <span x-text="value(phone)"></span>.</p>
                            <p>Thank you,<br>TheraLink Team</p>
                            <hr>
                            <p class="appt-phone__rtl" dir="rtl">مرحباً x، هذا تذكير بأن لديك موعدًا غدًا الساعة x مع <span x-text="value(therapistName)"></span>.</p>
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
