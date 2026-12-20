# Patient panel Arabic strings

Values translated in `lang/ar/patient.php` (192) and `lang/ar/portal.php` (24). Whitespace at the start or end of a value is intentional (the SPA concatenates fragments) and shown as `␠`. `lang/ar/booking_portal.php` and `lang/ar/account.php` needed no change (see notes).

## Term choices and notes

- therapist = المعالج / معالجك, case = الحالة, session = الجلسة, approve = موافقة, decline = رفض, appointment = موعد, exercises = التمارين, profile = الملف الشخصي. Counted stat labels use the indefinite form (معالج / معالجون).
- Middle name = اسم الأب (Lebanese usage); change to الاسم الأوسط if preferred.
- case_detail_page.feedback = التعليقات (unsure what the English field holds).
- Fragment keys: `home_page.s_account` and `profile_page.s_profile` are empty in Arabic because the title now carries the whole phrase (name follows the colon). `shell_patient_shell.theralink` and `profile_page.you_example_com` stay Latin on purpose.
- The phone-example hint (`add_a_complete_patient_phone_number_e_g`) no longer embeds an example number.
- Plurals: the SPA translator supports Laravel ranges and a 6-form pipe list for Arabic. No key in patient.php or booking_portal.php uses plural syntax, so none was changed. The patient pages hard-code English in TSX: `HomePage.tsx` `N cases on record` template, `CaseDetailPage.tsx` `plural(..., 'Session') recorded` and `' · Latest'`, and `ProfilePage.tsx` `'this profile'`. They need keys (with `|` plural forms) in a code change.
- Portal keys translated are the ones the patient shell uses (shell, account menu, mobile nav, theme selector, page search) plus the public exercise share page. Physio-only portal keys (attachments, exercise detail fields, global popups) were left alone. `account.auth_pages.*` (login/activation, 19 English copies) were not translated because no patient page or shell uses them.

## lang/ar/patient.php (192)

### book_appointment_page

| key | English | Arabic |
|---|---|---|
| book_an_appointment | `Book an appointment` | `حجز موعد` |
| available_times | `Available times` | `الأوقات المتاحة` |
| book_appointment | `Book appointment` | `احجز الموعد` |
| home | `Home` | `الرئيسية` |
| back_to_your_treatment | `Back to your treatment` | `العودة إلى علاجك` |
| choose_a_time_with_your_therapist | `Choose a time with your therapist.` | `اختر وقتاً مع معالجك.` |
| cancel_appointment | `Cancel appointment` | `إلغاء الموعد` |
| cancel_request | `Cancel request` | `إلغاء الطلب` |
| cancelling | `Cancelling…` | `جارٍ الإلغاء…` |

### case_detail_page

