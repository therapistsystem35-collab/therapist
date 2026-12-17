import { caseAction, caseIconAction } from '@/components/common/casepage/CaseControls';
import { DropdownMenu, DropdownMenuItem } from '@/components/common/DropdownMenu';
import { createContext, useContext, type ReactNode, type Ref } from 'react';
import { Button } from '@/components/common/Button';
import { t } from '@/lib/i18n/t';
import { ClipboardListIcon, EllipsisIcon, Icon, PencilIcon, PlusIcon, Trash2Icon } from '@/components/common/icons';
import { PaymentPill } from '@/components/common/Pill';
import { SessionHeader } from '@/components/common/session/SessionSection';
import type { SessionPanelData } from '@/lib/api/physio/caseSession';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { currencyText, panelChoice, panelText } from './sessionFormat';

/**
 * Set by the Sessions tab to what "Compare with previous session" does for the open session (null: no earlier session
 * to compare with). The heading reads it, so the panel does not have to pass it down.
 */
export const SessionCompareContext = createContext<(() => void) | null>(null);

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

  const compare = useContext(SessionCompareContext);
  const paid = session.payment.count > 0;
  const title = session.case_ordinal === null ? panelText('session_heading_plain') : panelText('session_heading', { number: session.case_ordinal });
  const label = (key: string) => t('physio.patients_case_detail_page.' + key);
  const canCompare = compare && session.case_ordinal !== null && session.case_ordinal > 1;
  const date = formatServerDay(session.date_label, locale, session.date);
  function fact(name: string, value: ReactNode) {
    return (
      <dl className="flex min-w-0 flex-col justify-between gap-1 bg-band px-3 py-2.5">
        <dt className="text-xs font-medium text-field-label-foreground">{name}</dt>
        <dd className="text-base font-semibold tabular-nums">
          {value ?? <span className="text-sm font-normal text-muted-foreground">{label('score_empty')}</span>}
        </dd>
      </dl>
    );
  }
  const score = (value: number | null) =>
    value == null ? null : (
      <bdi dir="ltr">
        {value}
        <span className="text-sm font-medium text-muted-foreground">/10</span>
      </bdi>
    );

  return (
    <SessionHeader
      title={title}
      headingRef={headingRef}
      meta={date}
      actions={
        closed && !canCompare ? null : (
          <>
            {canCompare && (
              <Button variant="outlined" size="record" faceClassName={caseAction} type="button" aria-label={panelText('compare_with_previous')} onClick={compare}>
                {label('visit_compare')}
              </Button>
            )}
            {!closed && (
              <Button
                writes
                variant="outlined"
                size="record" faceClassName={caseIconAction}
                iconOnly
                aria-label={panelText('edit_session')}
                title={panelText('edit_session')}
                icon={<Icon icon={PencilIcon} />}
                onClick={onEdit}
              >
                {panelText('edit_session')}
              </Button>
            )}
            {(!closed || canCompare) && (
              <DropdownMenu
                align="end"
                appearance="physio"
                restoreFocus
                label={panelText('more_session_actions')}
                trigger={
                  <Button
                    variant="outlined"
                    size="record" faceClassName={caseIconAction}
                    type="button"
                    iconOnly
                    aria-label={panelText('more_session_actions')}
                    icon={<Icon icon={EllipsisIcon} />}
                  >
                    {panelText('more')}
                  </Button>
                }
              >
                {canCompare && (
                  <DropdownMenuItem icon={<Icon icon={ClipboardListIcon} />} onSelect={compare}>
                    {panelText('compare_with_previous')}
                  </DropdownMenuItem>
                )}
                {!closed && (
                  <DropdownMenuItem writes tone="danger" icon={<Icon icon={Trash2Icon} />} onSelect={onDelete}>
                    {panelText('delete_session')}
                  </DropdownMenuItem>
                )}
              </DropdownMenu>
            )}
          </>
        )
      }
    >
      <div className="m-0 grid grid-cols-[1fr_1fr_0.85fr] gap-px border-t border-border bg-border @min-[43rem]:grid-cols-[1fr_1fr_0.8fr_2fr]">
        {fact(label('visit_pain_before'), score(session.pain_before))}
        {fact(label('visit_pain_after'), score(session.pain_after))}
        {fact(panelText('col_duration'), session.duration == null ? null : panelText('minutes', { count: session.duration }))}
        <div className="col-span-full flex flex-wrap items-center justify-between gap-x-1 gap-y-1 bg-band px-3 py-2 @min-[43rem]:col-span-1">
          <dl className="min-w-0">
            <dt className="mb-1 text-xs font-medium text-field-label-foreground">{label('compare_row_payment')}</dt>
            <dd className="[overflow-wrap:anywhere]">
              <PaymentPill paid={paid}>
                {paid
                  ? panelChoice('paid_summary', session.payment.count, {
                      total: locale === 'ar' ? currencyText(session.payment.total) : session.payment.total,
                    })
                  : panelText('not_paid_yet')}
              </PaymentPill>
            </dd>
          </dl>
          {!closed && (
            <Button writes variant="ghost" size="record" faceClassName={caseAction} icon={<Icon icon={PlusIcon} />} onClick={onAddPayment}>
              {panelText('add_payment')}
            </Button>
          )}
        </div>
      </div>
    </SessionHeader>
  );
}
