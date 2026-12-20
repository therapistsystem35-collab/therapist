import { SettingsLeavePrompt } from './SettingsLeavePrompt';
import { useState, type FormEvent } from 'react';
import { Button } from '@/components/common/Button';
import { Stack } from '@/components/common/layout/layout';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { SettingsCard } from '@/components/common/SettingsCard';
import { DangerOutlineButton } from '@/components/common/settings/DangerOutlineButton';
import { Text } from '@/components/common/Text';
import { useChangePassword, useRevokeDevice, type SettingsDevice } from '../../../lib/api/physio/settings';
import { PasswordField } from './fields';
import { t, tChoice } from '@/lib/i18n/t';

export function PasswordForm() {
  const [current, setCurrent] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [confirming, setConfirming] = useState(false);
  const save = useChangePassword();
  const errors = save.fieldErrors;
  const submit = () => save.mutate({ current_password: current, password, password_confirmation: confirmation }, {
    onSuccess: () => {
      setCurrent('');
      setPassword('');
      setConfirmation('');
    },
    onSettled: () => setConfirming(false),
  });
  const fillGenerated = (next: string) => {
    setPassword(next);
    setConfirmation(next);
  };
  const request = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!event.currentTarget.reportValidity()) return;
    if (mismatch) {
      event.currentTarget.querySelector<HTMLInputElement>('#confirm-password')?.focus();
      return;
    }
    setConfirming(true);
  };
  const bothFilled = password.length > 0 && confirmation.length > 0;
  const mismatch = bothFilled && password !== confirmation;

  return (
    <>
      <SettingsLeavePrompt dirty={Boolean(current || password || confirmation)} />
      <form onSubmit={request}>
        <SettingsCard
          title={t('physio.settings_security_tab.change_password')}
          description={t('physio.settings_security_tab.update_your_password_to_keep_your_account')}
          actions={<Button variant="primary" type="submit">{t('physio.settings_security_tab.change_password')}</Button>}
        >
          <div className="flex max-w-[28rem] flex-col gap-[0.9rem]">
            <PasswordField
              id="current-password"
              label={t('physio.settings_security_tab.current_password')}
              autoComplete="current-password"
              value={current}
              error={errors.current_password ?? ''}
              onChange={setCurrent}
            />
            <PasswordField
              id="new-password"
              label={t('physio.settings_security_tab.new_password')}
              autoComplete="new-password"
              value={password}
              minLength={8}
              hint={t('physio.settings_security_tab.at_least_8_characters')}
              error={errors.password ?? ''}
              onChange={setPassword}
              onGenerate={fillGenerated}
            />
            <PasswordField
              id="confirm-password"
              label={t('physio.settings_security_tab.confirm_password')}
              autoComplete="new-password"
              value={confirmation}
              error={mismatch ? t('physio.settings_security_tab.passwords_do_not_match') : errors.password_confirmation ?? ''}
              onChange={setConfirmation}
              onGenerate={fillGenerated}
            />
            {bothFilled && !mismatch && <output className="-mt-3 block text-xs font-semibold text-[#3b6d11] dark:text-[#b9de81]">{t('physio.settings_security_tab.passwords_match')}</output>}
          </div>
        </SettingsCard>
      </form>
      <ConfirmModal
        title={t('physio.settings_security_tab.password_confirm_title')}
        subtitle={t('physio.settings_security_tab.password_confirm_subtitle')}
        dialogId="password-change-confirm"
        open={confirming}
        onClose={() => setConfirming(false)}
        onConfirm={submit}
        confirmLabel={t('physio.settings_security_tab.confirm_change')}
        busy={save.isPending}
        busyLabel={t('physio.settings_security_tab.changing')}
      >
        <Stack gap="2">
          <Text>{t('physio.settings_security_tab.password_confirm_body')}</Text>
          <Text tone="muted" size="label">{t('physio.settings_security_tab.password_confirm_hint')}</Text>
        </Stack>
      </ConfirmModal>
    </>
  );
}

export function DevicesPanel({ devices }: { devices: SettingsDevice[] }) {
  const [pending, setPending] = useState<SettingsDevice | null>(null);
  const revoke = useRevokeDevice();

  return (
    <SettingsCard
      kind="sheet"
      title={t('physio.settings_security_tab.devices')}
      description={devices.length > 0 ? tChoice('physio.settings_security_tab.active_devices', devices.length) : t('physio.settings_security_tab.browsers_and_devices_currently_signed_in_to_your')}
    >
      {devices.length === 0 ? <Text tone="muted">{t('physio.settings_security_tab.no_active_devices')}</Text> : (
        <ul className="flex flex-col gap-[0.35rem]">
          {devices.map((device) => (
            <li key={device.id} className="flex items-center justify-between gap-3 rounded-xl border border-border bg-muted/50 px-[0.6rem] py-2 last:pb-3 max-[640px]:flex-col max-[640px]:items-stretch">
              <div className="flex min-w-0 flex-1 flex-wrap items-center gap-[0.4rem] text-[0.8125rem] leading-normal font-semibold text-foreground">
                <bdi className="min-w-0 [overflow-wrap:anywhere]">{device.label}</bdi>
                {device.is_current && <span className="inline-block rounded-full bg-[#eef5fa] px-2 py-px text-xs font-semibold tracking-[0.04em] text-[#1a6b9e] uppercase dark:bg-primary-soft dark:text-primary-ink">{t('physio.settings_security_tab.this_device')}</span>}
              </div>
              {device.is_revocable ? <div className="shrink-0 max-[640px]:[&_button]:w-full"><DangerOutlineButton onClick={() => setPending(device)}>{t('physio.settings_security_tab.log_out')}</DangerOutlineButton></div> : null}
            </li>
          ))}
        </ul>
      )}
      <ConfirmModal
        title={t('physio.settings_security_tab.device_confirm_title')}
        dialogId="device-revoke"
        open={pending !== null}
        onClose={() => setPending(null)}
        onConfirm={() => pending && revoke.mutate(pending.id, { onSuccess: () => setPending(null) })}
        confirmLabel={t('physio.settings_security_tab.log_out_device')}
        busy={revoke.isPending}
        busyLabel={t('physio.settings_security_tab.logging_out')}
      >
        <Stack gap="2">
          <Text>{t('physio.settings_security_tab.device_confirm_before')}<Text as="strong" weight="semibold">{pending?.label}</Text>{t('physio.settings_security_tab.device_confirm_after')}</Text>
          <Text tone="muted" size="label">{t('physio.settings_security_tab.device_confirm_hint')}</Text>
        </Stack>
      </ConfirmModal>
    </SettingsCard>
  );
}