| key | English | Arabic |
|---|---|---|
| pain | `Pain:␠` | `الألم:␠` |
| session | `Session␠` | `الجلسة␠` |
| back_to_treatment_cases | `Back to treatment cases` | `العودة إلى حالات العلاج` |
| download_full_case_report_pdf | `Download full case report PDF` | `تنزيل تقرير الحالة الكامل (PDF)` |
| download_case_report | `Download case report` | `تنزيل تقرير الحالة` |
| latest_session | `Latest session` | `آخر جلسة` |
| pain_progression | `Pain progression` | `تطوّر الألم` |
| before_and_after_pain_levels_across_sessions | `Before and after pain levels across sessions` | `مستوى الألم قبل الجلسات وبعدها` |
| pain_levels_before_and_after_across_your | `Pain levels before and after across your treatment sessions` | `مستوى الألم قبل جلسات علاجك وبعدها` |
| session_history | `Session history` | `سجل الجلسات` |
| no_sessions_yet | `No sessions yet` | `لا توجد جلسات بعد` |
| sessions_for_this_case_will_appear_here_once | `Sessions for this case will appear here once your therapist logs them.` | `ستظهر جلسات هذه الحالة هنا بعد أن يسجّلها معالجك.` |
| session_exercises | `Session exercises` | `تمارين الجلسة` |
| select_a_session | `Select a session` | `اختر جلسة` |
| choose_exercises_on_a_session_row_to_load | `Choose Exercises on a session row to load details.` | `اضغط على «التمارين» في سطر الجلسة لعرض التفاصيل.` |
| no_exercises_yet | `No exercises yet` | `لا توجد تمارين بعد` |
| no_exercises_recorded_for_this_session | `No exercises recorded for this session.` | `لا توجد تمارين مسجّلة لهذه الجلسة.` |
| watch_video | `Watch video` | `مشاهدة الفيديو` |
| close | `Close` | `إغلاق` |
| session_actions | `Session actions` | `إجراءات الجلسة` |
| view_report | `View report` | `عرض التقرير` |
| download_pdf | `Download PDF` | `تنزيل PDF` |
| exercises | `Exercises` | `التمارين` |
| pain_before | `Pain before` | `الألم قبل الجلسة` |
| pain_after | `Pain after` | `الألم بعد الجلسة` |
| export_already_in_progress | `Export already in progress` | `عملية التصدير قيد التنفيذ بالفعل` |
| case | `Case` | `الحالة` |
| home | `Home` | `الرئيسية` |
| therapist | `Therapist` | `المعالج` |
| date | `Date` | `التاريخ` |
| duration | `Duration` | `المدة` |
| payment | `Payment` | `الدفع` |
| paid | `Paid` | `مدفوعة` |
| not_paid | `Not paid` | `غير مدفوعة` |
| actions | `Actions` | `الإجراءات` |
| active | `Active` | `نشطة` |
| on_hold | `On hold` | `معلّقة` |
| closed | `Closed` | `مغلقة` |
| newest_shown_sessions_of_total_sessions | `Newest :shown_sessions of :total_sessions` | `الأحدث :shown_sessions من أصل :total_sessions` |
| newest_first | `Newest first` | `الأحدث أولاً` |
| session_ordinalvalue | `Session :ordinal:value` | `الجلسة :ordinal:value` |
| sets_reps_and_attachments_for_this_session | `Sets, reps, and attachments for this session.` | `المجموعات والتكرارات والمرفقات الخاصة بهذه الجلسة.` |
| session_2 | `Session` | `الجلسة` |
| session_notes | `Session notes` | `ملاحظات الجلسة` |
| feedback | `Feedback` | `التعليقات` |
| treatment | `Treatment` | `العلاج` |
| sets | `Sets` | `المجموعات` |
| repetitions | `Repetitions` | `التكرارات` |
| duration_sec | `Duration (sec)` | `المدة (ثانية)` |
| weight_kg | `Weight (kg)` | `الوزن (كغ)` |
| equipment | `Equipment` | `المعدات` |
| notes | `Notes` | `ملاحظات` |

### home_page

| key | English | Arabic |
|---|---|---|
| viewing | `Viewing:` | `أنت تعرض حساب:` |
| s_account | `’s account` | (empty) |
| care_team_notices | `Care team notices` | `إشعارات فريق الرعاية` |
| dismiss_notice | `Dismiss notice` | `إخفاء الإشعار` |
| got_it | `Got it` | `حسناً` |
| your_treatment | `Your treatment` | `علاجك` |
| book_an_appointment | `Book an appointment` | `حجز موعد` |
| with_active_care | `With active care` | `رعاية نشطة` |
| files | `Files` | `الملفات` |
| your_care_team | `␠Your care team` | `␠فريق رعايتك` |
| no_reports_yet | `No reports yet` | `لا توجد تقارير بعد` |
| your_therapist_hasn_t_shared_any_reports | `Your therapist hasn't shared any reports with you yet. Reports will appear here once they're available.` | `لم يشارك معالجك أي تقارير معك بعد. ستظهر التقارير هنا عند توفّرها.` |
| waiting_for_therapist | `Waiting for therapist` | `بانتظار المعالج` |
| active | `Active` | `نشط` |
| inactive | `Inactive` | `غير نشط` |
| access_approved | `Access approved` | `تمت الموافقة على الوصول` |
| pending_approval | `Pending approval` | `بانتظار الموافقة` |
| access_declined | `Access declined` | `تم رفض الوصول` |
| phone | `Phone:␠` | `الهاتف:␠` |
| email | `Email:␠` | `البريد الإلكتروني:␠` |
| no_records_yet | `No records yet` | `لا توجد سجلات بعد` |
| cases_and_shared_reports_will_appear_here | `Cases and shared reports will appear here once your therapist adds them.` | `ستظهر الحالات والتقارير المشاركة هنا بعد أن يضيفها معالجك.` |
| decline | `Decline` | `رفض` |
| approve | `Approve` | `موافقة` |
| expired | `Expired` | `منتهي الصلاحية` |
| awaiting_access | `Awaiting access` | `بانتظار الوصول` |
| unavailable | `Unavailable` | `غير متاح` |
| home | `Home` | `الرئيسية` |
| reports_access_approved | `Reports access approved` | `تمت الموافقة على الوصول إلى التقارير` |
| reports_access_declined | `Reports access declined` | `تم رفض الوصول إلى التقارير` |
| reports_from_this_therapist_will_not_appear_in | `Reports from this therapist will not appear in your portal.` | `لن تظهر تقارير هذا المعالج في بوابتك.` |
| follow_your_care_review_your_sessions_and_find | `Follow your care, review your sessions, and find your exercises.` | `تابع رعايتك، وراجع جلساتك، واعثر على تمارينك.` |
| therapist | `Therapist` | `معالج` |
| therapists | `Therapists` | `معالجون` |
| view_treatment_cases_with_name | `View treatment cases with :name` | `عرض حالات العلاج مع :name` |
| view_past_record_for_name | `View past record for :name` | `عرض السجل السابق لدى :name` |
| view_treatment | `View treatment` | `عرض العلاج` |
| view_past_record | `View past record` | `عرض السجل السابق` |
| 1_case_on_record | `1 case on record` | `حالة واحدة مسجّلة` |

