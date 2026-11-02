import { useEffect, useState } from 'react';
import { XMarkIcon } from '../../components/icons';
import { isAxiosError } from 'axios';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Field } from '../../components/form/Field';
import { Input } from '../../components/form/Input';
import { RadioGroup } from '../../components/form/RadioGroup';
import { Select } from '../../components/form/Select';
import { Textarea } from '../../components/form/Textarea';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { SettingsSection } from '../../components/ui/SettingsSection';
import { api } from '../../lib/api/client';
import { axiosFieldErrors } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { toast } from '../../lib/toast/toast';

/**
 * Admin broadcast — filament/admin/pages/partials/broadcast-notification-modal.blade.php.
 * Specific-user sends go out immediately. Every other audience opens the confirm modal first.
 */

type Audience = 'all_users' | 'all_therapists' | 'therapists_by_plan' | 'all_patients' | 'specific_user';

type Plan = { id: string; name: string };
type Suggestion = { id: string; name: string; role: string; phone_display: string; email: string | null };
type SelectedUser = { id: string; name: string; role: string };

const AUDIENCES: { value: Audience; label: string }[] = [
  { value: 'all_users', label: 'All Users' },
  { value: 'all_therapists', label: 'All Therapists' },
  { value: 'therapists_by_plan', label: 'Therapists on plan' },
  { value: 'all_patients', label: 'All Patients' },
  { value: 'specific_user', label: 'Specific User' },
];

const EMPTY_ERRORS: Record<string, string> = {};

