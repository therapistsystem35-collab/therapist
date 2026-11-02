import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Input } from '../../../components/form/Input';
import { Select } from '../../../components/form/Select';
import { Button } from '../../../components/ui/Button';
import { SettingsSection } from '../../../components/ui/SettingsSection';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { toast } from '../../../lib/toast/toast';
import type { SettingsPayload } from './types';

export function PracticeForm({ payload }: { payload: SettingsPayload }) {
  const client = useQueryClient();
  const [rate, setRate] = useState(payload.lbp_rate);
  const [timezone, setTimezone] = useState(payload.timezone);
  const [rateError, setRateError] = useState('');
  const [zoneError, setZoneError] = useState('');
  const saveRate = useMutation({
    mutationFn: async () => api.put('/physio/settings/currency', { lbp_rate: rate }),
    onSuccess: async () => {
      setRateError('');
      toast({ title: 'Currency saved', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => setRateError(axiosFieldErrors(error).lbp_rate || axiosMessage(error)),
  });
  const saveZone = useMutation({
    mutationFn: async () => api.put('/physio/settings/timezone', { timezone }),
    onSuccess: async () => {
      setZoneError('');
      toast({ title: 'Practice time zone saved', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => setZoneError(axiosFieldErrors(error).timezone || axiosMessage(error)),
  });

  return (
    <>
      <section aria-labelledby="settings-currency-heading">
        <header>
          <h2 id="settings-currency-heading">Currency</h2>
          <p>Used to convert USD amounts to Lebanese pounds.</p>
        </header>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) saveRate.mutate(); }}>
          <div>
            <label htmlFor="settings-lbp-rate">LBP rate <span>*</span></label>
            <div>
              <div>
                <span aria-hidden="true">1 USD =</span>
                <Input id="settings-lbp-rate" required inputMode="numeric" placeholder="e.g. 89,500" value={rate} onChange={(event) => setRate(event.target.value)} />
                <span aria-hidden="true">L.L</span>
              </div>
              <Button variant="primary" type="submit" disabled={saveRate.isPending} busy={saveRate.isPending} busyLabel="Saving…">Save rate</Button>
            </div>
            {rateError && <span role="alert">{rateError}</span>}
          </div>
        </form>
      </section>
      <section aria-labelledby="settings-timezone-heading">
        <header>
          <h2 id="settings-timezone-heading">Time zone</h2>
          <p>Sets when reminders are sent.</p>
        </header>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) saveZone.mutate(); }}>
          <div>
            <label htmlFor="settings-timezone">Practice time zone <span>*</span></label>
            <div>
              <div>
                <Select id="settings-timezone" required value={timezone} onChange={(event) => setTimezone(event.target.value)}>
                  {Object.entries(payload.timezones).map(([id, label]) => <option key={id} value={id}>{label}</option>)}
                </Select>
              </div>
              <Button variant="primary" type="submit" disabled={saveZone.isPending} busy={saveZone.isPending} busyLabel="Saving…">Save time zone</Button>
            </div>
            {zoneError && <span role="alert">{zoneError}</span>}
            <p>Appointments and reminders are scheduled in this zone. Changing it never moves existing appointments.</p>
          </div>
        </form>
      </section>
      {payload.storage && (
        <section aria-labelledby="settings-storage-heading">
          <header>
            <h2 id="settings-storage-heading">Storage</h2>
            <p>Patient files and documents uploaded to your account.</p>
          </header>
          <div>
            <div>
              <div>
                <div>
                  <span>{payload.storage.used_label}</span>
                  <span>{payload.storage.used_percent}%</span>
                </div>
                <div>
                  <div style={{ width: `${payload.storage.used_percent}%` }} />
                </div>
              </div>
              <div><span>{payload.storage.status.toUpperCase()}</span></div>
            </div>
            <div>
              <div><p>Used</p><p>{payload.storage.used_compact}</p></div>
              <div><p>Files</p><p>{payload.storage.file_count.toLocaleString()}</p></div>
              <div><p>Remaining</p><p>{payload.storage.remaining_label}</p></div>
            </div>
            {payload.storage.status === 'warning' && <div>You are approaching your storage limit. Contact your administrator to increase your quota.</div>}
            {payload.storage.status === 'full' && <div>Your storage is full. New file uploads are blocked. Contact your administrator to increase your quota.</div>}
          </div>
        </section>
      )}
    </>
  
  );
}
