import { Fragment } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import type { Breadcrumb } from '../../lib/shell/pageMeta';
import { ShellLink } from '../shared/ShellLink';
import { cn } from '@/lib/cn';
import { ChevronGlyph } from './icons';
import {
  breadcrumbClass,
  breadcrumbDesktopOnlyClass,
  breadcrumbItemClass,
  breadcrumbLinkClass,
  breadcrumbListClass,
  breadcrumbPageClass,
  breadcrumbSeparatorClass,
} from './classes';

/** Production x-laralcn.breadcrumb in the top bar: every crumb but the last is for desktops; phones show the brand instead. */
export function PatientBreadcrumb({ crumbs }: { crumbs: Breadcrumb[] }) {
  const { t } = useT();
  // The panel label ("Patient") reads "Your treatment" here.
  const label = (text: string) => (text === 'Patient' ? t('patient.shell.root_crumb') : text);

  return (
    <nav className={breadcrumbClass} data-pt="breadcrumb" aria-label={t('patient.shell.breadcrumb')}>
      <ol className={breadcrumbListClass}>
        {crumbs.map((crumb, index) => {
          const last = index === crumbs.length - 1;
          return (
            <Fragment key={`${index}-${crumb.url ?? crumb.label}`}>
              {index > 0 ? (
                <li className={cn(breadcrumbDesktopOnlyClass, breadcrumbSeparatorClass)} role="presentation" aria-hidden="true">
                  <ChevronGlyph />
                </li>
              ) : null}
              <li className={cn(breadcrumbItemClass, last ? 'inline-flex' : breadcrumbDesktopOnlyClass)}>
                {crumb.url ? (
                  <ShellLink href={crumb.url} className={breadcrumbLinkClass}>
                    {label(crumb.label)}
                  </ShellLink>
                ) : (
                  <span className={breadcrumbPageClass} role="link" aria-disabled="true" aria-current="page">
                    {label(crumb.label)}
                  </span>
                )}
              </li>
            </Fragment>
          );
        })}
      </ol>
    </nav>
  );
}
