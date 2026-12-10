// The report filters as a query string. The server validates every value again (the web's DhiranListFilters); this only leaves out
// what is still half typed, so a screen never shows a validation error while someone is writing a date or a name.

export type ReportFilters = Partial<Record<'search' | 'period' | 'from' | 'to' | 'status' | 'metal' | 'maturing' | 'overdue' | 'cash' | 'amount_min' | 'amount_max', string>>;

export const realDate = (d = '') => /^\d{4}-\d{2}-\d{2}$/.test(d) && !Number.isNaN(Date.parse(d)) && new Date(d).toISOString().slice(0, 10) === d;
export const datesBackwards = (f: ReportFilters) => f.period === 'custom' && realDate(f.from) && realDate(f.to) && f.from! > f.to!;
/** Digits typed on the number pad become YYYY-MM-DD. */
export const typedDate = (v: string) => { const d = v.replace(/\D/g, '').slice(0, 8); return [d.slice(0, 4), d.slice(4, 6), d.slice(6)].filter(Boolean).join('-'); };

export function reportQuery(f: ReportFilters): string {
  const out: ReportFilters = { ...f, search: (f.search ?? '').trim() };
  if (out.search!.length < 2) delete out.search; // as on the loans list
  const custom = f.period === 'custom' && !datesBackwards(f);
  if (!custom || !realDate(out.from)) delete out.from;
  if (!custom || !realDate(out.to)) delete out.to;
  if (out.period === 'custom' && !out.from && !out.to) delete out.period; // nothing typed yet: not "since 2000"
  return Object.entries(out).filter(([, v]) => v).map(([k, v]) => `&${k}=${encodeURIComponent(v as string)}`).join('');
}
