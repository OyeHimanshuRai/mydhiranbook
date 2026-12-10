import { useEffect, useState } from 'react';
import { Text, TextInput, View } from 'react-native';
import { FilterGroup, FilterSheet } from '../FilterSheet';
import { useT } from '../i18n';
import { ErrorBox, ui } from '../more/common';
import { ReportKey } from '../more/types';
import { color, space } from '../theme';
import { DateField } from '../DateField';
import { datesBackwards, ReportFilters, reportQuery } from './query';

type Field = 'search' | 'period' | 'status' | 'metal' | 'amount' | 'maturing' | 'overdue' | 'cash';

// The same filters each web report offers (resources/views/dhiran/reports/*.blade.php), with the web's choices.
const FIELDS: Record<ReportKey, Field[]> = {
  active: ['search', 'period', 'metal', 'amount', 'maturing'],
  overdue: ['search', 'metal', 'amount', 'overdue'],
  interest: ['search', 'period'],
  forfeiture: ['search', 'period', 'metal', 'amount'],
  cashbook: ['period', 'cash'],
  profitability: ['search', 'period', 'status', 'metal', 'amount'],
};
const PERIOD_LABEL: Partial<Record<ReportKey, string>> = { active: 'Loan date', interest: 'Paid in', forfeiture: 'Forfeited in', profitability: 'Loans given in' };
const DEFAULT_MONTH: ReportKey[] = ['interest', 'cashbook', 'profitability']; // the server defaults these to this month
const PERIODS: [string, string][] = [['today', 'Today'], ['this_month', 'This month'], ['last_month', 'Last month'], ['this_quarter', 'This quarter'], ['last_quarter', 'Last quarter'], ['this_fy', 'This financial year'], ['last_fy', 'Last financial year'], ['custom', 'Custom dates']];
const CHOICES = {
  status: ['Status', [['pending_evidence', 'Awaiting evidence'], ['active', 'Active'], ['closed', 'Closed'], ['renewed', 'Renewed'], ['forfeited', 'Forfeited'], ['cancelled', 'Cancelled']]],
  metal: ['Metal', [['gold', 'Gold'], ['silver', 'Silver'], ['other', 'Other']]],
  overdue: ['Days late', [['1-30', '1–30 days late'], ['31-90', '31–90 days late'], ['90+', 'Over 90 days late']]],
  maturing: ['Maturing', [['7', 'Due in 7 days'], ['30', 'Due in 30 days']]],
  cash: ['Money', [['in', 'Money in'], ['out', 'Money out']]],
} as const;
const AMOUNTS: [string, string, string][] = [['', '25000', 'Under ₹25k'], ['25000', '100000', '₹25k – 1L'], ['100000', '500000', '₹1L – 5L'], ['500000', '', 'Over ₹5L']];

/** One report's search and filters: `query` is what to add to the report and export addresses; `sheet` is the filter drawer. */
export function useReportFilters(rkey: ReportKey) {
  const t = useT();
  const fields = FIELDS[rkey];
  const [f, setF] = useState<ReportFilters>({});
  const [customAmount, setCustomAmount] = useState(false);
  const [open, setOpen] = useState(false);
  const set = (change: ReportFilters) => setF((p) => ({ ...p, ...change }));

  // One short pause covers typing in the search box, the dates and the amounts.
  const live = reportQuery(f);
  const [query, setQuery] = useState('');
  useEffect(() => {
    const id = setTimeout(() => setQuery(live), 350);
    return () => clearTimeout(id);
  }, [live]);

  const defPeriod = DEFAULT_MONTH.includes(rkey) ? 'this_month' : '';
  const preset = AMOUNTS.findIndex(([lo, hi]) => (f.amount_min ?? '') === lo && (f.amount_max ?? '') === hi);
  const amount = customAmount ? 'custom' : preset >= 0 ? String(preset) : '';

  const input = (label: string, value: string | undefined, onChange: (v: string) => void, placeholder: string) => (
    <View style={{ flex: 1, gap: space.xs }}>
      <Text style={ui.hint}>{t(label)}</Text>
      <TextInput style={ui.input} value={value ?? ''} onChangeText={onChange} keyboardType="number-pad" placeholder={placeholder} placeholderTextColor={color.soft} accessibilityLabel={t(label)} />
    </View>
  );
  const digits = (v: string) => v.replace(/\D/g, '').slice(0, 10);

  const dates = f.period === 'custom' ? (
    <>
      <View style={ui.row}>
        <DateField style={{ flex: 1 }} label={t('From date')} value={f.from ?? ''} onChange={(v) => set({ from: v })} maximumDate={f.to || undefined} clearable error={datesBackwards(f)} />
        <DateField style={{ flex: 1 }} label={t('To date')} value={f.to ?? ''} onChange={(v) => set({ to: v })} minimumDate={f.from || undefined} clearable error={datesBackwards(f)} />
      </View>
      {datesBackwards(f) ? <ErrorBox text={t('The end date is before the start date.')} /> : null}
    </>
  ) : null;
  const amounts = customAmount ? (
    <View style={ui.row}>
      {input('From ₹', f.amount_min, (v) => set({ amount_min: digits(v) }), '0')}
      {input('To ₹', f.amount_max, (v) => set({ amount_max: digits(v) }), t('Any'))}
    </View>
  ) : null;

  const groups: FilterGroup[] = [];
  if (fields.includes('period')) {
    // The sheet treats '' as "no filter", so the report's own default period is the '' option.
    const periods = (defPeriod ? PERIODS : [['', 'Any time'] as [string, string], ...PERIODS]).map(([k, label]) => ({ value: k === defPeriod ? '' : k, label }));
    groups.push({ key: 'period', label: PERIOD_LABEL[rkey] ?? 'Period', options: periods, value: f.period ?? '', below: dates, onChange: (v) => set(v === 'custom' ? { period: v } : { period: v, from: '', to: '' }) });
  }
  for (const key of ['status', 'metal', 'overdue', 'maturing', 'cash'] as const) {
    if (!fields.includes(key)) continue;
    const [label, options] = CHOICES[key];
    groups.push({ key, label, options: [{ value: '', label: 'Any' }, ...options.map(([value, text]) => ({ value, label: text }))], value: f[key] ?? '', onChange: (v) => set({ [key]: v }) });
  }
  if (fields.includes('amount')) {
    groups.push({
      key: 'amount', label: 'Loan amount', value: amount, below: amounts,
      options: [{ value: '', label: 'Any' }, ...AMOUNTS.map(([, , label], i) => ({ value: String(i), label })), { value: 'custom', label: 'Custom amounts' }],
      onChange: (v) => {
        setCustomAmount(v === 'custom');
        if (v !== 'custom') set({ amount_min: AMOUNTS[Number(v || -1)]?.[0] ?? '', amount_max: AMOUNTS[Number(v || -1)]?.[1] ?? '' });
      },
    });
  }

  const sheet = open ? <FilterSheet groups={groups} onClose={() => setOpen(false)} /> : null;

  const count = groups.filter((g) => g.value !== '').length;
  return {
    query,
    filtered: query !== '',
    sheet,
    button: { count, onPress: () => setOpen(true) },
    search: fields.includes('search')
      ? { value: f.search ?? '', onChange: (v: string) => set({ search: v }), placeholder: t('Loan no., name or mobile'), keepActions: true }
      : undefined,
  };
}
