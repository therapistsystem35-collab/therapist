import { useState, type ReactNode } from 'react';
import { SquareArrowOutUpRight } from 'lucide-react';
import { EmptyState } from '@/components/common/EmptyState';
import { MapPinIcon } from '@/components/common/icons';
import { Label } from '@/components/common/Label';
import { Select } from '@/components/common/Select';
import { SettingsCard } from '@/components/common/SettingsCard';
import { RadioPill, RadioPillGroup } from '@/components/ui/radio-pill-group';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { SettingsReminderPreview } from '../../../lib/api/physio/settings';

type Template = 'clinic' | 'private';

/**
 * The WhatsApp reminder as the patient sees it: one message, English half then Arabic half. The words are the approved Meta
 * templates (same text as Filament's appointment-reminder-preview), so they are not translated with the page. `draftName` is the
 * "Name on the message" field as typed; empty falls back to the saved name.
 */
function PhonePreview({ preview, locationId, template, draftName }: { preview: SettingsReminderPreview; locationId: string; template: Template; draftName: string }) {
  const location = preview.locations.find((row) => row.id === locationId) ?? preview.locations[0];
  const clinic = template === 'clinic';
  const therapist = draftName.trim() !== '' ? draftName.trim() : preview.therapist_name.trim() !== '' ? preview.therapist_name.trim() : t('physio.settings_reminders_tab.preview_therapist');
  const patient = t('physio.settings_reminders_tab.preview_patient');
  const address = location.location_line.trim();
  const phone = location.phone_line.trim();
  const p = 'mb-[0.55rem] text-[0.8125rem] leading-[1.42] last:mb-0';

  return (
    <div className="mx-auto grid w-full min-w-0 max-w-[36rem] place-items-start justify-items-center min-[1500px]:max-w-none">
      <div
        className="mt-1 grid w-full min-w-0 place-items-center rounded-[28px] bg-[#f8fafc] px-5 py-6 dark:bg-band max-[480px]:rounded-[20px] max-[480px]:p-3"
        aria-label={t('physio.settings_reminders_tab.phone_preview_label')}
      >
        <div className="relative flex min-h-[35rem] w-[min(100%,23rem)] flex-col overflow-hidden rounded-[42px] bg-[#111827] p-[10px] shadow-[0_28px_70px_rgba(15,23,42,0.28)] max-[1279px]:min-h-[31rem] max-[1279px]:w-[min(100%,20rem)] max-[480px]:min-h-[28rem] max-[480px]:w-[min(100%,17.5rem)] max-[480px]:rounded-[34px] max-[480px]:p-2">
          <div className="absolute start-1/2 top-[calc(10px+0.55rem)] z-[3] h-[0.34rem] w-20 -translate-x-1/2 rounded-full bg-[#263244] rtl:translate-x-1/2 max-[480px]:top-[calc(8px+0.55rem)]" aria-hidden="true" />
          <div className="relative isolate z-[1] flex min-h-0 flex-1 flex-col overflow-hidden rounded-[32px] bg-[radial-gradient(circle_at_20%_8%,rgba(255,255,255,0.85),transparent_24%),linear-gradient(155deg,#f8fafc_0%,#eef2f7_100%)] max-[480px]:rounded-[26px]">
            <div className="flex items-center gap-[0.65rem] overflow-hidden rounded-t-[32px] border-b border-[rgba(15,23,42,0.08)] bg-white/70 px-4 pb-[0.85rem] pt-[2.1rem] backdrop-blur-[14px] max-[480px]:rounded-t-[26px] max-[480px]:pt-7">
              <div className="grid size-[2.1rem] shrink-0 place-items-center overflow-hidden rounded-full border border-[rgba(15,23,42,0.12)] bg-black" aria-hidden="true">
                <img src="/Images/icon.png" alt="" width={34} height={34} loading="lazy" decoding="async" className="block size-full rounded-full object-cover object-center" />
              </div>
              <div>
                <p className="m-0 text-[0.9rem] font-black text-[#0f172a]">TheraLink</p>
                <span className="m-0 block text-xs font-bold text-[#64748b]">WhatsApp Business</span>
              </div>
            </div>

            <div className="min-h-0 flex-1 overflow-auto px-[0.8rem] pb-6 pt-4">
              <div className="ms-auto max-w-[92%] rounded-[18px] rounded-ee-[4px] bg-[#dcf8c6] px-[0.9rem] py-[0.85rem] text-[#1f2937] [overflow-wrap:anywhere] shadow-[0_8px_18px_rgba(15,23,42,0.12)] max-[480px]:max-w-[96%]" data-preview-message>
                <div dir="ltr">
                  <p className={`${p} font-black`}>
                    Appointment Reminder · <span lang="ar">تذكير بالموعد</span>
                  </p>
                  <p className={p}>
                    Hello <strong className="font-extrabold">{patient}</strong>, this is a reminder that you have an appointment on <strong className="font-extrabold">{preview.sample_date}</strong> at{' '}
                    <strong className="font-extrabold">{preview.sample_time}</strong> with <strong className="font-extrabold">{therapist}</strong>.
                  </p>
                  {clinic ? (
                    <p className={p}>
                      📍 Location: <strong className="font-extrabold">{address}</strong>
                    </p>
                  ) : null}
                  <p className={p}>
                    {clinic ? 'Please arrive on time.' : 'Please be ready on time.'}
                    <br />
                    For questions or rescheduling, contact your therapist directly at <strong className="font-extrabold">{phone}</strong>.
                  </p>
                  <p className="mb-[0.55rem] text-[0.8125rem] leading-[1.42]" aria-hidden="true">━━━━━━━━━━</p>
                </div>
                <div dir="rtl" lang="ar">
                  <p className={p}>
                    مرحباً <strong className="font-extrabold"><bdi>{patient}</bdi></strong>، نذكّرك بموعدك يوم <strong className="font-extrabold"><bdi>{preview.sample_date_ar}</bdi></strong> الساعة{' '}
                    <strong className="font-extrabold"><bdi>{preview.sample_time_ar}</bdi></strong> مع <strong className="font-extrabold"><bdi>{therapist}</bdi></strong>.
                  </p>
                  {clinic ? (
                    <p className={p}>
                      📍 المكان: <strong className="font-extrabold"><bdi>{address}</bdi></strong>
                    </p>
                  ) : null}
                  <p className={p}>
                    {clinic ? 'يرجى الحضور في الموعد المحدد.' : 'يرجى الاستعداد في الموعد المحدد.'}
                    <br />
                    للاستفسار أو تغيير الموعد، يرجى التواصل مباشرة مع المعالج على <strong className="font-extrabold"><bdi dir="ltr">{phone}</bdi></strong>.
                  </p>
                  <p className={p}>
                    شكراً لكم،
                    <br />
                    فريق TheraLink
                  </p>
                </div>
                <p dir="ltr" className="mb-0 mt-[0.4rem] text-[0.72rem] leading-[1.42] text-[#475569]">
                  Automated message · <span lang="ar">رسالة تلقائية</span>
                </p>
              </div>
              <div className="ms-auto mt-[2px] grid max-w-[92%] gap-[2px] max-[480px]:max-w-[96%]" aria-label={t('physio.settings_reminders_tab.message_buttons')}>
                {clinic ? <PhoneButton data-preview-button="map">Map · <span lang="ar">الخريطة</span></PhoneButton> : null}
                <PhoneButton data-preview-button="contact">Therapist · <span lang="ar">المعالج</span></PhoneButton>
              </div>
            </div>
          </div>
          <div className="absolute start-1/2 bottom-[calc(10px+0.48rem)] z-[3] h-[0.28rem] w-24 -translate-x-1/2 rounded-full bg-white/35 rtl:translate-x-1/2 max-[480px]:bottom-[calc(8px+0.48rem)]" aria-hidden="true" />
        </div>
      </div>
    </div>
  );
}

