import { Link } from 'react-router-dom';

export interface BreadcrumbItem {
  label: string;
  url?: string | null;
}

/** In-page breadcrumb. An item without a url is the current page. */
export function Breadcrumb({ items, truncate = false }: { items: BreadcrumbItem[]; truncate?: boolean }) {
  return (
    <nav aria-label="Breadcrumb">
      <ol className={`flex items-center gap-1 text-label text-muted-foreground ${truncate ? 'min-w-0' : ''}`}>
        {items.map((item, index) => {
          const isCurrent = item.url === undefined || item.url === null || item.url === '';
          return (
            <li key={`${index}-${item.label}`} className={`flex items-center gap-1 ${truncate ? 'min-w-0' : ''}`}>
              {index > 0 && <span aria-hidden="true">/</span>}
              {isCurrent ? (
                <span className={`text-foreground ${truncate ? 'truncate' : ''}`} aria-current="page" title={item.label}>
                  {item.label}
                </span>
              ) : (
                <Link className={`text-primary ${truncate ? 'truncate' : ''}`} to={item.url as string}>
                  {item.label}
                </Link>
              )}
            </li>
          );
        })}
      </ol>
    </nav>
  );
}
