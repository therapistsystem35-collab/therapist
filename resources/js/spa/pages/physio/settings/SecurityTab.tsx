import { useState, type FormEvent } from 'react';
import { Badge } from '@/components/common/Badge';
import { BoxList, BoxRow } from '@/components/common/BoxList';
import { Button } from '@/components/common/Button';
import { Cluster, Stack } from '@/components/common/layout/layout';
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
    if (event.currentTarget.reportValidity()) setConfirming(true);
  };
  const match = password.length > 0 && confirmation.length > 0;

  return (
    <>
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
              placeholder={t('physio.settings_security_tab.current_password_placeholder')}
              value={current}
              error={errors.current_password ?? ''}
              onChange={setCurrent}
            />
            <PasswordField
              id="new-password"
              label={t('physio.settings_security_tab.new_password')}
              autoComplete="new-password"
              placeholder={t('physio.settings_security_tab.new_password_placeholder')}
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
              placeholder={t('physio.settings_security_tab.confirm_password_placeholder')}
              value={confirmation}
              error={errors.password_confirmation ?? ''}
              onChange={setConfirmation}
              onGenerate={fillGenerated}
            />
            {match && <span role="status" className={`-mt-[0.75rem] block text-xs leading-[1.35] font-semibold ${password === confirmation ? 'text-[#3b6d11] dark:text-[#b9de81]' : 'text-[#dc2626] dark:text-[#fca5a5]'}`}>{password === confirmation ? t('physio.settings_security_tab.passwords_match') : t('physio.settings_security_tab.passwords_do_not_match')}</span>}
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
      title={t('physio.settings_security_tab.devices')}
      description={devices.length > 0 ? tChoice('physio.settings_security_tab.active_devices', devices.length) : t('physio.settings_security_tab.browsers_and_devices_currently_signed_in_to_your')}
    >
      {devices.length === 0 ? <Text tone="muted">{t('physio.settings_security_tab.no_active_devices')}</Text> : (
        <BoxList>
          {devices.map((device) => (
            <BoxRow
              key={device.id}
              variant="muted"
              trailing={device.is_revocable ? <DangerOutlineButton onClick={() => setPending(device)}>{t('physio.settings_security_tab.log_out')}</DangerOutlineButton> : undefined}
            >
              <Cluster>
                <span className="text-small font-semibold text-foreground">{device.label}</span>
                {device.is_current && <Badge tone="success">{t('physio.settings_security_tab.this_device')}</Badge>}
              </Cluster>
            </BoxRow>
          ))}
        </BoxList>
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
