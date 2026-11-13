import { useState } from 'react';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Badge } from '@/components/common/Badge';
import { BoxList, BoxRow } from '@/components/common/BoxList';
import { Button } from '@/components/common/Button';
import { SettingsSection } from '@/components/common/SettingsSection';
import { Text } from '@/components/common/Text';
import { Cluster } from '@/components/common/layout/layout';
import { useChangePassword, useRevokeDevice, type SettingsDevice } from '../../../lib/api/physio/settings';
import { PasswordField } from './fields';
import { t } from '@/lib/i18n/t';

export function PasswordForm() {
  const [current, setCurrent] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const save = useChangePassword();
  const errors = save.fieldErrors;
  const submit = () => save.mutate({ current_password: current, password, password_confirmation: confirmation }, {
    onSuccess: () => {
      setCurrent('');
      setPassword('');
      setConfirmation('');
    },
  });
  const fillGenerated = (next: string) => {
    setPassword(next);
    setConfirmation(next);
  };
  const match = password.length > 0 && confirmation.length > 0;

  return (
    <SettingsSection stacked title={t('physio.settings_security_tab.change_password')} description={t('physio.settings_security_tab.update_your_password_to_keep_your_account')}>
      <form className="flex flex-col gap-4" onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) submit(); }}>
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
        {match && <Text as="span" role="status" tone={password === confirmation ? 'success' : 'danger'}>{password === confirmation ? t('physio.settings_security_tab.passwords_match') : t('physio.settings_security_tab.passwords_do_not_match')}</Text>}
        <div className="flex w-full justify-end">
          <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel={t('physio.settings_security_tab.saving')}>{t('physio.settings_security_tab.change_password')}</Button>
        </div>
      </form>
    </SettingsSection>
  );
}

export function DevicesPanel({ devices }: { devices: SettingsDevice[] }) {
  const [pending, setPending] = useState<SettingsDevice | null>(null);
  const revoke = useRevokeDevice();

  return (
    <SettingsSection stacked title={t('physio.settings_security_tab.devices')} description={devices.length > 0 ? t('physio.settings_security_tab.length_active_value_sign_out_devices_you_no', { length: devices.length, value: devices.length === 1 ? 'device' : 'devices' }) : t('physio.settings_security_tab.browsers_and_devices_currently_signed_in_to_your')}>
      {devices.length === 0 ? <Text tone="muted">{t('physio.settings_security_tab.no_active_devices')}</Text> : (
        <BoxList>
          {devices.map((device) => (
            <BoxRow
              key={device.id}
              trailing={device.is_revocable ? <Button variant="secondary" size="sm" type="button" onClick={() => setPending(device)}>{t('physio.settings_security_tab.log_out')}</Button> : undefined}
            >
              <Cluster>
                {device.label}
                {device.is_current && <Badge tone="success">{t('physio.settings_security_tab.this_device')}</Badge>}
              </Cluster>
            </BoxRow>
          ))}
        </BoxList>
      )}
      <ConfirmModal title={t('physio.settings_security_tab.sign_out_device')} subtitle={pending?.label} variant="alert" dialogId="device-revoke" open={pending !== null} onClose={() => { if (!revoke.isPending) setPending(null); }}  onConfirm={() => pending && revoke.mutate(pending.id, { onSuccess: () => setPending(null) })} confirmLabel={t('physio.settings_security_tab.log_out')} busy={revoke.isPending} busyLabel={t('physio.settings_security_tab.signing_out')} confirmDisabled={revoke.isPending} />
    </SettingsSection>
  );
}