### profile_page

| key | English | Arabic |
|---|---|---|
| editing | `Editing:` | `تعديل الملف الشخصي:` |
| s_profile | `’s profile` | (empty) |
| profile | `Profile` | `الملف الشخصي` |
| whose_profile_are_you_editing | `Whose profile are you editing?` | `أيّ ملف شخصي تريد تعديله؟` |
| identity_contact | `Identity & Contact` | `الهوية ومعلومات التواصل` |
| first_name | `First name` | `الاسم الأول` |
| last_name | `Last name` | `اسم العائلة` |
| middle_name | `Middle name` | `اسم الأب` |
| date_of_birth | `Date of birth` | `تاريخ الميلاد` |
| gender | `Gender` | `الجنس` |
| select | `— Select —` | `— اختر —` |
| male | `Male` | `ذكر` |
| female | `Female` | `أنثى` |
| email | `Email` | `البريد الإلكتروني` |
| nationality | `Nationality` | `الجنسية` |
| blood_type | `Blood type` | `فصيلة الدم` |
| address | `Address` | `العنوان` |
| e_g_tripoli_mina_district_corniche_st | `e.g. Tripoli, Mina District, Corniche St, Building Nour, Floor 2` | `مثال: طرابلس، منطقة الميناء، شارع الكورنيش، بناية نور، الطابق 2` |
| save_changes | `Save changes` | `حفظ التغييرات` |
| change_password | `Change Password` | `تغيير كلمة المرور` |
| current_password | `Current password` | `كلمة المرور الحالية` |
| enter_current_password | `Enter current password` | `أدخل كلمة المرور الحالية` |
| new_password | `New password` | `كلمة المرور الجديدة` |
| enter_new_password | `Enter new password` | `أدخل كلمة المرور الجديدة` |
| confirm_new_password | `Confirm new password` | `تأكيد كلمة المرور الجديدة` |
| repeat_new_password | `Repeat new password` | `أعد إدخال كلمة المرور الجديدة` |
| update_password | `Update password` | `تحديث كلمة المرور` |
| appointment_reminders | `Appointment reminders` | `تذكيرات المواعيد` |
| get_a_whatsapp_message_before_each | `Get a WhatsApp message before each appointment.` | `احصل على رسالة واتساب قبل كل موعد.` |
| reminders | `Reminders` | `التذكيرات` |
| appearance | `Appearance` | `المظهر` |
| choose_a_comfortable_theme_for_your_account | `Choose a comfortable theme for your account.` | `اختر مظهراً مريحاً لحسابك.` |
| guardian_access | `Guardian access` | `وصول الوصي` |
| end_my_access_to_this_profile | `End my access to this profile` | `إنهاء وصولي إلى هذا الملف الشخصي` |
| add_a_complete_patient_phone_number_e_g | `Add a complete patient phone number (e.g. +96170123456) above to enable this action.` | `أضف رقم هاتف المريض كاملاً مع رمز الدولة في الحقل أعلاه لتفعيل هذا الإجراء.` |
| transfer_portal_login | `Transfer portal login?` | `نقل تسجيل الدخول إلى البوابة؟` |
| are_you_sure_you_want_to_add_this_phone | `Are you sure you want to add this phone number? This will move portal login to␠` | `هل أنت متأكد من إضافة رقم الهاتف هذا؟ سينتقل تسجيل الدخول إلى البوابة إلى الرقم␠` |
| and_you_will_no_longer_be_able_to_log_in | `␠and you will no longer be able to log in with` | `␠ولن تتمكن بعد ذلك من تسجيل الدخول بالرقم` |
| show | `Show` | `إظهار` |
| no_changes_to_save | `No changes to save.` | `لا توجد تغييرات للحفظ.` |
| profile_updated | `Profile updated` | `تم تحديث الملف الشخصي` |
| confirm_the_phone_transfer_to_finish_moving_portal | `Confirm the phone transfer to finish moving portal login to the patient.` | `أكّد نقل رقم الهاتف لإتمام نقل تسجيل الدخول إلى بوابة المريض.` |
| profile_updated_successfully | `Profile updated successfully.` | `تم تحديث الملف الشخصي بنجاح.` |
| profile_could_not_be_saved | `Profile could not be saved.` | `تعذّر حفظ الملف الشخصي.` |
| password_updated_successfully | `Password updated successfully.` | `تم تحديث كلمة المرور بنجاح.` |
| password_could_not_be_updated | `Password could not be updated.` | `تعذّر تحديث كلمة المرور.` |
| appointment_reminders_are_on | `Appointment reminders are on.` | `تذكيرات المواعيد مفعّلة.` |
| appointment_reminders_are_off | `Appointment reminders are off.` | `تذكيرات المواعيد متوقفة.` |
| reminders_could_not_be_updated | `Reminders could not be updated.` | `تعذّر تحديث التذكيرات.` |
| access_transferred | `Access transferred` | `تم نقل الوصول` |
| portal_access_has_moved_to_the_patient_s | `Portal access has moved to the patient's phone number. They will receive a WhatsApp activation link.` | `انتقل الوصول إلى البوابة إلى رقم هاتف المريض. سيصله رابط التفعيل عبر واتساب.` |
| access_could_not_be_transferred | `Access could not be transferred.` | `تعذّر نقل الوصول.` |
| manage_your_identity_contact_details_and_account_password | `Manage your identity, contact details, and account password.` | `أدِر بياناتك الشخصية ومعلومات التواصل وكلمة مرور حسابك.` |
| your_account | `␠Your account` | `␠حسابك` |
| managed_profile | `␠Managed profile` | `␠ملف شخصي مُدار` |
| selected | `␠(selected)` | `␠(محدد)` |
| update_your_name_contact_details_nationality_and_address | `Update your name, contact details, nationality, and address` | `حدّث اسمك ومعلومات التواصل والجنسية والعنوان` |
| tap_to_expand | `Tap to expand` | `اضغط للتوسيع` |
| collapse | `Collapse` | `طيّ` |
| expand | `Expand` | `توسيع` |
| phone_optional | `Phone (optional)` | `الهاتف (اختياري)` |
| phone | `Phone` | `الهاتف` |
| town_district_caza_street_building_floor | `Town · District / Caza · Street · Building · Floor` | `البلدة · المنطقة / القضاء · الشارع · البناية · الطابق` |
| saving | `Saving…` | `جارٍ الحفظ…` |
| update_your_account_password | `Update your account password` | `حدّث كلمة مرور حسابك` |
| updating | `Updating…` | `جارٍ التحديث…` |
| to_end_your_access_to_value_s_account | `To end your access to :value's account, first enter their phone number in the form above. Portal login will move to that number and they will receive a WhatsApp activation link.` | `لإنهاء وصولك إلى حساب :value، أدخل رقم هاتفه في النموذج أعلاه أولاً. سينتقل تسجيل الدخول إلى البوابة إلى ذلك الرقم، وسيصله رابط التفعيل عبر واتساب.` |
| confirm_transfer | `Confirm transfer` | `تأكيد النقل` |
| transferring | `Transferring…` | `جارٍ النقل…` |

