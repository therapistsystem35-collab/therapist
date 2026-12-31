import { caseAction, caseIconAction } from '@/components/common/casepage/CaseControls';
import type { ReactNode } from 'react';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DropdownMenu, DropdownMenuItem, DropdownMenuSeparator } from '@/components/common/DropdownMenu';
import { SoftButton } from '@/components/common/SoftButton';
import { CaseHeader, CaseMetaItems, type CaseMetaItem } from '@/components/common/casepage/CasePageParts';
import {
  ArchiveIcon,
  ArchiveRestoreIcon,
  DownloadIcon,
  EllipsisIcon,
  FileTextIcon,
  Icon,
  PencilIcon,
  PlusIcon,
  SlidersHorizontalIcon,
  SparklesIcon,
  Trash2Icon,
  UploadIcon,
} from '@/components/common/icons';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { CaseDetail } from '../../../../lib/api/physio/cases';
import { useIsMobile } from '@/lib/hooks/use-mobile';
import { caseSeverityLabel, caseStatusLabel, caseTimeline, STATUS_TONE } from './caseFormat';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

const caseType = (value: string | null) => {
  const key = value?.toLowerCase().replace(/[- ]/g, '');
  return key && ['acute', 'chronic', 'subacute', 'postoperative', 'traumatic', 'overuse'].includes(key) ? text('type_' + key) : value;
};

/** Case type, severity, body area (unless the title names it) and the timeline ("Since May 01, 2026" or "May 01, 2026 to Jun 02, 2026"). */
function metaItems(data: CaseDetail, locale: ReturnType<typeof useLocale>['locale']): CaseMetaItem[] {
  const severityLabel = caseSeverityLabel(data);
  const severity = severityLabel ? text('meta_severity', { level: severityLabel }) : null;
  const timeline = caseTimeline(data, locale);
  const bodyArea = data.body_area?.trim() && (data.title ?? '').toLowerCase().includes(data.body_area.trim().toLowerCase()) ? null : data.body_area;

  const items: Array<{ text: string | null | undefined; severity?: string | null }> = [
    { text: caseType(data.injury_type) },
    { text: severity, severity: data.severity },
    { text: bodyArea },
    { text: timeline },
  ];

  return items.filter((item): item is CaseMetaItem => typeof item.text === 'string' && item.text.trim() !== '');
}

/**
 * The case header: title, status pill, the quiet meta line, "Add session" (open case), "Case brief" (from 1024px,
 * when enabled) and the More menu. Below 1024px the brief moves into the menu. Closed cases keep today's rules:
 * no Add session, Upload, Discharge, Edit, Close or Delete; Reopen has no confirm. Customize layout shows on every case.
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
  onCustomize,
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
  /** Customize layout: which case tabs this therapist sees. */
  onCustomize: () => void;
  onClose: () => void;
  onReopen: () => void;
  onDelete: () => void;
}) {
  const { locale } = useLocale();
  const closed = data.closed;
  const phone = useIsMobile();
  const statusText = caseStatusLabel(data);
  const meta = metaItems(data, locale);
  const tone = STATUS_TONE[data.status] ?? 'neutral';

  const menu = (
    <DropdownMenu
      align="end"
      appearance="physio"
      label={text('more_case_actions')}
      trigger={(
        <Button variant="outlined" size="record" faceClassName={caseIconAction} type="button" iconOnly aria-label={text('more_case_actions')} icon={<Icon icon={EllipsisIcon} />}>{text('more')}</Button>
      )}
    >
      {!wide && data.brief_enabled ? <DropdownMenuItem writes icon={<Icon icon={SparklesIcon} />} onSelect={onBrief}>{text('case_brief')}</DropdownMenuItem> : null}
      {closed ? null : <DropdownMenuItem writes icon={<Icon icon={UploadIcon} />} onSelect={onUpload}>{text('upload_document')}</DropdownMenuItem>}
      <DropdownMenuItem icon={<Icon icon={DownloadIcon} />} disabled={exporting} onSelect={onExport}>
        {exporting ? t('physio.case_export.queuing') : t('physio.case_export.export_case')}
      </DropdownMenuItem>
      {closed ? null : <DropdownMenuItem writes icon={<Icon icon={FileTextIcon} />} onSelect={onDischarge}>{text('discharge_summary')}</DropdownMenuItem>}
      <DropdownMenuItem writes icon={<Icon icon={SlidersHorizontalIcon} />} onSelect={onCustomize}>{text('customize_layout')}</DropdownMenuItem>
      <DropdownMenuSeparator />
      {closed ? null : <DropdownMenuItem writes icon={<Icon icon={PencilIcon} />} onSelect={onEdit}>{text('edit_case_details')}</DropdownMenuItem>}
      {closed ? (
        <DropdownMenuItem writes icon={<Icon icon={ArchiveRestoreIcon} />} disabled={reopening} onSelect={onReopen}>{text('reopen_case')}</DropdownMenuItem>
      ) : (
        <DropdownMenuItem writes icon={<Icon icon={ArchiveIcon} />} onSelect={onClose}>{text('close_case')}</DropdownMenuItem>
      )}
      {closed ? null : (
        <>
          <DropdownMenuSeparator />
          <DropdownMenuItem writes tone="danger" icon={<Icon icon={Trash2Icon} />} onSelect={onDelete}>{text('delete_case')}</DropdownMenuItem>
        </>
      )}
    </DropdownMenu>
  );

  // Brief first, then Add session beside it, then the horizontal ··· menu.
  const actions: ReactNode = (
    <>
      {wide && data.brief_enabled ? (
        <SoftButton writes tone="info" icon={<Icon icon={SparklesIcon} />} onClick={onBrief}>{text('case_brief')}</SoftButton>
      ) : null}
      {closed ? null : (
        <Button writes variant="primary" size="record" faceClassName={phone ? caseIconAction : caseAction} type="button" iconOnly={phone} aria-label={text('add_session')} title={text('add_session')} icon={<Icon icon={PlusIcon} />} onClick={onAddSession}>{text('add_session')}</Button>
      )}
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
