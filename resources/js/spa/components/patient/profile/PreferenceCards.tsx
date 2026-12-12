import { useId } from 'react';
import { t } from '@/lib/i18n/t';
import { ProfileThemeSelect } from './ProfileThemeSelect';
import { profileAppearanceCardClass, profileHintClass, profileRemindersCardClass, profileSectionTitleClass, profileSwitchClass, profileSwitchKnobClass } from './profileClasses';

/** The WhatsApp appointment-reminders switch. */
export function RemindersCard({ enabled, disabled, onToggle }: { enabled: boolean; disabled: boolean; onToggle: (enabled: boolean) => void }) {
  const titleId = useId();
  return (
    <section className={profileRemindersCardClass} aria-labelledby={titleId} data-pt="reminders-card">
      <div className="min-w-0">
        <h2 id={titleId} className={profileSectionTitleClass} data-pt="section-title">
          {t('patient.profile_page.appointment_reminders')}
        </h2>
        <p className={profileHintClass}>{t('patient.profile_page.get_a_whatsapp_message_before_each')}</p>
      </div>
      <button type="button" role="switch" className={profileSwitchClass} aria-checked={enabled} aria-labelledby={titleId} disabled={disabled} data-pt="switch" onClick={() => onToggle(!enabled)}>
        <span className={profileSwitchKnobClass} aria-hidden="true" />
      </button>
    </section>
  );
}

/** The Theme dropdown (Colored, White, Dark). */
export function AppearanceCard() {
  return (
    <section className={profileAppearanceCardClass} aria-labelledby="pt-appearance-title">
      <div>
        <h2 id="pt-appearance-title" className={profileSectionTitleClass} data-pt="section-title">
          {t('patient.profile_page.appearance')}
        </h2>
        <p className={profileHintClass}>{t('patient.profile_page.choose_a_comfortable_theme_for_your_account')}</p>
      </div>
      <ProfileThemeSelect />
    </section>
  );
}
