import { useQueryClient } from '@tanstack/react-query';
import * as DocumentPicker from 'expo-document-picker';
import { File, Paths } from 'expo-file-system';
import * as Sharing from 'expo-sharing';
import { useCallback, useRef, useState } from 'react';
import { Platform } from 'react-native';
import { api, ApiError, apiForm } from '../api';
import { dropPreviousShare, keepUntilNextShare } from '../documents/shareDocument';
import { useAuth } from '../auth';
import { t } from '../i18n';
import { newKey } from '../payments/idempotency';

export type ImportLoan = { ticket: string; row: number | null; customer: string | null; lent_formatted: string | null; owed_formatted: string | null; items: number; problems: string[]; problem_count: number };
export type ImportPreview = { token: string; total: number; ready: number; with_problems: number; loans: ImportLoan[] };
export type ImportDone = { replayed: boolean; imported: number; skipped: number; skipped_tickets: string[] };

const MAX_BYTES = 1024 * 1024; // the server refuses anything bigger; say so before uploading
const SAVED = 'This file may already have been brought in. Open Old loans and check before trying again.';

const asError = (e: unknown) => (e instanceof ApiError ? e : new ApiError('server_error', 'Something went wrong. Try again.', 0));

/**
 * CSV import of old loans: pick a file, the server checks every loan and answers what is wrong (nothing is saved), then one confirm brings
 * in the loans without problems. The confirm carries ONE idempotency key per preview, so a retry after a dropped connection never books twice.
 */
export function useOldLoanImport() {
  const cache = useQueryClient();
  const { signOut } = useAuth();
  const key = useRef('');
  const busy = useRef(false);
  const [working, setWorking] = useState(false);
  const [preview, setPreview] = useState<ImportPreview | null>(null);
  const [done, setDone] = useState<ImportDone | null>(null);
  const [error, setError] = useState<ApiError | null>(null);
  const [final, setFinal] = useState(false); // the server may already have this file: never send it again

  const run = useCallback(async (job: () => Promise<void>) => {
    if (busy.current) return;
    busy.current = true; setWorking(true); setError(null);
    try { await job(); } catch (e) {
      const err = asError(e);
      if (err.status === 401 || err.code === 'session_revoked') void signOut();
      setError(err);
    } finally { busy.current = false; setWorking(false); }
  }, [signOut]);

  const pick = useCallback(() => run(async () => {
    const r = await DocumentPicker.getDocumentAsync({ type: ['text/csv', 'text/comma-separated-values', 'application/csv', 'text/plain', 'application/vnd.ms-excel', 'application/octet-stream'], copyToCacheDirectory: true, multiple: false });
    if (r.canceled || !r.assets[0]) return;
    const a = r.assets[0];
    if (a.size !== undefined && a.size > MAX_BYTES) throw new ApiError('validation_failed', 'This file is too big. Up to 1 MB (about 2000 rows) at a time.', 422, 'file');
    if (!/\.csv$/i.test(a.name)) throw new ApiError('validation_failed', 'Choose a .csv file (a spreadsheet saved as CSV).', 422, 'file');
    const form = new FormData();
    const name = a.name;
    if (Platform.OS === 'web' && a.file) form.append('file', a.file, name);
    else form.append('file', { uri: a.uri, name, type: 'text/csv' } as unknown as Blob);
    const p = await apiForm<ImportPreview>('/old-loans/import', form);
    key.current = newKey(); setFinal(false); setDone(null); setPreview(p);
  }), [run]);

  const confirm = useCallback(() => run(async () => {
    if (!preview || final) return;
    try {
      const d = await api<ImportDone>(`/old-loans/import/${encodeURIComponent(preview.token)}`, { method: 'POST', body: { idempotency_key: key.current } });
      setDone(d); setPreview(null);
      for (const k of ['old-loans', 'loans', 'customers', 'notices']) void cache.invalidateQueries({ queryKey: [k] });
    } catch (e) {
      const err = asError(e);
      if (err.status === 409 || err.status === 404) { // the server already took (or lost) this file: do not send it again
        setFinal(true);
        for (const k of ['old-loans', 'loans', 'customers']) void cache.invalidateQueries({ queryKey: [k] });
        throw new ApiError(err.code, SAVED, err.status, err.field);
      }
      throw err; // offline / 5xx: the same key and token are sent again on the next tap
    }
  }), [run, preview, final, cache]);

  const reset = useCallback(() => { setPreview(null); setDone(null); setError(null); setFinal(false); }, []);

  /** Write the server's template to a temp file and open the share sheet (save to Files, Drive, WhatsApp, a computer). */
  const shareTemplate = useCallback(() => run(async () => {
    const tpl = await api<{ filename: string; csv: string }>('/old-loans/import/template');
    if (!(await Sharing.isAvailableAsync())) throw new ApiError('sharing_unavailable', 'Sharing is not available on this device.', 0);
    dropPreviousShare();
    const file = new File(Paths.cache, tpl.filename);
    try {
      file.create({ overwrite: true }); file.writeSync(tpl.csv);
      await Sharing.shareAsync(file.uri, { mimeType: 'text/csv', UTI: 'public.comma-separated-values-text', dialogTitle: t('Old loans template') });
    } finally {
      keepUntilNextShare(file.uri);
    }
  }), [run]);

  return { pick, confirm, reset, shareTemplate, preview, done, error, busy: working, final };
}
