// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { renderPage } from '@/test/renderPage';
import { clearModalDrafts, useModalDraft, type ModalDraft } from './useModalDraft';

type Form = { name: string };

function Probe({ draftKey, out }: { draftKey: string; out: { draft?: ModalDraft<Form> } }) {
  out.draft = useModalDraft<Form>(draftKey);
  return null;
}

async function draftFor(key: string): Promise<ModalDraft<Form>> {
  const out: { draft?: ModalDraft<Form> } = {};
  await renderPage(<Probe draftKey={key} out={out} />, { panel: null });
  return out.draft as ModalDraft<Form>;
}

afterEach(() => clearModalDrafts());

describe('useModalDraft', () => {
  it('has nothing until a draft is saved, then reads back a copy', async () => {
    const draft = await draftFor('modal-booking:p1');
    expect(draft.read()).toBeNull();

    const value = { name: 'Rana' };
    draft.save(value);
    value.name = 'changed later';

    expect(draft.read()).toEqual({ name: 'Rana' });
    expect(draft.read()).not.toBe(draft.read());
  });

  it('shares a draft per key across mounts and keeps keys apart', async () => {
    (await draftFor('modal-booking:p1')).save({ name: 'Rana' });

    expect((await draftFor('modal-booking:p1')).read()).toEqual({ name: 'Rana' });
    expect((await draftFor('modal-booking:p2')).read()).toBeNull();
  });

  it('forgets a cleared draft, and never touches localStorage', async () => {
    const draft = await draftFor('modal-booking:p1');
    draft.save({ name: 'Rana' });
    expect(window.localStorage.length).toBe(0);
    expect(window.sessionStorage.length).toBe(0);

    draft.clear();
    expect(draft.read()).toBeNull();
  });
});
