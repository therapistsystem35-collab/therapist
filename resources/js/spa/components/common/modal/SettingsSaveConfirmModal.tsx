import { ConfirmModal } from './ConfirmModal';
import { t } from '@/lib/i18n/t';

/**
 * SettingsSaveConfirmModal — "Save changes?" / "Apply changes to {section}?" used by Physio Settings tabs.
 * `timezoneHint` shows the two extra hints when the pending action is the practice timezone save.
 */
export interface SettingsSaveConfirmModalProps {
  open: boolean;
  submitting: boolean;
  pendingSectionLabel?: string | null;
  onCancel: () => void;
  onConfirm: () => void;
  dialogId?: string;
  hint?: string;
  timezoneHint?: boolean;
  pendingSaveAction?: string | null;
  upcomingScheduledCount?: number;
  completedOnZoneChangeCount?: number;
}

export function SettingsSaveConfirmModal({
  open,
  submitting,
  pendingSectionLabel,
  onCancel,
  onConfirm,
  dialogId = 'settings-save-confirm',
  hint = t('kit.modal_settings_save_confirm_modal.these_values_will_be_persisted_you_can_change'),
  timezoneHint = false,
  pendingSaveAction,
  upcomingScheduledCount = 0,
  completedOnZoneChangeCount = 0,
}: SettingsSaveConfirmModalProps) {
  const isTimezoneSave = pendingSaveAction === 'saveTimezone';

  return (
    <ConfirmModal
      title={t('kit.app.common_modal_settings_save_confirm_modal.save_changes')}
      open={open}
      onClose={onCancel}
      busy={submitting}
      dialogId={dialogId}
      confirmLabel={t('kit.modal_settings_save_confirm_modal.confirm_save')}
      busyLabel={t('kit.modal_settings_save_confirm_modal.saving')}
      onConfirm={onConfirm}
    >
      <p className="text-control text-foreground">{t('kit.app.common_modal_settings_save_confirm_modal.apply_changes_to')}<strong className="font-semibold">{pendingSectionLabel || t('kit.modal_settings_save_confirm_modal.this_section')}</strong>?
      </p>
      <p className="mt-2 text-label text-muted-foreground">{hint}</p>
      {timezoneHint && isTimezoneSave && upcomingScheduledCount > 0 && (
        <p className="mt-2 text-label text-muted-foreground">{t('kit.app.common_modal_settings_save_confirm_modal.you_have')}<span>{upcomingScheduledCount}</span>{t('kit.app.common_modal_settings_save_confirm_modal.upcoming_appointment')}<span>{upcomingScheduledCount === 1 ? '' : 's'}</span>{t('kit.app.common_modal_settings_save_confirm_modal.their_times_will_not_change_reminders_not')}</p>
      )}
      {timezoneHint && isTimezoneSave && completedOnZoneChangeCount > 0 && (
        <p className="mt-2 text-label text-muted-foreground">
          <span>{completedOnZoneChangeCount}</span>{t('kit.app.common_modal_settings_save_confirm_modal.appointment')}<span>{completedOnZoneChangeCount === 1 ? '' : 's'}</span>{t('kit.app.common_modal_settings_save_confirm_modal.will_be_marked_completed_because')}{' '}
          <span>{completedOnZoneChangeCount === 1 ? t('kit.modal_settings_save_confirm_modal.it_has') : t('kit.modal_settings_save_confirm_modal.they_have')}</span>{t('kit.app.common_modal_settings_save_confirm_modal.already_ended_in_the_new_time_zone')}</p>
      )}
    </ConfirmModal>
  );
}
