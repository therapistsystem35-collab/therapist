import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import '../../css/public-site.css';
import { PublicPreviewApp } from './PublicPreviewApp';

declare global {
    interface Window {
        __PUBLIC_REACT__?: {
            locale: string;
            direction: 'ltr' | 'rtl';
            page: string;
            preview: boolean;
        };
    }
}

const rootElement = document.getElementById('public-react-root');

if (!rootElement) {
    throw new Error('Missing #public-react-root mount node.');
}

createRoot(rootElement).render(
    <StrictMode>
        <PublicPreviewApp />
    </StrictMode>,
);
