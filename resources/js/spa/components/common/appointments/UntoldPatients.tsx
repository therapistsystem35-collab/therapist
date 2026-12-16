import { useReadOnly } from '@/components/common/readOnly';
import { Badge } from '@/components/common/Badge';
import { Card } from '@/components/common/Card';
import { InlineLink } from '@/components/common/InlineLink';
import { List, ListRow } from '@/components/common/List';
import { useMarkPatientTold, type UntoldPatient } from '@/lib/api/physio/appointments';
import { useT } from '@/lib/i18n/I18nProvider';

/**
 * Returning patients whose appointment the therapist moved or cancelled: TheraLink sends them nothing, so
 * the therapist messages them from their own WhatsApp. "Patient not told" stays until that is pressed.
 */
export function UntoldPatients({ rows }: { rows: UntoldPatient[] }) {
  const { t } = useT();
  const told = useMarkPatientTold();
  // The message link stays usable when read only; only recording it is a write.
  const readOnly = useReadOnly();

  const summary = (row: UntoldPatient) => {
    const what = row.kind === 'cancelled' ? t('physio.appointments_page.untold_cancelled') : t('physio.appointments_page.untold_changed');

    return [what, row.dateLabel, row.timeLabel, row.locationName].filter(Boolean).join(' · ');
  };

  if (rows.length === 0) return null;

  return (
    <div data-untold-patients>
      <Card title={t('physio.appointments_page.untold_title')}>
        <List>
          {rows.map((row) => (
            <ListRow
              key={row.id}
              title={row.name}
              meta={summary(row)}
              trailing={
                <div className="flex flex-col items-end gap-2">
                  <Badge tone="warning">{t('physio.appointments_page.untold_badge')}</Badge>
                  {row.whatsAppUrl ? (
                    // The link opens WhatsApp; the click also records that the patient was messaged.
                    <span onClick={readOnly ? undefined : () => told.mutate(row.id)}>
                      <InlineLink href={row.whatsAppUrl} newTab touchTarget>{t('physio.appointments_page.untold_message')}</InlineLink>
                    </span>
                  ) : null}
                </div>
              }
            />
          ))}
        </List>
      </Card>
    </div>
  );
}