export function BroadcastModal({ open, onClose }: { open: boolean; onClose: () => void }) {
  const queryClient = useQueryClient();
  const [audience, setAudience] = useState<Audience>('all_users');
  const [title, setTitle] = useState('');
  const [message, setMessage] = useState('');
  const [planId, setPlanId] = useState('');
  const [search, setSearch] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [selected, setSelected] = useState<SelectedUser[]>([]);
  const [errors, setErrors] = useState<Record<string, string>>(EMPTY_ERRORS);
  const [confirmOpen, setConfirmOpen] = useState(false);

  const plans = useQuery({
    queryKey: queryKeys.admin.broadcastPlans,
    enabled: open,
    queryFn: async () => (await api.get<{ data: { plans: Plan[] } }>('/admin/notifications/broadcast')).data.data.plans,
  });

  const userIds = selected.map((user) => user.id);

  const preview = useQuery({
    queryKey: queryKeys.admin.broadcastPreview(audience, planId, userIds),
    enabled: open,
    queryFn: async () =>
      (
        await api.post<{ data: { count: number } }>('/admin/notifications/broadcast/preview', {
          audience,
          plan_id: planId || null,
          user_ids: userIds,
        })
      ).data.data.count,
  });

  const suggestions = useQuery({
    queryKey: queryKeys.admin.broadcastUsers(debouncedSearch, userIds),
    enabled: open && audience === 'specific_user' && debouncedSearch.trim() !== '',
    queryFn: async () =>
      (
        await api.get<{ data: Suggestion[] }>('/admin/notifications/broadcast/users', {
          params: { q: debouncedSearch, exclude: userIds },
        })
      ).data.data,
  });

  const send = useMutation({
    mutationFn: async () =>
      (
        await api.post<{ data: { recipient_count: number } }>('/admin/notifications/broadcast', {
          audience,
          title: title.trim(),
          message: message.trim(),
          plan_id: audience === 'therapists_by_plan' ? planId : null,
          user_ids: audience === 'specific_user' ? userIds : [],
        })
      ).data.data.recipient_count,
    onSuccess: (count) => {
      toast({
        title: 'Broadcast queued',
        body: count === 1 ? 'Sending to 1 recipient.' : `Sending to ${count} recipients.`,
        status: 'success',
      });
      void queryClient.invalidateQueries({ queryKey: ['notifications'] });
      reset();
      onClose();
    },
    onError: (error) => {
      const fields = axiosFieldErrors(error);
      if (Object.keys(fields).length > 0) {
        setErrors(fields);
        setConfirmOpen(false);
        toast({ title: 'Please fix the highlighted fields', status: 'danger' });
        return;
      }
      const body = isAxiosError(error) ? String(error.response?.data?.message ?? 'Broadcast failed') : 'Broadcast failed';
      toast({ title: 'Broadcast failed', body, status: 'danger' });
    },
  });

  useEffect(() => {
    const timer = window.setTimeout(() => setDebouncedSearch(search), 300);
    return () => window.clearTimeout(timer);
  }, [search]);

  const reset = () => {
    setAudience('all_users');
    setTitle('');
    setMessage('');
    setPlanId('');
    setSearch('');
    setDebouncedSearch('');
    setSelected([]);
    setErrors(EMPTY_ERRORS);
    setConfirmOpen(false);
  };

  const closeAll = () => {
    if (send.isPending || confirmOpen) return;
    reset();
    onClose();
  };

  const changeAudience = (next: Audience) => {
    setAudience(next);
    setErrors(EMPTY_ERRORS);
    if (next !== 'specific_user') {
      setSearch('');
      setDebouncedSearch('');
      setSelected([]);
    }
    if (next !== 'therapists_by_plan') setPlanId('');
  };

  const submit = () => {
    const next = { ...EMPTY_ERRORS };
    if (title.trim() === '') next.title = 'Enter a title.';
    if (message.trim() === '') next.message = 'Enter a message.';
    if (audience === 'specific_user' && selected.length === 0) next.user_ids = 'Select at least one user.';
    if (audience === 'therapists_by_plan' && planId === '') next.plan_id = 'Select a subscription plan.';
    setErrors(next);
    if (Object.keys(next).length > 0) return;
    if (audience === 'specific_user') {
      send.mutate();
      return;
    }
    setConfirmOpen(true);
  };

  const count = preview.data ?? 0;
  const planName = plans.data?.find((plan) => plan.id === planId)?.name ?? null;
  const locked = send.isPending || confirmOpen;

  return (
    <>
      <FormModal
        title="Broadcast notification"
        subtitle="Send an in-app notification to the selected audience."
        dialogId="spa-broadcast"
        open={open}
        locked={locked}
        busy={send.isPending && audience === 'specific_user'}
        busyLabel="Sending…"
        submitLabel={audience === 'specific_user' ? 'Send notification' : 'Review & send'}
        onClose={closeAll}
        onSubmit={submit}
      >
        <fieldset className="flex flex-col gap-4" disabled={locked}>
          <SettingsSection title="Audience">
            <div className="flex flex-col gap-3" aria-label="Broadcast audience">
              <RadioGroup
                name="broadcast_audience"
                value={audience}
                options={AUDIENCES.map((option) => ({ value: option.value, label: option.label }))}
                onChange={(value) => changeAudience(value as Audience)}
              />
              {errors.audience !== undefined ? <p>{errors.audience}</p> : null}

              {audience === 'therapists_by_plan' ? (
                <Field id="spa-broadcast-plan" label="Subscription plan" required hint="Targets active therapists whose current subscription matches the selected plan." error={errors.plan_id}>
                  <Select id="spa-broadcast-plan" invalid={errors.plan_id !== undefined} value={planId} onChange={(event) => setPlanId(event.target.value)}>
                    <option value="">Select a plan</option>
                    {(plans.data ?? []).map((plan) => (
                      <option key={plan.id} value={plan.id}>{plan.name}</option>
                    ))}
                  </Select>
                </Field>
              ) : null}

              {audience === 'all_patients' ? (
                <p>Guardians who also have a patient role may see this notification twice (once as their own account, once via a linked ward). This is expected.</p>
              ) : null}
            </div>
          </SettingsSection>

          {audience === 'specific_user' ? (
            <SettingsSection title="Specific users">
              <div className="flex flex-col gap-3">
                {selected.length > 0 ? (
                  <ul className="flex flex-wrap gap-2" aria-label="Selected users">
                    {selected.map((user) => (
                      <li key={user.id} className="flex items-center gap-2">
                        <Badge tone="neutral">{user.name} · {user.role}</Badge>
                        <Button
                          type="button"
                          variant="ghost"
                          size="sm"
                          iconOnly
                          aria-label={`Remove ${user.name}`}
                          icon={<XMarkIcon className="size-4 shrink-0" />}
                          onClick={() => setSelected((current) => current.filter((item) => item.id !== user.id))}
                        />
                      </li>
                    ))}
                  </ul>
                ) : null}
                <Field id="spa-broadcast-user-search" label="Search by name or phone" required={selected.length === 0} error={errors.user_ids}>
                  <Input
                    id="spa-broadcast-user-search"
                    type="text"
                    invalid={errors.user_ids !== undefined}
                    placeholder="Name, phone, or email"
                    autoComplete="off"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                  />
                </Field>
                {(suggestions.data ?? []).length > 0 ? (
                  <ul className="flex flex-col gap-1" role="listbox">
                    {(suggestions.data ?? []).map((suggestion) => (
                      <li key={suggestion.id}>
                        <Button
                          type="button"
                          variant="secondary"
                          onClick={() => {
                            setSelected((current) =>
                              current.some((item) => item.id === suggestion.id)
                                ? current
                                : [...current, { id: suggestion.id, name: suggestion.name, role: suggestion.role }],
                            );
                            setSearch('');
                            setDebouncedSearch('');
                          }}
                        >
                          {suggestion.name} · {suggestion.role}
                          {suggestion.phone_display !== '' ? ` · ${suggestion.phone_display}` : suggestion.email ? ` · ${suggestion.email}` : ''}
                        </Button>
                      </li>
                    ))}
                  </ul>
                ) : null}
              </div>
            </SettingsSection>
          ) : null}

          <SettingsSection title="Message">
            <div className="flex flex-col gap-3">
              <Field id="spa-broadcast-title" label="Title" required error={errors.title}>
                <Input id="spa-broadcast-title" type="text" maxLength={200} invalid={errors.title !== undefined} value={title} onChange={(event) => setTitle(event.target.value)} />
              </Field>
              <Field id="spa-broadcast-message" label="Message" required error={errors.message}>
                <Textarea id="spa-broadcast-message" rows={6} maxLength={5000} invalid={errors.message !== undefined} value={message} onChange={(event) => setMessage(event.target.value)} />
              </Field>
            </div>
          </SettingsSection>

          <p aria-live="polite">
            Recipients:{' '}
            {audience === 'specific_user' && selected.length === 0
              ? 'Select at least one user to preview'
              : audience === 'therapists_by_plan' && planId === ''
                ? 'Select a plan to preview'
                : count === 1
                  ? '1 recipient'
                  : `${count} recipients`}
          </p>
        </fieldset>
      </FormModal>

      <ConfirmModal
        title="Send broadcast?"
        subtitle="This cannot be undone. Recipients will see this in their in-app inbox."
        dialogId="spa-broadcast-confirm"
        open={confirmOpen}
        locked={send.isPending}
        onClose={() => {
          if (!send.isPending) setConfirmOpen(false);
        }}
        onConfirm={() => send.mutate()}
        confirmLabel="Send broadcast"
        busy={send.isPending}
        busyLabel="Sending…"
        confirmDisabled={send.isPending}
      >
        <p>
          Send <strong>{title.trim() !== '' ? title.trim() : 'this notification'}</strong> to{' '}
          {audience === 'therapists_by_plan' && planName !== null ? (
            <>
              <strong>{count}</strong> {count === 1 ? 'therapist' : 'therapists'} on the <strong>{planName}</strong> plan
            </>
          ) : (
            <>
              <strong>{count}</strong> {count === 1 ? 'recipient' : 'recipients'}
            </>
          )}
          ?
        </p>
      </ConfirmModal>
    </>
  );
}
