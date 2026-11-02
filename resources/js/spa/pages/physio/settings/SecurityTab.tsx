import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { ConfirmModal } from '../../../components/modal/ConfirmModal';
import { Button } from '../../../components/ui/Button';
import { SettingsSection } from '../../../components/ui/SettingsSection';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { toast } from '../../../lib/toast/toast';
import { PasswordField } from './fields';
import { fieldError, type Device } from './types';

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
      toast({ title: 'Password changed successfully', status: 'success' });
    },
    onError: (error) => setErrors(axiosFieldErrors(error)),
  });
  const match = password.length > 0 && confirmation.length > 0;

  return (
    <div>
      <div>
        <article>
          <header>
            <h2>Change password</h2>
            <p>Update your password to keep your account secure.</p>
          </header>
          <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
            <div>
              <PasswordField id="current-password" label="Current password" autoComplete="current-password" value={current} shown={show.current} error={fieldError(errors, 'current_password')} onChange={setCurrent} onToggle={() => setShow({ ...show, current: !show.current })} />
              <PasswordField id="new-password" label="New password" autoComplete="new-password" value={password} shown={show.next} minLength={8} hint="At least 8 characters" error={fieldError(errors, 'password')} onChange={setPassword} onToggle={() => setShow({ ...show, next: !show.next })} />
              <PasswordField id="confirm-password" label="Confirm password" autoComplete="new-password" value={confirmation} shown={show.confirm} error={fieldError(errors, 'password_confirmation')} onChange={setConfirmation} onToggle={() => setShow({ ...show, confirm: !show.confirm })} />
              {match && <span aria-live="polite">{password === confirmation ? 'Passwords match' : 'Passwords do not match'}</span>}
            </div>
            <div>
              <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">Change password</Button>
            </div>
          </form>
        </article>
      </div>
    </div>
  
  );
}

export function DevicesPanel({ devices }: { devices: Device[] }) {
  const client = useQueryClient();
  const [pending, setPending] = useState<Device | null>(null);
  const revoke = useMutation({
    mutationFn: async (device: Device) => api.post(`/physio/settings/devices/${device.id}/revoke`),
    onSuccess: async () => {
      setPending(null);
      toast({ title: 'Device signed out', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Something went wrong', status: 'danger' }),
  });

  return (
    <section aria-labelledby="settings-devices-heading">
      <header>
        <h2 id="settings-devices-heading">Devices</h2>
        <p>{devices.length > 0 ? `${devices.length} active ${devices.length === 1 ? 'device' : 'devices'} — sign out devices you no longer use.` : 'Browsers and devices currently signed in to your account.'}</p>
      </header>
      {devices.length === 0 ? <p>No active devices.</p> : (
        <ul>
          {devices.map((device) => (
            <li key={device.id}>
              <div>
                <div>
                  {device.label}
                  {device.is_current && <span>This device</span>}
                </div>
              </div>
              {device.is_revocable && (
                <div>
                  <Button variant="danger" type="button" onClick={() => setPending(device)}><span>Log out</span></Button>
                </div>
              )}
            </li>
          ))}
        </ul>
      )}
      <ConfirmModal title="Sign out device?" subtitle={pending?.label} variant="alert" dialogId="physio-device-revoke" open={pending !== null} onClose={() => { if (!revoke.isPending) setPending(null); }}  onConfirm={() => pending && revoke.mutate(pending)} confirmLabel="Log out" busy={revoke.isPending} busyLabel="Signing out…" confirmDisabled={revoke.isPending} />
    </section>
  
  );
}
