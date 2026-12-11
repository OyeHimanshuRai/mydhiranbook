// Pure date helpers for the date pickers. Everything is in LOCAL time: a Date picked at 23:30 in India stays that day
// (toISOString would shift it to the previous UTC day).

const pad = (n: number) => String(n).padStart(2, '0');

/** YYYY-MM-DD -> DD-MM-YYYY for showing; '' (or anything else) -> ''. */
export const toDisplay = (ymd: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(ymd); return m ? `${m[3]}-${m[2]}-${m[1]}` : ''; };

/** Date -> YYYY-MM-DD using the phone's local calendar day. */
export const fromDate = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;

/** YYYY-MM-DD -> local Date at midnight, or null when it is not a real calendar day. */
export const parseYmd = (ymd: string): Date | null => {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(ymd);
  if (!m) return null;
  const d = new Date(+m[1], +m[2] - 1, +m[3]);
  return fromDate(d) === ymd ? d : null;
};

/** Today as YYYY-MM-DD on the phone's calendar. */
export const todayYmd = () => fromDate(new Date());

/** Epoch ms -> "10 Dec, 4:05 pm" in the phone's local time. */
export const formatDateTime = (ms: number) => {
  const d = new Date(ms);
  return `${d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short' })}, ${d.toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit', hour12: true }).toLowerCase()}`;
};
