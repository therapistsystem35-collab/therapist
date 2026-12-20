// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byRole, hasText } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { SectionOverlay } from './SectionOverlay';
import { UploadProgress } from './UploadProgress';

describe('UploadProgress', () => {
  it('shows the rounded percent, kept between 0 and 100, while uploading', async () => {
    const page = await renderPage(
      <>
        <UploadProgress uploading progress={41.6} uploadingLabel="Uploading scan…" />
        <UploadProgress uploading progress={140} />
      </>,
    );

    expect(hasText(page.root, /Uploading scan…\s*42%/)).toBe(true);
    expect(hasText(page.root, /Uploading…\s*100%/)).toBe(true);
  });

  it('says the file is ready once done, unless told not to', async () => {
    const done = await renderPage(<UploadProgress uploading={false} progress={100} />);
    expect(byRole(done.root, 'progressbar')).toBeNull();
    expect(hasText(done.root, '✓ File ready to upload')).toBe(true);
    done.unmount();

    const quiet = await renderPage(<UploadProgress uploading={false} progress={100} showSuccess={false} />);
    expect(hasText(quiet.root, 'File ready')).toBe(false);
  });
});

describe('SectionOverlay', () => {
  it('covers the section with a status only while shown', async () => {
    const hidden = await renderPage(<SectionOverlay show={false} message="Loading cases…" />);
    expect(byRole(hidden.root, 'status')).toBeNull();
    hidden.unmount();

    const shown = await renderPage(<SectionOverlay show message="Loading cases…" />);
    expect(byRole(shown.root, 'status')?.getAttribute('aria-live')).toBe('polite');
    expect(hasText(shown.root, 'Loading cases…')).toBe(true);
  });

  it('keeps the message for screen readers behind the skeleton', async () => {
    const page = await renderPage(<SectionOverlay show variant="skeleton" message="Loading notes…" />);

    expect(hasText(byRole(page.root, 'status')!, 'Loading notes…')).toBe(true);
  });
});