function PhoneButton({ children, ...rest }: { children: ReactNode; 'data-preview-button': string }) {
  return (
    <div dir="ltr" className="flex items-center justify-center gap-[0.35rem] rounded-[10px] bg-white px-3 py-[0.55rem] text-[0.8125rem] font-bold text-[#0369a1] shadow-[0_2px_6px_rgba(15,23,42,0.08)]" {...rest}>
      <SquareArrowOutUpRight className="size-[0.95rem] flex-none" aria-hidden="true" />
      <span>{children}</span>
    </div>
  );
}

/** The Preview card beside the reminders card: location select, Clinic / Private toggle and the phone. */
export function RemindersPreview({ preview, draftName }: { preview: SettingsReminderPreview; draftName: string }) {
  const { dir } = useLocale();
  const [locationId, setLocationId] = useState(preview.locations[0]?.id ?? '');
  const [template, setTemplate] = useState<Template>('clinic');
  const hasLocations = preview.locations.length > 0;

  return (
    <SettingsCard layout="stacked" title={t('physio.settings_reminders_tab.preview')}>
      {hasLocations ? (
        <div className="mb-1 flex flex-wrap items-end justify-between gap-4 border-b border-[#e8eef3] px-[0.15rem] pb-[1.15rem] dark:border-border max-[640px]:flex-col max-[640px]:items-stretch">
          <div className="grid min-w-0 flex-[1_1_12rem] content-start gap-[0.35rem] max-[640px]:flex-auto">
            <Label htmlFor="reminder-preview-location"><span className="text-[0.8125rem] font-semibold text-foreground">{t('physio.settings_reminders_tab.preview_location')}</span></Label>
            <Select id="reminder-preview-location" value={locationId} onChange={(event) => setLocationId(event.target.value)}>
              {preview.locations.map((row) => (
                <option key={row.id} value={row.id}>{row.name}</option>
              ))}
            </Select>
          </div>
          <RadioPillGroup
            dir={dir}
            aria-label={t('physio.settings_reminders_tab.reminder_template_preview')}
            value={template}
            onValueChange={(value) => setTemplate(value === 'private' ? 'private' : 'clinic')}
            className="inline-flex w-auto shrink-0 items-center gap-1 bg-band max-[640px]:w-full max-[640px]:justify-center"
          >
            <RadioPill value="clinic" className="min-h-10 px-[0.9rem] py-[0.58rem] text-[0.8125rem] font-extrabold leading-none max-[640px]:flex-1">{t('physio.settings_reminders_tab.template_clinic')}</RadioPill>
            <RadioPill value="private" className="min-h-10 px-[0.9rem] py-[0.58rem] text-[0.8125rem] font-extrabold leading-none max-[640px]:flex-1">{t('physio.settings_reminders_tab.template_private')}</RadioPill>
          </RadioPillGroup>
        </div>
      ) : null}
      {hasLocations ? (
        <div className="grid gap-5 pt-[0.35rem]">
          <p className="m-0 mx-auto mb-1 w-full max-w-[36rem] text-center text-sm text-muted-foreground">{t('physio.settings_reminders_tab.patients_receive_both_languages')}</p>
          <PhonePreview preview={preview} locationId={locationId} template={template} draftName={draftName} />
        </div>
      ) : (
        <EmptyState title={t('physio.settings_reminders_tab.add_a_clinic_location_to_preview')} icon={MapPinIcon} size="compact" appearance="physio" />
      )}
    </SettingsCard>
  );
}
