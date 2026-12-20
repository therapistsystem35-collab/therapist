// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { byLabel, byRole, hasText, press, textOf } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Field } from './Field';
import { InfoActions, InfoGroup, InfoGroups } from './InfoGroup';
import { LockedValue } from './LockedValue';
import { LockNotice, RecordFieldLabel, RecordFormCard, RecordFormSection, RecordHeadBadges, RecordSaveBar } from './RecordForm';
import { StatePill } from './StatePill';

describe('RecordForm', () => {
  it('names the card by its eyebrow and keeps the aside, the lock line and the subsection titles readable', async () => {
    const page = await renderPage(
      <RecordFormCard eyebrow="Identity & Contact" subtitle={<LockNotice>Identity is locked.</LockNotice>} aside={<RecordHeadBadges><StatePill tone="success">Files access: Accepted</StatePill></RecordHeadBadges>}>
        <Field id="rf-first" label={<RecordFieldLabel hint="(Town · Street)">First name</RecordFieldLabel>}>
          <LockedValue appearance="record" id="rf-first" value="Rana" />
        </Field>
        <RecordFormSection title="Emergency contact" description="Name and phone" />
      </RecordFormCard>,
      { panel: null },
    );

    expect(textOf(byRole(page.root, 'heading', 'Identity & Contact'))).toBe('Identity & Contact');
    expect(page.root.querySelector('output')?.textContent).toBe('Identity is locked.');
    expect(page.root.querySelector('[data-tone="success"]')?.textContent).toBe('Files access: Accepted');
    expect(byRole(page.root, 'heading', 'Emergency contact')).not.toBeNull();
    expect(hasText(page.root, 'Name and phone')).toBe(true);
    expect(byLabel(page.root, /First name/)?.hasAttribute('readonly')).toBe(true);
  });

  it('keeps Save off and Discard away until there is something unsaved, and submits the named form', async () => {
    let discarded = 0;
    const clean = await renderPage(<RecordSaveBar formId="f1" dirty={false} note="No unsaved changes" saveLabel="Save changes" discardLabel="Discard" />, { panel: null });
    expect(byRole(clean.root, 'button', 'Save changes')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(clean.root, 'button', 'Discard')).toBeNull();
    clean.unmount();

    const dirty = await renderPage(
      <RecordSaveBar formId="f1" dirty note="Unsaved changes" saveLabel="Save changes" discardLabel="Discard" onDiscard={() => { discarded += 1; }} />,
      { panel: null },
    );
    const save = byRole(dirty.root, 'button', 'Save changes');
    expect(save?.hasAttribute('disabled')).toBe(false);
    expect(save?.getAttribute('type')).toBe('submit');
    expect(save?.getAttribute('form')).toBe('f1');
    expect(dirty.root.querySelector('[data-dirty]')).not.toBeNull();
    await press(byRole(dirty.root, 'button', 'Discard'));
    expect(discarded).toBe(1);
  });

  it('lays out a details box and stacked tiles without changing the rows', async () => {
    const page = await renderPage(
      <InfoGroups details>
        <InfoGroup details title="Additional details" rows={[{ label: 'Address', value: 'Beirut' }, { label: 'Blood type', value: null }]} />
        <InfoActions stacked label="Shortcuts" />
      </InfoGroups>,
      { panel: null },
    );

    expect(hasText(page.root, 'Beirut')).toBe(true);
    expect(page.root.querySelectorAll('[data-empty]')).toHaveLength(1);
    expect(byRole(page.root, 'group', 'Shortcuts')).not.toBeNull();
  });
});
