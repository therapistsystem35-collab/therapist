import { LockGlyph } from '@/components/common/icons/custom/PatientProfileIcons';
import { t } from '@/lib/i18n/t';
import { PasswordField } from './PasswordField';
import { ProfileCard, SubmitButton } from './ProfileCard';
import { profileActionsClass, profileFormClass, profileGridClass } from './profileClasses';
import { usePasswordForm } from './usePasswordForm';

/** The collapsible "Change password" card: current, new and repeated password. */
export function PasswordCard() {
  const form = usePasswordForm();
  return (
    <div className="mt-0" id="change-password" data-pt="password-card">
      <ProfileCard
        bodyId="pt-prof-password-body"
        icon={<LockGlyph size={22} />}
        title={t('patient.profile_page.change_password')}
        open={form.open}
        onToggle={form.toggle}
      >
        <form className={profileFormClass} onSubmit={form.submit}>
          <div className={profileGridClass}>
            <PasswordField
              id="current_password"
              label={t('patient.profile_page.current_password')}
              value={form.current}
              onChange={form.setCurrent}
              error={form.errors.current_password}
              placeholder={t('patient.profile_page.enter_current_password')}
              autoComplete="current-password"
            />
            <PasswordField
              id="new_password"
              label={t('patient.profile_page.new_password')}
              value={form.next}
              onChange={form.setNext}
              error={form.errors.password}
              placeholder={t('patient.profile_page.enter_new_password')}
              autoComplete="new-password"
            />
            <PasswordField
              id="new_password_confirmation"
              label={t('patient.profile_page.confirm_new_password')}
              value={form.confirm}
              onChange={form.setConfirm}
              error={form.errors.password_confirmation}
              placeholder={t('patient.profile_page.repeat_new_password')}
              autoComplete="new-password"
            />
          </div>
          <div className={profileActionsClass}>
            <SubmitButton busy={form.pending} label={t('patient.profile_page.update_password')} busyLabel={t('patient.profile_page.updating')} />
          </div>
        </form>
      </ProfileCard>
    </div>
  );
}