### therapist_detail_page

| key | English | Arabic |
|---|---|---|
| back_to_your_treatment | `Back to your treatment` | `العودة إلى علاجك` |
| access_approved | `Access approved` | `تمت الموافقة على الوصول` |
| file_number | `File number␠` | `رقم الملف␠` |
| contact_therapist | `Contact therapist` | `التواصل مع المعالج` |
| treatment_cases | `Treatment cases` | `حالات العلاج` |
| no_cases_yet | `No cases yet` | `لا توجد حالات بعد` |
| cases_opened_by_your_therapist_will_appear | `Cases opened by your therapist will appear here.` | `ستظهر هنا الحالات التي يفتحها معالجك.` |
| view_sessions_progress | `View sessions & progress` | `عرض الجلسات والتقدّم` |
| latest_session | `Latest session:␠` | `آخر جلسة:␠` |
| therapist | `Therapist` | `المعالج` |
| home | `Home` | `الرئيسية` |
| active_treatment | `Active treatment` | `علاج نشط` |
| past_treatment | `Past treatment` | `علاج سابق` |
| phone | `Phone` | `الهاتف` |
| email | `Email` | `البريد الإلكتروني` |
| active | `Active` | `نشط` |
| inactive | `Inactive` | `غير نشط` |
| on_hold | `On hold` | `معلّق` |
| closed | `Closed` | `مغلق` |
| since_value | `Since :value` | `منذ :value` |
| closed_value | `Closed :value` | `أُغلقت بتاريخ :value` |

