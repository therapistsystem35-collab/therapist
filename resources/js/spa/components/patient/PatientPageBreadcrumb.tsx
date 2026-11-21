import { Link } from 'react-router-dom';
import { t } from '@/lib/i18n/t';
import type { Breadcrumb } from '../../lib/shell/pageMeta';

/**
 * Production x-ui.breadcrumb (class pt-desktop-breadcrumb, truncate) in the page body: desktops only, in addition to the shell trail.
 * Its separator is the CSS slash of tl-breadcrumb, not a chevron.
 */
export function PatientPageBreadcrumb({ items, labelKey }: { items: Breadcrumb[]; labelKey: 'patient.therapist_detail_page.breadcrumb' | 'patient.case_detail_page.breadcrumb' }) {
  return (
    <nav className="tl-breadcrumb pt-desktop-breadcrumb" data-pt="page-breadcrumb" aria-label={t(labelKey)}>
      <ol className="tl-breadcrumb__list tl-breadcrumb__list--truncate">
        {items.map((item, index) => (
          <li className="tl-breadcrumb__item" key={`${index}-${item.url ?? item.label}`}>
            {item.url ? (
              <Link className="tl-breadcrumb__link" to={item.url}>{item.label}</Link>
            ) : (
              <span className="tl-breadcrumb__current" aria-current="page" title={item.label} dir="auto">{item.label}</span>
            )}
          </li>
        ))}
      </ol>
    </nav>
  );
}
