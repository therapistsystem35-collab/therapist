import type { Ref } from 'react';
import { Button } from '@/components/common/Button';
import { PainChange } from '@/components/common/casepage/PainLevel';
import { DropdownMenu, DropdownMenuItem } from '@/components/common/DropdownMenu';
import { EllipsisIcon, Icon, PencilIcon, PlusIcon, Trash2Icon } from '@/components/common/icons';
import { PaymentPill } from '@/components/common/Pill';
import { SessionHeader, SessionMeta } from '@/components/common/session/SessionSection';
import type { SessionPanelData } from '@/lib/api/physio/caseSession';
import { formatServerDay } from '@/lib/dates/format';
import { useIsMobile } from '@/lib/hooks/use-mobile';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { panelChoice, panelText } from './sessionFormat';

/**
 * The session heading row: "Session 7", the quiet line (date, duration, pain before and after, payment) and, while the
 * case and session are open, "Edit session", "Add payment" and the More menu with "Delete session". Below 768px only
 * "Edit session" stays on the row; "Add payment" moves into the More menu.
 */
export function SessionHeading({
  session,
  closed,
  headingRef,
  onEdit,
  onAddPayment,
  onDelete,
}: {
  session: SessionPanelData;
  closed: boolean;
  headingRef: Ref<HTMLHeadingElement>;
  onEdit: () => void;
  onAddPayment: () => void;
  onDelete: () => void;
}) {
  const { locale } = useLocale();
  const phone = useIsMobile();
  const paid = session.payment.count > 0;
  const title = session.case_ordinal === null ? panelText('session_heading_plain') : panelText('session_heading', { number: session.case_ordinal });
  const facts = [
    formatServerDay(session.date_label, locale, session.date),
    session.duration ? panelText('minutes', { count: session.duration }) : null,
  ].filter((fact): fact is string => fact !== null && fact !== '');
  const hasPain = session.pain_before !== null || session.pain_after !== null;
  const painValue = (value: number | null) => (value === null ? panelText('pain_not_recorded') : String(value));

  const actions = closed ? null : (
    <>
      <Button variant="secondary" size="record" icon={<Icon icon={PencilIcon} />} onClick={onEdit}>{panelText('edit_session')}</Button>
      {phone ? null : <Button variant="secondary" size="record" icon={<Icon icon={PlusIcon} />} onClick={onAddPayment}>{panelText('add_payment')}</Button>}
      <DropdownMenu
        align="end"
        appearance="physio"
        label={panelText('more_session_actions')}
        trigger={(
          <Button variant="secondary" size="record" aria-label={panelText('more_session_actions')} icon={<Icon icon={EllipsisIcon} />}>{panelText('more')}</Button>
        )}
      >
        {phone ? <DropdownMenuItem icon={<Icon icon={PlusIcon} />} onSelect={onAddPayment}>{panelText('add_payment')}</DropdownMenuItem> : null}
        <DropdownMenuItem tone="danger" icon={<Icon icon={Trash2Icon} />} onSelect={onDelete}>{panelText('delete_session')}</DropdownMenuItem>
      </DropdownMenu>
    </>
  );

  return (
    <SessionHeader
      title={title}
      headingRef={headingRef}
      actions={actions}
      meta={(
        <SessionMeta items={facts}>
          {hasPain ? (
            <PainChange
              before={session.pain_before}
              after={session.pain_after}
              label={panelText('pain_change', { before: painValue(session.pain_before), after: painValue(session.pain_after) })}
            />
          ) : null}
          <PaymentPill paid={paid}>
            {paid ? panelChoice('paid_summary', session.payment.count, { total: session.payment.total }) : panelText('not_paid_yet')}
          </PaymentPill>
        </SessionMeta>
      )}
    />
  );
}
