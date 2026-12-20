import { BellIcon, PaletteIcon } from '@/components/common/icons';
import { useId } from 'react';
import { t } from '@/lib/i18n/t';
import { PatientLocaleToggle } from '@/shells/patient/PatientLocaleToggle';
import { ProfileThemeSelect } from './ProfileThemeSelect';

export function RemindersCard({ enabled, disabled, onToggle }: { enabled: boolean; disabled: boolean; onToggle: (enabled: boolean) => void }) {
  const titleId = useId();
  return (
    <button
      type="button"
      role="switch"
      className="pt-setting"
      aria-checked={enabled}
      aria-labelledby={titleId}
      aria-describedby={titleId + '-hint'}
      disabled={disabled}
      data-pt="switch"
      onClick={() => onToggle(!enabled)}
    >
      <span className="pt-setting-icon pt-setting-mint">
        <BellIcon />
      </span>
      <span>
        <strong id={titleId}>{t('patient.profile_page.appointment_reminders')}</strong>
        <small id={titleId + '-hint'}>{t('patient.settings.whatsapp')}</small>
      </span>
      <span className="pt-reminder-switch" aria-hidden="true" />
    </button>
  );
}

export function AppearanceCard() {
  return (
    <>
      <PatientLocaleToggle inProfile />
      <label className="pt-setting pt-setting-choice">
        <span className="pt-setting-icon">
          <PaletteIcon />
        </span>
        <strong>{t('patient.profile_page.appearance')}</strong>
        <ProfileThemeSelect />
      </label>
    </>
  );
}
