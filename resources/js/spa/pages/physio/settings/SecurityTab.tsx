import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Badge } from '@/components/common/Badge';
import { BoxList, BoxRow } from '@/components/common/BoxList';
import { Button } from '@/components/common/Button';
import { SettingsSection } from '@/components/common/SettingsSection';
import { Text } from '@/components/common/Text';
import { Cluster } from '@/components/common/layout/layout';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { toast } from '../../../lib/toast/toast';
import { PasswordField } from './fields';
import { fieldError, type Device } from './types';
import { t } from '@/lib/i18n/t';

export function PasswordForm() {
  const [current, setCurrent] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [show, setShow] = useState({ current: false, next: false, confirm: false });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const save = useMutation({
    mutationFn: async () => api.put('/physio/settings/password', { current_password: current, password, password_confirmation: confirmation }),
    onSuccess: () => {
      setCurrent('');
      setPassword('');
      setConfirmation('');
      setErrors({});
      toast({ title: t('physio.settings_security_tab.password_changed_successfully'), status: 'success' });
    },
    onError: (error) => setErrors(axiosFieldErrors(error)),
  });
  const match = password.length > 0 && confirmation.length > 0;

  return (
    <SettingsSection title={t('physio.settings_security_tab.change_password')} description={t('physio.settings_security_tab.update_your_password_to_keep_your_account')}>
      <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
        <div className="flex flex-col gap-4">
              <PasswordField id="current-password" label={t('physio.settings_security_tab.current_password')} autoComplete="current-password" value={current} shown={show.current} error={fieldError(errors, 'current_password')} onChange={setCurrent} onToggle={() => setShow({ ...show, current: !show.current })} />
              <PasswordField id="new-password" label={t('physio.settings_security_tab.new_password')} autoComplete="new-password" value={password} shown={show.next} minLength={8} hint={t('physio.settings_security_tab.at_least_8_characters')} error={fieldError(errors, 'password')} onChange={setPassword} onToggle={() => setShow({ ...show, next: !show.next })} />
              <PasswordField id="confirm-password" label={t('physio.settings_security_tab.confirm_password')} autoComplete="new-password" value={confirmation} shown={show.confirm} error={fieldError(errors, 'password_confirmation')} onChange={setConfirmation} onToggle={() => setShow({ ...show, confirm: !show.confirm })} />
              {match && <span aria-live="polite">{password === confirmation ? t('physio.settings_security_tab.passwords_match') : t('physio.settings_security_tab.passwords_do_not_match')}</span>}
            </div>
        <Cluster>
          <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel={t('physio.settings_security_tab.saving')}>{t('physio.settings_security_tab.change_password')}</Button>
        </Cluster>
      </form>
    </SettingsSection>
  );
}

export function DevicesPanel({ devices }: { devices: Device[] }) {
  const client = useQueryClient();
  const [pending, setPending] = useState<Device | null>(null);
  const revoke = useMutation({
    mutationFn: async (device: Device) => api.post(`/physio/settings/devices/${device.id}/revoke`),
    onSuccess: async () => {
      setPending(null);
      toast({ title: t('physio.settings_security_tab.device_signed_out'), status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => toast({ title: axiosMessage(error) || t('physio.settings_security_tab.something_went_wrong'), status: 'danger' }),
  });

  return (
    <SettingsSection title={t('physio.settings_security_tab.devices')} description={devices.length > 0 ? t('physio.settings_security_tab.length_active_value_sign_out_devices_you_no', { length: devices.length, value: devices.length === 1 ? 'device' : 'devices' }) : t('physio.settings_security_tab.browsers_and_devices_currently_signed_in_to_your')}>
      {devices.length === 0 ? <Text tone="muted">{t('physio.settings_security_tab.no_active_devices')}</Text> : (
        <BoxList>
          {devices.map((device) => (
            <BoxRow
              key={device.id}
              trailing={device.is_revocable ? <Button variant="danger" size="sm" type="button" onClick={() => setPending(device)}>{t('physio.settings_security_tab.log_out')}</Button> : undefined}
            >
              <Cluster>
                {device.label}
                {device.is_current && <Badge tone="success">{t('physio.settings_security_tab.this_device')}</Badge>}
              </Cluster>
            </BoxRow>
          ))}
        </BoxList>
      )}
      <ConfirmModal title={t('physio.settings_security_tab.sign_out_device')} subtitle={pending?.label} variant="alert" dialogId="device-revoke" open={pending !== null} onClose={() => { if (!revoke.isPending) setPending(null); }}  onConfirm={() => pending && revoke.mutate(pending)} confirmLabel={t('physio.settings_security_tab.log_out')} busy={revoke.isPending} busyLabel={t('physio.settings_security_tab.signing_out')} confirmDisabled={revoke.isPending} />
    </SettingsSection>
  );
}
