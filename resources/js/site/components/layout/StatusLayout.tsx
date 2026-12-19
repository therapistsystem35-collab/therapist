import type { ReactNode } from 'react';
import type { StatusIcon } from '@site/errors/StatusIcons';

export type StatusTone = 'info' | 'warning' | 'danger';

/**
 * A full-height page with one centred card and no site nav: the HTTP error and maintenance pages
 *. `title` is the page's <h1>. Renders on the server
 * and needs no JavaScript, so the prerendered 500/502/503 pages use it too.
 */
export function StatusLayout({
  icon: IconComponent,
  tone = 'info',
  code,
  title,
  message,
  actions,
}: {
  icon: StatusIcon;
  tone?: StatusTone;
  code?: ReactNode;
  title: ReactNode;
  message?: ReactNode;
  actions?: ReactNode;
}) {
  return (
    <div className="status-page tl-support-background">
      <main id="main-content" className="status-card">
        <span aria-hidden="true" className={`status-icon status-icon--${tone}`}>
          <IconComponent />
        </span>
        <div className="status-text">
          {code !== undefined ? <p className="status-code">{code}</p> : null}
          <h1 className="status-title">{title}</h1>
          {message !== undefined ? <p className="status-message">{message}</p> : null}
        </div>
        {actions !== undefined ? <div className="status-actions">{actions}</div> : null}
      </main>
    </div>
  );
}
