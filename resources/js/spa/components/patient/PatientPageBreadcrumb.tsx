import { Link } from 'react-router-dom';
import { t } from '@/lib/i18n/t';
import type { Breadcrumb } from '../../lib/shell/pageMeta';

/** A slash between crumbs (production's CSS separator), then the truncating last crumb. */
const itemClass =
  "inline-flex items-center min-w-0 last:max-w-full not-first:before:content-['/'] not-first:before:mx-[0.35rem] not-first:before:text-inherit not-first:before:font-normal dark:text-white";

const linkClass = 'inline-flex items-center min-h-[44px] min-w-[44px] text-pt-crumb-link font-semibold no-underline [&:hover]:text-pt-crumb-link-hover';

const currentClass =
  'inline-block max-w-[min(100%,22rem)] overflow-hidden text-ellipsis whitespace-nowrap align-bottom text-inherit font-normal upto-767:max-w-[min(100%,12.5rem)] dark:text-white';

/**
 * Production x-ui.breadcrumb (truncate) in the page body: desktops only, in addition to the shell trail. Its separator is a
 * CSS slash, not a chevron. Production's dark forces its text white (dark-overrides.css: li, a, span). pt-desktop-breadcrumb is
 * a test hook.
 */
export function PatientPageBreadcrumb({ items, labelKey }: { items: Breadcrumb[]; labelKey: 'patient.therapist_detail_page.breadcrumb' | 'patient.case_detail_page.breadcrumb' }) {
  return (
    <nav className="pt-desktop-breadcrumb hidden m-0 mb-4 min-w-0 max-w-full text-[0.8125rem] leading-[1.4] text-pt-crumb-text md:block" data-pt="page-breadcrumb" aria-label={t(labelKey)}>
      <ol className="flex flex-wrap items-center list-none m-0 p-0 min-w-0 max-w-full">
        {items.map((item, index) => (
          <li className={itemClass} key={`${index}-${item.url ?? item.label}`}>
            {item.url ? (
              <Link className={linkClass} to={item.url}>{item.label}</Link>
            ) : (
              <span className={currentClass} aria-current="page" title={item.label} dir="auto">{item.label}</span>
            )}
          </li>
        ))}
      </ol>
    </nav>
  );
}
