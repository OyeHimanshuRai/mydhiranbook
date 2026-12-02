import { File, Paths } from 'expo-file-system';
import * as Print from 'expo-print';
import * as Sharing from 'expo-sharing';
import { apiText } from '../api';
import { ReportKey } from '../more/types';

export type ReportFormat = 'pdf' | 'csv';
export type ReportMeta = { label: string; from: string | null; to: string | null };

const A4 = { width: 595, height: 842 }; // points
const NO_SHARING = 'Sharing is not available on this device.';
const safe = (s: string) => s.replace(/[^A-Za-z0-9._-]+/g, '-').replace(/-{2,}/g, '-').replace(/^-+|-+$/g, '');

/** Cash-book-2026-12 (one month), Active-loans-2026-04-01-to-2026-12-02 (a longer period), or today's date when the report has no period. */
export function reportFileName(meta: ReportMeta): string {
  const { from, to } = meta;
  const when = from && to ? (from.slice(0, 7) === to.slice(0, 7) ? from.slice(0, 7) : `${from}-to-${to}`) : new Date().toISOString().slice(0, 10);
  return safe(`${meta.label}-${when}`) || 'report';
}

const query = (period: string, format: 'csv' | 'html') => `?format=${format}${period ? `&period=${encodeURIComponent(period)}` : ''}`;

/**
 * Share a report from the server's own export (same filters and numbers as the screen): the CSV as text, or the self-contained
 * printable page turned into a PDF on the phone. The report is held only in memory and in one temp file, deleted as soon as the
 * share sheet closes; it never goes into the query cache or the offline cache.
 * Throws ApiError (locked, offline, 4xx...) from the fetch; any other failure becomes a plain sentence.
 */
export async function shareReport(rkey: ReportKey, period: string, format: ReportFormat, meta: ReportMeta): Promise<void> {
  const name = reportFileName(meta);
  const body = await apiText(`/reports/${rkey}/export${query(period, format === 'csv' ? 'csv' : 'html')}`); // ApiError passes through untouched
  let file: File | null = null;
  try {
    if (!(await Sharing.isAvailableAsync())) throw new Error(NO_SHARING);
    if (format === 'csv') {
      file = new File(Paths.cache, `${name}.csv`);
      file.create({ overwrite: true });
      file.write(`﻿${body.replace(/^﻿/, '')}`); // the BOM makes Excel read the rupee sign and Indian names right
      await Sharing.shareAsync(file.uri, { mimeType: 'text/csv', UTI: 'public.comma-separated-values-text', dialogTitle: name });
    } else {
      file = new File((await Print.printToFileAsync({ html: body, ...A4 })).uri);
      try { // the share sheet shows the file name, so give it a readable one instead of the random id
        file.rename(`${name}.pdf`);
      } catch { /* keep the random name; sharing still works */ }
      await Sharing.shareAsync(file.uri, { mimeType: 'application/pdf', UTI: 'com.adobe.pdf', dialogTitle: name });
    }
  } catch (e) {
    throw e instanceof Error && e.message === NO_SHARING ? e : new Error(format === 'csv' ? 'Could not create the CSV. Try again.' : 'Could not create the PDF. Try again.'); // English keys: the screen translates e.message
  } finally {
    if (file) {
      try { if (file.exists) file.delete(); } catch { /* a temp file the system cleans up anyway */ }
    }
  }
}
