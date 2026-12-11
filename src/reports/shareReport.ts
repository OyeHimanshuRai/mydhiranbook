import { File, Paths } from 'expo-file-system';
import * as Print from 'expo-print';
import * as Sharing from 'expo-sharing';
import { apiText } from '../api';
import { dropPreviousShare, toShareFolder } from '../documents/shareDocument';
import { todayYmd } from '../dateFormat';
import { ReportKey } from '../more/types';

export type ReportFormat = 'pdf' | 'csv';
export type ReportMeta = { label: string; from: string | null; to: string | null };

const A4 = { width: 595, height: 842 }; // points
const NO_SHARING = 'Sharing is not available on this device.';
const safe = (s: string) => s.replace(/[^A-Za-z0-9._-]+/g, '-').replace(/-{2,}/g, '-').replace(/^-+|-+$/g, '');

/** Cash-book-2026-12 (one month), Active-loans-2026-04-01-to-2026-12-02 (a longer period), or today's date when the report has no period. */
export function reportFileName(meta: ReportMeta): string {
  const { from, to } = meta;
  const when = from && to ? (from.slice(0, 7) === to.slice(0, 7) ? from.slice(0, 7) : `${from}-to-${to}`) : todayYmd();
  return safe(`${meta.label}-${when}`) || 'report';
}

/**
 * Share a report from the server's own export (same filters and numbers as the screen): the CSV as text, or the self-contained
 * printable page turned into a PDF on the phone. The report is held only in memory and in one temp file, deleted as soon as the
 * share sheet closes; it never goes into the query cache or the offline cache.
 * Throws ApiError (locked, offline, 4xx...) from the fetch; any other failure becomes a plain sentence.
 */
export async function shareReport(rkey: ReportKey, filters: string, format: ReportFormat, meta: ReportMeta): Promise<void> {
  const name = reportFileName(meta);
  const body = await apiText(`/reports/${rkey}/export?format=${format === 'csv' ? 'csv' : 'html'}${filters}`); // ApiError passes through untouched
  dropPreviousShare();
  try {
    if (!(await Sharing.isAvailableAsync())) throw new Error(NO_SHARING);
    if (format === 'csv') {
      const csv = new File(Paths.cache, `${name}.csv`);
      csv.create({ overwrite: true });
      csv.writeSync(`﻿${body.replace(/^﻿/, '')}`); // the BOM makes Excel read the rupee sign and Indian names right
      const file = toShareFolder(csv);
      await Sharing.shareAsync(file.uri, { mimeType: 'text/csv', UTI: 'public.comma-separated-values-text', dialogTitle: name });
    } else {
      // the share sheet shows the file name, so give it a readable one instead of the random id
      const file = toShareFolder(new File((await Print.printToFileAsync({ html: body, ...A4 })).uri), `${name}.pdf`);
      await Sharing.shareAsync(file.uri, { mimeType: 'application/pdf', UTI: 'com.adobe.pdf', dialogTitle: name });
    }
  } catch (e) {
    throw e instanceof Error && e.message === NO_SHARING ? e : new Error(format === 'csv' ? 'Could not create the CSV. Try again.' : 'Could not create the PDF. Try again.'); // English keys: the screen translates e.message
  }
}
