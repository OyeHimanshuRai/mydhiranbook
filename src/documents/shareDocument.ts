import { File } from 'expo-file-system';
import * as Print from 'expo-print';
import * as Sharing from 'expo-sharing';
import { apiText } from '../api';

export type DocRow = { key: string; label: string; payment_id?: number; available: boolean; reason?: string; height_pt?: number };

const A4 = { width: 595, height: 842 }; // points
const TAG_MM = 58; // the web's default bill roll; the tag is one narrow slip
const TAG_WIDTH = Math.round((TAG_MM / 25.4) * 72);
const TAG_HEIGHT = { fallback: 420, min: 220, max: 1600 }; // points; the server sends the slip's own height (items and wrapped lines) as height_pt
const tagSize = (d: DocRow) => {
  const h = d.height_pt;
  return { width: TAG_WIDTH, height: typeof h === 'number' && Number.isFinite(h) ? Math.round(Math.min(TAG_HEIGHT.max, Math.max(TAG_HEIGHT.min, h))) : TAG_HEIGHT.fallback };
};
const NO_SHARING = 'Sharing is not available on this device.';

// The share sheet closes before the receiving app (WhatsApp, Gmail, Drive) has finished reading the file, so a shared temp file is
// kept until the next share starts (or the system clears the cache), never deleted the moment shareAsync resolves.
let lastShared: string[] = [];
/** Deletes the files of the previous share; call before making a new one. */
export function dropPreviousShare(): void {
  for (const uri of lastShared) { try { const f = new File(uri); if (f.exists) f.delete(); } catch { /* the system clears the cache anyway */ } }
  lastShared = [];
}
/** Keeps this file until the next share. */
export function keepUntilNextShare(uri: string): void { lastShared.push(uri); }

export const rowId = (d: DocRow) => `${d.key}:${d.payment_id ?? ''}`;

const pathFor = (loanId: number, d: DocRow) =>
  `/loans/${loanId}/documents/${d.key}${d.key === 'payment_receipt' ? `/${d.payment_id}` : d.key === 'item_tag' ? `?w=${TAG_MM}` : ''}`;

/**
 * Fetch the server's printable page (self-contained HTML: inline styles, no scripts), turn it into a PDF on the phone and open the share sheet.
 * Rupee sign and Devanagari come from the device fonts; nothing is loaded from the network while printing. The temp PDF is deleted at the next share.
 * Throws ApiError (offline, 401, 404, business_rule...) from the fetch; any other failure becomes a plain sentence.
 */
export async function shareDocument(loanId: number, d: DocRow, title: string): Promise<void> {
  const html = await apiText(pathFor(loanId, d)); // ApiError passes through untouched
  dropPreviousShare();
  let uri: string | null = null;
  try {
    if (!(await Sharing.isAvailableAsync())) throw new Error(NO_SHARING);
    uri = (await Print.printToFileAsync({ html, ...(d.key === 'item_tag' ? tagSize(d) : A4) })).uri;
    try { // the share sheet shows the file name, so give it a readable one instead of the random id
      const file = new File(uri);
      file.rename(`${title.replace(/[^A-Za-z0-9._-]+/g, '-').replace(/-{2,}/g, '-').replace(/^-+|-+$/g, '') || 'document'}.pdf`);
      uri = file.uri;
    } catch { /* keep the random name; sharing still works */ }
    await Sharing.shareAsync(uri, { mimeType: 'application/pdf', UTI: 'com.adobe.pdf', dialogTitle: title });
  } catch (e) {
    throw e instanceof Error && e.message === NO_SHARING ? e : new Error('Could not create the PDF. Try again.');
  } finally {
    if (uri) keepUntilNextShare(uri);
  }
}
