// @vitest-environment jsdom
import { AxiosError, type AxiosResponse, type InternalAxiosRequestConfig } from 'axios';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { byRole, flush, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { toast } from '../toast/toast';
import { useDocumentUrl } from './documentUrl';

vi.mock('../toast/toast', () => ({ toast: vi.fn() }));

function failure(status: number): AxiosError {
  const config = { headers: {} } as InternalAxiosRequestConfig;
  const response = { status, statusText: '', data: {}, headers: {}, config } as AxiosResponse;
  return new AxiosError('Request failed', AxiosError.ERR_BAD_REQUEST, config, null, response);
}

function OpenFile({ fetchUrl }: { fetchUrl: (id: number) => Promise<string> }) {
  const open = useDocumentUrl(fetchUrl, 'Could not open the file');
  return (
    <>
      <button type="button" onClick={() => open.mutate(7)}>
        Open
      </button>
      {open.data ? <p>Link: {open.data}</p> : null}
    </>
  );
}

async function openWith(fetchUrl: (id: number) => Promise<string>) {
  const page = await renderPage(<OpenFile fetchUrl={fetchUrl} />);
  await press(byRole(page.root, 'button', 'Open'));
  await flush();
  return page;
}

beforeEach(() => vi.mocked(toast).mockClear());

describe('useDocumentUrl', () => {
  it('returns the link without a toast', async () => {
    const fetchUrl = vi.fn(async (id: number) => `/files/${id}.pdf`);
    const page = await openWith(fetchUrl);

    expect(fetchUrl).toHaveBeenCalledWith(7, expect.anything());
    expect(hasText(page.root, 'Link: /files/7.pdf')).toBe(true);
    expect(toast).not.toHaveBeenCalled();
  });

  it('toasts its failure title when the link could not be made', async () => {
    await openWith(async () => {
      throw failure(404);
    });

    expect(toast).toHaveBeenCalledWith({ title: 'Could not open the file', status: 'danger' });
  });

  it('stays quiet when the session expired', async () => {
    await openWith(async () => {
      throw failure(401);
    });
    await openWith(async () => {
      throw failure(419);
    });

    expect(toast).not.toHaveBeenCalled();
  });
});