### shell_patient_shell

| key | English | Arabic |
|---|---|---|
| your_treatment_portal | `Your treatment portal` | `بوابة علاجك` |
| profile_appearance | `Profile & appearance` | `الملف الشخصي والمظهر` |

## lang/ar/portal.php (24)

### pages_public_exercise_share_page

| key | English | Arabic |
|---|---|---|
| save_to_phone | `Save to phone` | `حفظ على الهاتف` |
| your_therapist_will_show_you_how_to_do_this | `Your therapist will show you how to do this one.` | `سيوضّح لك معالجك كيفية أداء هذا التمرين.` |
| how_to_do_it | `How to do it` | `طريقة الأداء` |
| if_pain_gets_worse_stop_and_call_your | `If pain gets worse, stop and call your therapist.` | `إذا ازداد الألم، توقّف واتصل بمعالجك.` |

### pages_shared_exercises_exercise_cover

| key | English | Arabic |
|---|---|---|
| no_cover_image | `No cover image` | `لا توجد صورة غلاف` |

### shells_shared_account_menu

| key | English | Arabic |
|---|---|---|
| account_menu | `Account menu` | `قائمة الحساب` |
| sign_out | `Sign out` | `تسجيل الخروج` |

### shells_shared_mobile_nav

| key | English | Arabic |
|---|---|---|
| mobile_navigation | `Mobile navigation` | `قائمة التنقل` |
| more | `More` | `المزيد` |
| sign_out | `Sign out` | `تسجيل الخروج` |

### shells_shared_panel_page_search

| key | English | Arabic |
|---|---|---|
| search_pages | `Search pages…` | `ابحث في الصفحات…` |
| search_pages_2 | `Search pages` | `ابحث في الصفحات` |

### shells_shared_sidebar_account_footer

| key | English | Arabic |
|---|---|---|
| sign_out | `Sign out` | `تسجيل الخروج` |

### shells_shared_sidebar_nav_groups

| key | English | Arabic |
|---|---|---|
| upgrading | `Upgrading` | `جارٍ الترقية` |

### shells_shared_theme_selector

| key | English | Arabic |
|---|---|---|
| panel_theme | `Panel theme` | `مظهر اللوحة` |
| theme | `Theme` | `المظهر` |

### patient_shell

| key | English | Arabic |
|---|---|---|
| treatment | `Treatment` | `العلاج` |

### shared_panel_page_search

| key | English | Arabic |
|---|---|---|
| no_pages_match_try_a_different_search_term | `No pages match. Try a different search term.` | `لا توجد صفحات مطابقة. جرّب كلمة بحث مختلفة.` |

### shared_theme_selector

| key | English | Arabic |
|---|---|---|
| system | `System` | `النظام` |
| light | `Light` | `فاتح` |
| dark | `Dark` | `داكن` |
| colored | `Colored` | `ملوّن` |
| theme_save_failed | `Theme save failed` | `تعذّر حفظ المظهر` |
| something_went_wrong_while_saving_your_theme_please | `Something went wrong while saving your theme. Please try again.` | `حدث خطأ أثناء حفظ المظهر. يرجى المحاولة مرة أخرى.` |
