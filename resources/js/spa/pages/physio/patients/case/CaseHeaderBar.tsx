import type { ReactNode } from 'react';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DropdownMenu, DropdownMenuItem, DropdownMenuSeparator } from '@/components/common/DropdownMenu';
import { SoftButton } from '@/components/common/SoftButton';
import { CaseHeader, CaseMetaItems } from '@/components/common/casepage/CasePageParts';
import {
  ArchiveIcon,
  ArchiveRestoreIcon,
  DownloadIcon,
  EllipsisIcon,
  FileTextIcon,
  Icon,
  PencilIcon,
  PlusIcon,
  SparklesIcon,
  Trash2Icon,
  UploadIcon,
} from '@/components/common/icons';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { CaseDetail } from '../../../../lib/api/physio/cases';
import { SEVERITY_KEYS, STATUS_KEYS, timelineDate } from './caseFormat';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

const STATUS_TONE: Record<string, BadgeTone> = { active: 'success', on_hold: 'warning', closed: 'neutral' };

/** Case type, severity, body area and the timeline ("since May 01, 2026 · Ongoing" or "May 01, 2026 to Jun 02, 2026"). */
function metaItems(data: CaseDetail, locale: ReturnType<typeof useLocale>['locale']): string[] {
  const severity = data.severity && SEVERITY_KEYS[data.severity] ? text(SEVERITY_KEYS[data.severity]) : data.severity_label;
  const start = data.injury_date_label ? timelineDate(formatServerDay(data.injury_date_label, locale, data.injury_date)) : null;
  const end = data.end_date_label ? timelineDate(formatServerDay(data.end_date_label, locale, data.end_date)) : null;
  const timeline = end !== null
    ? [text('meta_range', { start: start ?? '—', end })]
    : start !== null
      ? [text('meta_since', { date: start }), text('ongoing')]
      : [text('ongoing')];

  return [data.injury_type, severity, data.body_area, ...timeline].filter((item): item is string => typeof item === 'string' && item.trim() !== '');
}

/**
 * The case header: title, status pill, the quiet meta line, "Add session" (open case), "Case brief" (from 1024px,
 * when enabled) and the More menu. Below 1024px the brief moves into the menu. Closed cases keep today's rules:
 * no Add session, Upload, Discharge, Edit, Close or Delete; Reopen has no confirm.
 */
export function CaseHeaderBar({
  data,
  wide,
  exporting,
  reopening,
  onAddSession,
  onUpload,
  onBrief,
  onExport,
  onDischarge,
  onEdit,
  onClose,
  onReopen,
  onDelete,
}: {
  data: CaseDetail;
  /** 1024px and up. */
  wide: boolean;
  exporting: boolean;
  reopening: boolean;
  onAddSession: () => void;
  onUpload: () => void;
  onBrief: () => void;
  onExport: () => void;
  onDischarge: () => void;
  onEdit: () => void;
  onClose: () => void;
  onReopen: () => void;
  onDelete: () => void;
}) {
  const { locale } = useLocale();
  const closed = data.closed;
  const statusText = STATUS_KEYS[data.status] ? text(STATUS_KEYS[data.status]) : data.status_label;
  const meta = metaItems(data, locale);
  const tone = STATUS_TONE[data.status] ?? 'neutral';

  const menu = (
    <DropdownMenu
      align="end"
      appearance="physio"
      label={text('more_case_actions')}
      trigger={(
        <Button variant="outlined" size="record" type="button" aria-label={text('more_case_actions')} icon={<Icon icon={EllipsisIcon} />}>{text('more')}</Button>
      )}
    >
      {!wide && data.brief_enabled ? <DropdownMenuItem icon={<Icon icon={SparklesIcon} />} onSelect={onBrief}>{text('case_brief')}</DropdownMenuItem> : null}
      {closed ? null : <DropdownMenuItem icon={<Icon icon={UploadIcon} />} onSelect={onUpload}>{text('upload_document')}</DropdownMenuItem>}
      <DropdownMenuItem icon={<Icon icon={DownloadIcon} />} disabled={exporting} onSelect={onExport}>
        {exporting ? t('physio.case_export.queuing') : t('physio.case_export.export_case')}
      </DropdownMenuItem>
      {closed ? null : <DropdownMenuItem icon={<Icon icon={FileTextIcon} />} onSelect={onDischarge}>{text('discharge_summary')}</DropdownMenuItem>}
      <DropdownMenuSeparator />
      {closed ? null : <DropdownMenuItem icon={<Icon icon={PencilIcon} />} onSelect={onEdit}>{text('edit_case_details')}</DropdownMenuItem>}
      {closed ? (
        <DropdownMenuItem icon={<Icon icon={ArchiveRestoreIcon} />} disabled={reopening} onSelect={onReopen}>{text('reopen_case')}</DropdownMenuItem>
      ) : (
        <DropdownMenuItem icon={<Icon icon={ArchiveIcon} />} onSelect={onClose}>{text('close_case')}</DropdownMenuItem>
      )}
      {closed ? null : (
        <>
          <DropdownMenuSeparator />
          <DropdownMenuItem tone="danger" icon={<Icon icon={Trash2Icon} />} onSelect={onDelete}>{text('delete_case')}</DropdownMenuItem>
        </>
      )}
    </DropdownMenu>
  );

  const actions: ReactNode = (
    <>
      {closed ? null : (
        <Button variant="primary" size="record" type="button" icon={<Icon icon={PlusIcon} />} onClick={onAddSession}>{text('add_session')}</Button>
      )}
      {wide && data.brief_enabled ? (
        <SoftButton tone="info" icon={<Icon icon={SparklesIcon} />} onClick={onBrief}>{text('case_brief')}</SoftButton>
      ) : null}
      {menu}
    </>
  );

  return (
    <CaseHeader
      title={data.title || text('case')}
      status={<Badge tone={tone} appearance="record">{statusText}</Badge>}
      meta={meta.length === 0 ? undefined : <CaseMetaItems items={meta} />}
      actions={actions}
    />
  );
}
