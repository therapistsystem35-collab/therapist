import { Card } from '@/components/common/Card';
import { CaseEditButton, CaseEmptyLine, CaseReadField, CaseReadList, CaseTabGrid } from '@/components/common/casepage/CaseRead';
import { ClampedText } from '@/components/common/session/SessionText';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { CaseDetail } from '../../../../lib/api/physio/cases';
import { emptyCount, fieldLabel } from './caseFormat';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

type Field = { label: string; value: string };

/*
 * A value that would run past two lines in one of the two field columns (about 35 characters a line at the narrowest
 * column, 1280px with both cards side by side), or that has its own line breaks, spans both columns.
 */
const WIDE_VALUE = 70;
const isWide = (value: string): boolean => value.length > WIDE_VALUE || value.includes('\n');

/** One background section: its filled fields, then "N fields empty" (or the section's empty text) with an Add link. */
function BackgroundCard({
  title,
  fields,
  empty,
  emptyText,
  closed,
  editLabel,
  addLabel,
  onEdit,
}: {
  title: string;
  fields: Field[];
  /** How many fields of the section's form are blank. */
  empty: number;
  emptyText: string;
  closed: boolean;
  editLabel: string;
  addLabel: string;
  onEdit: () => void;
}) {
  const add = closed ? {} : { action: text('add'), actionLabel: addLabel, onAction: onEdit };

  return (
    <Card title={title} divided={false} headerActions={closed ? undefined : <CaseEditButton label={editLabel} onClick={onEdit}>{text('edit')}</CaseEditButton>}>
      {fields.length === 0 ? (
        <CaseEmptyLine {...add}>{emptyText}</CaseEmptyLine>
      ) : (
        <div className="flex flex-col gap-4">
          <CaseReadList columns={2}>
            {fields.map((field) => (
              <CaseReadField key={field.label} label={field.label} wide={isWide(field.value)}>
                <ClampedText expandable>{field.value}</ClampedText>
              </CaseReadField>
            ))}
          </CaseReadList>
          {empty > 0 ? (
            <CaseEmptyLine {...add}>{empty === 1 ? text('fields_empty_one') : text('fields_empty_many', { count: empty })}</CaseEmptyLine>
          ) : null}
        </div>
      )}
    </Card>
  );
}

/**
 * Background: Reason for referral and Activities, side by side from 1280px and stacked below. Every field the server
 * sends with a value is shown (Referred date, Work and Leisure included), in two columns from 768px; the blank ones
 * collapse into one "N fields empty" line. Each section has one Edit.
 */
export function CaseBackgroundTab({ data, onEditReferral, onEditActivities }: { data: CaseDetail; onEditReferral: () => void; onEditActivities: () => void }) {
  const { locale } = useLocale();
  const referral: Field[] = data.referral
    .filter((field) => field.value)
    .map((field) => ({
      label: fieldLabel(field.label),
      value: field.label === 'Date of referral' ? formatServerDay(field.value, locale, data.referral_form.referred_date) : field.value,
    }));
  const activities: Field[] = data.activities
    .filter((field): field is Field => Boolean(field.value))
    .map((field) => ({ label: fieldLabel(field.label), value: field.value }));

  return (
    <CaseTabGrid
      from="xl"
      split="halves"
      main={(
        <BackgroundCard
          title={text('reason_for_referral')}
          fields={referral}
          empty={emptyCount(data.referral_form)}
          emptyText={text('no_referral_details')}
          closed={data.closed}
          editLabel={text('edit_referral')}
          addLabel={text('add_referral_details')}
          onEdit={onEditReferral}
        />
      )}
      side={(
        <BackgroundCard
          title={text('activities')}
          fields={activities}
          empty={emptyCount(data.activities_form)}
          emptyText={text('no_activities_details')}
          closed={data.closed}
          editLabel={text('edit_activities')}
          addLabel={text('add_activities_details')}
          onEdit={onEditActivities}
        />
      )}
    />
  );
}
