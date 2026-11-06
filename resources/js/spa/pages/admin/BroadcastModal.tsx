import { useEffect, useState } from 'react';
import { Icon, XIcon } from '@/components/common/icons';
import { isAxiosError } from 'axios';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { RadioGroup } from '@/components/common/RadioGroup';
import { Select } from '@/components/common/Select';
import { Textarea } from '@/components/common/Textarea';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { ErrorState } from '@/components/common/ErrorState';
import { SettingsSection } from '@/components/common/SettingsSection';
import { api } from '../../lib/api/client';
import { axiosFieldErrors } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { toast } from '../../lib/toast/toast';
import { Combobox, ComboboxOption } from '@/components/common/Combobox';
import { t } from '@/lib/i18n/t';

/**
 * Admin broadcast notification modal. Specific-user sends go out immediately. Every other audience opens the confirm modal first.
 */

type Audience = 'all_users' | 'all_therapists' | 'therapists_by_plan' | 'all_patients' | 'specific_user';

type Plan = { id: string; name: string };
type Suggestion = { id: string; name: string; role: string; phone_display: string; email: string | null };
type SelectedUser = { id: string; name: string; role: string };

const AUDIENCES: { value: Audience; label: string }[] = [
  { value: 'all_users', get label() { return t('admin.broadcast_modal.all_users'); } },
  { value: 'all_therapists', get label() { return t('admin.broadcast_modal.all_therapists'); } },
  { value: 'therapists_by_plan', get label() { return t('admin.broadcast_modal.therapists_on_plan'); } },
  { value: 'all_patients', get label() { return t('admin.broadcast_modal.all_patients'); } },
  { value: 'specific_user', get label() { return t('admin.broadcast_modal.specific_user'); } },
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
        title: t('admin.broadcast_modal.broadcast_queued'),
        body: count === 1 ? t('admin.broadcast_modal.sending_to_1_recipient') : t('admin.broadcast_modal.sending_to_count_recipients', { count }),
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
        toast({ title: t('admin.broadcast_modal.please_fix_the_highlighted_fields'), status: 'danger' });
        return;
      }
      const body = isAxiosError(error) ? String(error.response?.data?.message ?? 'Broadcast failed') : 'Broadcast failed';
      toast({ title: t('admin.broadcast_modal.broadcast_failed'), body, status: 'danger' });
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
        title={t('admin.broadcast_modal.broadcast_notification')}
        subtitle={t('admin.broadcast_modal.send_an_in_app_notification_to_the_selected')}
        dialogId="spa-broadcast"
        open={open}
        locked={locked}
        busy={send.isPending && audience === 'specific_user'}
        busyLabel={t('admin.broadcast_modal.sending')}
        submitLabel={audience === 'specific_user' ? t('admin.broadcast_modal.send_notification') : t('admin.broadcast_modal.review_send')}
        onClose={closeAll}
        onSubmit={submit}
      >
        <fieldset className="flex flex-col gap-4" disabled={locked}>
          <SettingsSection title={t('admin.broadcast_modal.audience')}>
            <div className="flex flex-col gap-3" aria-label={t('admin.broadcast_modal.broadcast_audience')}>
              <RadioGroup
                name="broadcast_audience"
                value={audience}
                options={AUDIENCES.map((option) => ({ value: option.value, label: option.label }))}
                onChange={(value) => changeAudience(value as Audience)}
              />
              {errors.audience !== undefined ? <p>{errors.audience}</p> : null}

              {audience === 'therapists_by_plan' && plans.isError && plans.data === undefined ? (
                <ErrorState size="compact" onRetry={() => void plans.refetch()} retrying={plans.isFetching} />
              ) : audience === 'therapists_by_plan' ? (
                <Field id="spa-broadcast-plan" label={t('admin.broadcast_modal.subscription_plan')} required hint={t('admin.broadcast_modal.targets_active_therapists_whose_current_subscription_matches_the')} error={errors.plan_id}>
                  <Select id="spa-broadcast-plan" invalid={errors.plan_id !== undefined} value={planId} onChange={(event) => setPlanId(event.target.value)}>
                    <option value="">{t('admin.broadcast_modal.select_a_plan')}</option>
                    {(plans.data ?? []).map((plan) => (
                      <option key={plan.id} value={plan.id}>{plan.name}</option>
                    ))}
                  </Select>
                </Field>
              ) : null}

              {audience === 'all_patients' ? (
                <p>{t('admin.broadcast_modal.guardians_who_also_have_a_patient_role_may')}</p>
              ) : null}
            </div>
          </SettingsSection>

          {audience === 'specific_user' ? (
            <SettingsSection title={t('admin.broadcast_modal.specific_users')}>
              <div className="flex flex-col gap-3">
                {selected.length > 0 ? (
                  <ul className="flex flex-wrap gap-2" aria-label={t('admin.broadcast_modal.selected_users')}>
                    {selected.map((user) => (
                      <li key={user.id} className="flex items-center gap-2">
                        <Badge tone="neutral">{user.name} · {user.role}</Badge>
                        <Button
                          type="button"
                          variant="ghost"
                          size="sm"
                          iconOnly
                          aria-label={t('admin.broadcast_modal.remove_name', { name: user.name })}
                          icon={<Icon icon={XIcon} />}
                          onClick={() => setSelected((current) => current.filter((item) => item.id !== user.id))}
                        />
                      </li>
                    ))}
                  </ul>
                ) : null}
                <Field id="spa-broadcast-user-search" label={t('admin.broadcast_modal.search_by_name_or_phone')} required={selected.length === 0} error={errors.user_ids}>
                  <Combobox
                    id="spa-broadcast-user-search"
                    invalid={errors.user_ids !== undefined}
                    options={debouncedSearch.trim() === '' ? [] : (suggestions.data ?? [])}
                    getKey={(suggestion) => String(suggestion.id)}
                    value=""
                    onChange={(suggestion) => {
                      setSelected((current) =>
                        current.some((item) => item.id === suggestion.id)
                          ? current
                          : [...current, { id: suggestion.id, name: suggestion.name, role: suggestion.role }],
                      );
                      setSearch('');
                      setDebouncedSearch('');
                    }}
                    onQueryChange={setSearch}
                    loading={suggestions.isFetching}
                    renderValue={(suggestion) => suggestion.name}
                    renderOption={(suggestion) => <ComboboxOption title={`${suggestion.name} · ${suggestion.role}`} meta={suggestion.phone_display !== '' ? suggestion.phone_display : suggestion.email} />}
                    placeholder={selected.length === 0 ? t('admin.broadcast_modal.add_a_recipient') : t('admin.broadcast_modal.add_another_recipient')}
                    searchPlaceholder="Name, phone, or email"
                    emptyText={search.trim() === '' ? t('admin.broadcast_modal.type_a_name_phone_or_email') : t('admin.broadcast_modal.no_users_match')}
                  />
                </Field>
                {suggestions.isError && suggestions.data === undefined ? (
                  <ErrorState size="compact" onRetry={() => void suggestions.refetch()} retrying={suggestions.isFetching} />
                ) : null}
              </div>
            </SettingsSection>
          ) : null}

          <SettingsSection title={t('admin.broadcast_modal.message')}>
            <div className="flex flex-col gap-3">
              <Field id="spa-broadcast-title" label={t('admin.broadcast_modal.title')} required error={errors.title}>
                <Input id="spa-broadcast-title" type="text" maxLength={200} invalid={errors.title !== undefined} value={title} onChange={(event) => setTitle(event.target.value)} />
              </Field>
              <Field id="spa-broadcast-message" label={t('admin.broadcast_modal.message')} required error={errors.message}>
                <Textarea id="spa-broadcast-message" rows={6} maxLength={5000} invalid={errors.message !== undefined} value={message} onChange={(event) => setMessage(event.target.value)} />
              </Field>
            </div>
          </SettingsSection>

          {preview.isError && preview.data === undefined ? (
            <ErrorState size="compact" onRetry={() => void preview.refetch()} retrying={preview.isFetching} />
          ) : (
            <p aria-live="polite">{t('admin.broadcast_modal.recipients')}{' '}
              {audience === 'specific_user' && selected.length === 0
                ? t('admin.broadcast_modal.select_at_least_one_user_to_preview')
                : audience === 'therapists_by_plan' && planId === ''
                  ? t('admin.broadcast_modal.select_a_plan_to_preview')
                  : count === 1
                    ? t('admin.broadcast_modal.1_recipient')
                    : `${count} recipients`}
            </p>
          )}
        </fieldset>
      </FormModal>

      <ConfirmModal
        title={t('admin.broadcast_modal.send_broadcast')}
        subtitle={t('admin.broadcast_modal.this_cannot_be_undone_recipients_will_see_this')}
        dialogId="spa-broadcast-confirm"
        open={confirmOpen}
        locked={send.isPending}
        onClose={() => {
          if (!send.isPending) setConfirmOpen(false);
        }}
        onConfirm={() => send.mutate()}
        confirmLabel={t('admin.broadcast_modal.send_broadcast_2')}
        busy={send.isPending}
        busyLabel={t('admin.broadcast_modal.sending')}
        confirmDisabled={send.isPending}
      >
        <p>{t('admin.broadcast_modal.send')}<strong>{title.trim() !== '' ? title.trim() : t('admin.broadcast_modal.this_notification')}</strong>{t('admin.broadcast_modal.to')}{' '}
          {audience === 'therapists_by_plan' && planName !== null ? (
            <>
              <strong>{count}</strong> {count === 1 ? 'therapist' : 'therapists'}{t('admin.broadcast_modal.on_the')}<strong>{planName}</strong>{t('admin.broadcast_modal.plan')}</>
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
