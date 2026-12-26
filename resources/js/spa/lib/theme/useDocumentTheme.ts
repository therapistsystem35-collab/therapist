import { useEffect, useState } from 'react';

function read(): string {
  return document.documentElement.getAttribute('data-theme') ?? 'colored';
}

/** The applied html[data-theme] (colored | white | dark), updated live when the theme bootstrap switches it. */
export function useDocumentTheme(): string {
  const [theme, setTheme] = useState(read);

  useEffect(() => {
    const observer = new MutationObserver(() => setTheme(read()));
    observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    return () => observer.disconnect();
  }, []);

  return theme;
}
