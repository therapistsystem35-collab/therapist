// @vitest-environment jsdom
import { act, useEffect } from 'react';
import { describe, expect, it } from 'vitest';
import { waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { usePatientProfile, useSaveSleepPattern } from './patientProfile';
import { useMedicalHistory, useUploadHealthDocument } from './patientRecord';

/*
 * The profile (patientProfile.ts) and record (patientRecord.ts) modules share one per-patient root key:
 * a write in either refreshes the other's queries for that patient, and leaves other patients alone.
 */

const PROFILE = 'GET /physio/patients/:id/profile';
const HISTORY = 'GET /physio/patients/:id/medical-history';

const writes: { upload?: ReturnType<typeof useUploadHealthDocument>; sleep?: ReturnType<typeof useSaveSleepPattern> } = {};

function PatientReads({ id }: { id: string }) {
  usePatientProfile(id);
  useMedicalHistory(id);
  return null;
}

function PatientWrites({ id }: { id: string }) {
  const upload = useUploadHealthDocument(id);
  const sleep = useSaveSleepPattern(id);
  useEffect(() => {
    writes.upload = upload;
    writes.sleep = sleep;
  });
  return null;
}

async function mount() {
  const page = await renderPage(
    <>
      <PatientReads id="p1" />
      <PatientReads id="p2" />
      <PatientWrites id="p1" />
    </>,
    {
      routes: {
        [PROFILE]: { data: { name: 'Ali' } },
        [HISTORY]: { data: { name: 'Ali', documents: [] } },
        'POST /physio/patients/:id/medical-history/documents': { data: { id: 'd1' } },
        'PUT /physio/patients/:id/sleep-pattern': { data: { sleep_pattern: 'Light' } },
      },
    },
  );
  await waitFor(() => page.api.calls(PROFILE).length === 2 && page.api.calls(HISTORY).length === 2, 'the first reads');
  const callsFor = (key: string, id: string) => page.api.calls(key).filter((request) => request.url === `/physio/patients/${id}/${key === PROFILE ? 'profile' : 'medical-history'}`).length;
  return { page, callsFor };
}

describe('physio per-patient cache root', () => {
  it('refetches the profile after a health document upload, only for that patient', async () => {
    const { callsFor } = await mount();

    await act(async () => {
      writes.upload?.mutate({ file: new File(['x'], 'mri.pdf', { type: 'application/pdf' }), category: '' });
    });

    await waitFor(() => callsFor(PROFILE, 'p1') === 2, 'the profile to refetch');
    expect(callsFor(HISTORY, 'p1')).toBe(2);
    expect(callsFor(PROFILE, 'p2')).toBe(1);
    expect(callsFor(HISTORY, 'p2')).toBe(1);
  });

  it('refetches the medical history after a sleep pattern save from the profile module', async () => {
    const { callsFor } = await mount();

    await act(async () => {
      writes.sleep?.mutate('Light');
    });

    await waitFor(() => callsFor(HISTORY, 'p1') === 2, 'the medical history to refetch');
    expect(callsFor(PROFILE, 'p1')).toBe(2);
    expect(callsFor(HISTORY, 'p2')).toBe(1);
  });
});
