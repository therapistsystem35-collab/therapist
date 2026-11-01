import { useEffect, useState } from 'react';
import { isAxiosError } from 'axios';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { BusyButton } from '../../components/loading/BusyButton';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { Icon } from '../../components/ui/Icon';
import { api } from '../../lib/api/client';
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
      const fields = fieldErrors(error);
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
        dialogId="admin-broadcast"
        overlayClass="notif-broadcast-overlay"
        open={open}
        locked={locked}
        onClose={closeAll}
      >
        <form
          id="admin-broadcast-form"
          className="tm-form-body"
          onSubmit={(event) => {
            event.preventDefault();
            submit();
          }}
        >
          <fieldset className="tm-form-body" disabled={locked}>
            <div className="tm-section">
              <p className="tm-section__title">Audience</p>
              <div className="notif-broadcast-audience" role="radiogroup" aria-label="Broadcast audience">
                {AUDIENCES.map((option) => (
                  <label key={option.value} className="notif-broadcast-audience__option">
                    <input
                      type="radio"
                      name="broadcast_audience"
                      value={option.value}
                      checked={audience === option.value}
                      onChange={() => changeAudience(option.value)}
                    />
                    <span className="notif-broadcast-audience__text">{option.label}</span>
                  </label>
                ))}
              </div>
              {errors.audience !== undefined && <span className="tm-error">{errors.audience}</span>}

              {audience === 'therapists_by_plan' && (
                <div className="tm-field tm-field--full notif-broadcast-plan-picker">
                  <label htmlFor="admin-broadcast-plan" className="tm-label">
                    Subscription plan <span className="tm-required">*</span>
                  </label>
                  <select
                    id="admin-broadcast-plan"
                    className={`tm-input${errors.plan_id !== undefined ? ' is-invalid' : ''}`}
                    value={planId}
                    onChange={(event) => setPlanId(event.target.value)}
                  >
                    <option value="">Select a plan</option>
                    {(plans.data ?? []).map((plan) => (
                      <option key={plan.id} value={plan.id}>{plan.name}</option>
                    ))}
                  </select>
                  {errors.plan_id !== undefined && <span className="tm-error">{errors.plan_id}</span>}
                  <p className="tm-hint notif-broadcast-plan-picker__hint">
                    Targets active therapists whose current subscription matches the selected plan.
                  </p>
                </div>
              )}

              {audience === 'all_patients' && (
                <p className="tm-hint notif-broadcast-guardian-hint">
                  Guardians who also have a patient role may see this notification twice
                  (once as their own account, once via a linked ward). This is expected.
                </p>
              )}
            </div>

            {audience === 'specific_user' && (
              <>
                <div className="tm-divider" />
                <div className="tm-section">
                  <p className="tm-section__title">Specific users</p>
                  {selected.length > 0 && (
                    <ul className="notif-broadcast-chips" aria-label="Selected users">
                      {selected.map((user) => (
                        <li key={user.id} className="notif-broadcast-chip">
                          <span className="notif-broadcast-chip__label">{user.name} · {user.role}</span>
                          <button
                            type="button"
                            className="notif-broadcast-chip__remove"
                            aria-label={`Remove ${user.name}`}
                            onClick={() => setSelected((current) => current.filter((item) => item.id !== user.id))}
                          >
                            <Icon name="x-mark" className="pcd-icon pcd-icon--sm" />
                          </button>
                        </li>
                      ))}
                    </ul>
                  )}
                  <div className="tm-field tm-field--full">
                    <label htmlFor="admin-broadcast-user-search" className="tm-label">
                      Search by name or phone
                      {selected.length === 0 && <span className="tm-required">*</span>}
                    </label>
                    <input
                      id="admin-broadcast-user-search"
                      type="text"
                      className={`tm-input${errors.user_ids !== undefined ? ' is-invalid' : ''}`}
                      placeholder="Name, phone, or email"
                      autoComplete="off"
                      value={search}
                      onChange={(event) => setSearch(event.target.value)}
                    />
                    {errors.user_ids !== undefined && <span className="tm-error">{errors.user_ids}</span>}
                  </div>
                  {(suggestions.data ?? []).length > 0 && (
                    <ul className="notif-broadcast-suggestions" role="listbox">
                      {(suggestions.data ?? []).map((suggestion) => (
                        <li key={suggestion.id}>
                          <button
                            type="button"
                            className="notif-broadcast-suggestions__item"
                            role="option"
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
                            <span className="notif-broadcast-suggestions__name">{suggestion.name}</span>
                            <span className="notif-broadcast-suggestions__meta">
                              {suggestion.role}
                              {suggestion.phone_display !== '' ? ` · ${suggestion.phone_display}` : suggestion.email ? ` · ${suggestion.email}` : ''}
                            </span>
                          </button>
                        </li>
                      ))}
                    </ul>
                  )}
                </div>
              </>
            )}

            <div className="tm-divider" />
            <div className="tm-section">
              <p className="tm-section__title">Message</p>
              <div className="tm-field tm-field--full">
                <label htmlFor="admin-broadcast-title" className="tm-label">
                  Title <span className="tm-required">*</span>
                </label>
                <input
                  id="admin-broadcast-title"
                  type="text"
                  maxLength={200}
                  className={`tm-input${errors.title !== undefined ? ' is-invalid' : ''}`}
                  value={title}
                  onChange={(event) => setTitle(event.target.value)}
                />
                {errors.title !== undefined && <span className="tm-error">{errors.title}</span>}
              </div>
              <div className="tm-field tm-field--full">
                <label htmlFor="admin-broadcast-message" className="tm-label">
                  Message <span className="tm-required">*</span>
                </label>
                <textarea
                  id="admin-broadcast-message"
                  rows={5}
                  maxLength={5000}
                  className={`tm-input${errors.message !== undefined ? ' is-invalid' : ''}`}
                  value={message}
                  onChange={(event) => setMessage(event.target.value)}
                />
                {errors.message !== undefined && <span className="tm-error">{errors.message}</span>}
              </div>
            </div>

            <div className="notif-broadcast-preview" aria-live="polite">
              <span className="notif-broadcast-preview__label">Recipients</span>
              <span className="notif-broadcast-preview__count">
                {audience === 'specific_user' && selected.length === 0
                  ? 'Select at least one user to preview'
                  : audience === 'therapists_by_plan' && planId === ''
                    ? 'Select a plan to preview'
                    : count === 1
                      ? '1 recipient'
                      : `${count} recipients`}
              </span>
            </div>
          </fieldset>

          <div className="tm-footer">
            <button type="button" className="tm-btn tm-btn--cancel" disabled={locked} onClick={closeAll}>
              Cancel
            </button>
            <button type="submit" className="tm-btn tm-btn--primary" disabled={locked}>
              {audience === 'specific_user' ? 'Send notification' : 'Review & send'}
            </button>
          </div>
        </form>
      </FormModal>

      <ConfirmModal
        title="Send broadcast?"
        subtitle="This cannot be undone. Recipients will see this in their in-app inbox."
        dialogId="admin-broadcast-confirm"
        open={confirmOpen}
        locked={send.isPending}
        onClose={() => {
          if (!send.isPending) setConfirmOpen(false);
        }}
        footer={
          <>
            <button type="button" className="tm-btn tm-btn--cancel" disabled={send.isPending} onClick={() => setConfirmOpen(false)}>
              Cancel
            </button>
            <button type="button" className="tm-btn tm-btn--primary" disabled={send.isPending} onClick={() => send.mutate()}>
              <BusyButton busy={send.isPending} idleLabel="Send broadcast" busyLabel="Sending…" />
            </button>
          </>
        }
      >
        <p className="tm-confirm-text">
          Send <strong className="tm-confirm-name">{title.trim() !== '' ? title.trim() : 'this notification'}</strong> to{' '}
          {audience === 'therapists_by_plan' && planName !== null ? (
            <>
              <strong className="tm-confirm-name">{count}</strong> {count === 1 ? 'therapist' : 'therapists'} on the{' '}
              <strong className="tm-confirm-name">{planName}</strong> plan
            </>
          ) : (
            <>
              <strong className="tm-confirm-name">{count}</strong> {count === 1 ? 'recipient' : 'recipients'}
            </>
          )}
          ?
        </p>
      </ConfirmModal>
    </>
  );
}

function fieldErrors(error: unknown): Record<string, string> {
  if (!isAxiosError(error) || error.response?.status !== 422) return {};
  const bag = error.response.data?.errors;
  if (bag === null || typeof bag !== 'object') return {};
  const out: Record<string, string> = {};
  for (const [key, messages] of Object.entries(bag as Record<string, string[]>)) {
    const message = messages[0];
    if (typeof message === 'string') out[key] = message;
  }
  return out;
}
