import { useRouter } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { useT } from '../i18n';
import { Dropdown } from '../Dropdown';
import { color, font, radius, space } from '../theme';
import { Btn, Card, ErrorBox, ui } from './common';
import { useOldLoanSubmit } from './useOldLoan';

type Metal = 'gold' | 'silver' | 'other';
type Item = { description: string; metal: Metal; purity: string; gross: string; stone: string; rate: string; value: string };
const blankItem = (): Item => ({ description: '', metal: 'gold', purity: '22', gross: '', stone: '', rate: '', value: '' });
const TYPES = [['flat', 'Flat'], ['daily', 'Daily'], ['compound', 'Compound']] as const;
const METALS: [Metal, string][] = [['gold', 'Gold'], ['silver', 'Silver'], ['other', 'Other']];
// The web old-loan form's own choices.
const PURITIES: Record<'gold' | 'silver', [string, string][]> = {
  gold: ['24', '22', '20', '18', '14'].map((p) => [p, `${p}K`]), silver: ['999', '958', '925', '900', '800'].map((p) => [p, p]),
};

const money = (t: string) => { let v = t.replace(/[^0-9.]/g, ''); const i = v.indexOf('.'); if (i >= 0) v = v.slice(0, i + 1) + v.slice(i + 1).replace(/\./g, '').slice(0, 2); return v.slice(0, 14); };
const weight = (t: string) => { let v = t.replace(/[^0-9.]/g, ''); const i = v.indexOf('.'); if (i >= 0) v = v.slice(0, i + 1) + v.slice(i + 1).replace(/\./g, '').slice(0, 3); return v.slice(0, 10); };
const digits = (t: string, max: number) => t.replace(/\D/g, '').slice(0, max);
const date = (t: string) => t.replace(/[^0-9-]/g, '').slice(0, 10);
const DATE_RE = /^\d{4}-\d{2}-\d{2}$/;
const PAN_RE = /^[A-Z]{5}[0-9]{4}[A-Z]$/;

/** The old loan form. Mounted fresh for every open (so each open has its own idempotency key); the server decides every rule. */
export function OldLoanForm({ onAnother }: { onAnother: () => void }) {
  const router = useRouter();
  const t = useT();
  const { submit, pending, error, result, phase } = useOldLoanSubmit();
  const [f, setF] = useState({ ticket: '', loanDate: '', lent: '', owed: '', rate: '', type: 'flat', tenure: '', paidUntil: '', unpaid: '', first: '', last: '', mobile: '', address: '', pan: '', aadhaar: '' });
  const [items, setItems] = useState<Item[]>([blankItem()]);
  const [local, setLocal] = useState<string | null>(null);
  const locked = phase === 'ambiguous' || phase === 'conflict' || pending; // after an unresolved attempt the typed values cannot change
  const set = (k: keyof typeof f) => (v: string) => setF((p) => ({ ...p, [k]: v }));
  const setItem = (i: number, patch: Partial<Item>) => setItems((p) => p.map((x, j) => (j === i ? { ...x, ...patch } : x)));
  const bad = (field: string) => error?.field === field;

  if (result) {
    return (
      <ScrollView contentContainerStyle={ui.body}>
        <View style={s.done} accessibilityRole="alert" accessibilityLiveRegion="polite">
          <Text style={s.doneTitle}>{'✓ '}{t('Old loan {number} brought in', { number: result.loan.loan.number })}</Text>
          <Text style={s.doneText}>{t('It is active now. Add the item photo and ID proof from the loan page.')}</Text>
        </View>
        <Btn label="Open loan" onPress={() => router.replace(`/loan/${result.loan.loan.id}`)} />
        <Btn label="Add another" ghost onPress={onAnother} />
        <Btn label="Back to old loans" ghost onPress={() => (router.canGoBack() ? router.back() : router.replace('/old-loans'))} />
      </ScrollView>
    );
  }

  const send = () => {
    setLocal(null);
    const required = [f.ticket, f.loanDate, f.lent, f.owed, f.rate, f.tenure, f.paidUntil, f.first, f.mobile];
    if (required.some((v) => v.trim() === '')) return setLocal(t('Fill in every field marked with a star.'));
    if (f.pan && !PAN_RE.test(f.pan)) return setLocal(t('PAN looks like ABCDE1234F.'));
    if (!DATE_RE.test(f.loanDate) || !DATE_RE.test(f.paidUntil)) return setLocal(t('Write dates as YYYY-MM-DD, for example 2026-03-15.'));
    if (items.some((i) => i.description.trim() === '' || (i.metal === 'other' ? i.value === '' : i.gross === '' || i.purity === '' || i.rate === ''))) return setLocal(t('Every item needs its details (weight, purity and rate per gram, or an appraised value).'));
    const goldRate = items.find((i) => i.metal === 'gold')?.rate;
    const silverRate = items.find((i) => i.metal === 'silver')?.rate;
    void submit({
      borrower: { first_name: f.first.trim(), last_name: f.last.trim() || null, mobile: f.mobile, address: f.address.trim() || null, pan: f.pan || null, id_number: f.aadhaar || null },
      paper_loan_number: f.ticket.trim(), loan_date: f.loanDate, principal_amount: f.lent, principal_owed: f.owed,
      interest_rate_monthly: f.rate, interest_type: f.type, tenure_months: f.tenure, interest_paid_until: f.paidUntil,
      ...(f.unpaid !== '' ? { unpaid_interest: f.unpaid } : {}), // blank = the server works it out from the paid-up date
      ...(goldRate ? { gold_rate_on_date: goldRate } : {}), ...(silverRate ? { silver_rate_on_date: silverRate } : {}),
      items: items.map((i) => (i.metal === 'other'
        ? { description: i.description.trim(), metal_type: 'other', value_mode: 'appraised', market_value: i.value, ...(i.gross ? { gross_weight: i.gross } : {}) }
        : { description: i.description.trim(), metal_type: i.metal, purity: i.purity, gross_weight: i.gross, stone_weight: i.stone || '0', rate_per_gram_at_pledge: i.rate })),
    });
  };

  const input = (enLabel: string, value: string, onChange: (v: string) => void, opts: { field?: string; keyboard?: 'default' | 'numeric' | 'decimal-pad' | 'number-pad' | 'phone-pad'; placeholder?: string; max?: number } = {}) => { const label = t(enLabel); return (
    <View>
      <Text style={ui.label}>{label}</Text>
      <TextInput
        style={[ui.input, opts.field && bad(opts.field) ? ui.inputBad : null, locked && { opacity: 0.6 }]}
        value={value} onChangeText={onChange} editable={!locked} keyboardType={opts.keyboard ?? 'default'}
        placeholder={opts.placeholder ? t(opts.placeholder) : undefined} placeholderTextColor="#a8a29e" maxLength={opts.max ?? 100} autoCorrect={false}
        accessibilityLabel={label}
      />
    </View>
  ); };
  const choice = <T extends string>(label: string, value: T, options: readonly (readonly [T, string])[], onChange: (v: T) => void) => (
    <Dropdown label={label} options={options.map(([k, l]) => ({ value: k, label: l }))} value={value} onChange={(v) => onChange(v as T)} disabled={locked} />
  );

  const shown = local ?? error?.message ?? null;
  return (
    <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <ScrollView contentContainerStyle={ui.body} keyboardShouldPersistTaps="handled">
        <Text style={ui.hint}>{t('Enter the loan as it stands today, from your paper book. * means required.')}</Text>
        <Card title="Loan">
          {input('Ticket number *', f.ticket, set('ticket'), { field: 'paper_loan_number', max: 30 })}
          {input('Date the loan was given * (YYYY-MM-DD)', f.loanDate, (v) => set('loanDate')(date(v)), { field: 'loan_date', keyboard: 'numeric', placeholder: '2026-03-15' })}
          {input('Amount lent *', f.lent, (v) => set('lent')(money(v)), { field: 'principal_amount', keyboard: 'decimal-pad' })}
          {input('Principal still owed *', f.owed, (v) => set('owed')(money(v)), { field: 'principal_owed', keyboard: 'decimal-pad' })}
          {input('Interest % per month *', f.rate, (v) => set('rate')(money(v)), { field: 'interest_rate_monthly', keyboard: 'decimal-pad', max: 5 })}
          {choice('Interest type *', f.type, TYPES, set('type'))}
          {input('Tenure (months) *', f.tenure, (v) => set('tenure')(digits(v, 2)), { field: 'tenure_months', keyboard: 'number-pad', max: 2 })}
          {input('Interest paid up to * (YYYY-MM-DD)', f.paidUntil, (v) => set('paidUntil')(date(v)), { field: 'interest_paid_until', keyboard: 'numeric', placeholder: '2026-09-15' })}
          {input('Unpaid interest (optional)', f.unpaid, (v) => set('unpaid')(money(v)), { field: 'unpaid_interest', keyboard: 'decimal-pad' })}
          <Text style={ui.hint}>{t('Leave unpaid interest blank and it is worked out from the paid-up date.')}</Text>
        </Card>
        <Card title="Borrower">
          {input('First name *', f.first, set('first'), { field: 'borrower.first_name', max: 100 })}
          {input('Last name', f.last, set('last'), { field: 'borrower.last_name', max: 100 })}
          {input('Mobile *', f.mobile, (v) => set('mobile')(digits(v, 10)), { field: 'borrower.mobile', keyboard: 'phone-pad', max: 10 })}
          {input('PAN (optional)', f.pan, (v) => set('pan')(v.toUpperCase().replace(/[^A-Z0-9]/g, '')), { field: 'borrower.pan', max: 10, placeholder: 'ABCDE1234F' })}
          {input('Aadhaar card number (optional)', f.aadhaar, (v) => set('aadhaar')(digits(v, 12)), { field: 'borrower.id_number', keyboard: 'number-pad', max: 12 })}
          {input('Address', f.address, set('address'), { field: 'borrower.address', max: 500 })}
        </Card>
        {items.map((it, i) => (
          <Card key={i} title={t('Item {n}', { n: i + 1 })}>
            {input('What is it? *', it.description, (v) => setItem(i, { description: v }), { field: `items.${i}.description`, max: 255 })}
            {choice('Metal *', it.metal, METALS, (m) => setItem(i, { metal: m, purity: m === 'silver' ? '925' : m === 'gold' ? '22' : '' }))}
            {it.metal === 'other' ? (
              input('Appraised value *', it.value, (v) => setItem(i, { value: money(v) }), { field: `items.${i}.market_value`, keyboard: 'decimal-pad' })
            ) : (
              <>
                {choice('Purity', it.purity, PURITIES[it.metal], (purity) => setItem(i, { purity }))}
                {input('Gross weight (g) *', it.gross, (v) => setItem(i, { gross: weight(v) }), { field: `items.${i}.gross_weight`, keyboard: 'decimal-pad' })}
                {input('Stone weight (g)', it.stone, (v) => setItem(i, { stone: weight(v) }), { field: `items.${i}.stone_weight`, keyboard: 'decimal-pad' })}
                {input('Rate per gram on that date *', it.rate, (v) => setItem(i, { rate: money(v) }), { field: `items.${i}.rate_per_gram_at_pledge`, keyboard: 'decimal-pad' })}
              </>
            )}
            {items.length > 1 && !locked ? <Btn label="Remove item" ghost onPress={() => setItems((p) => p.filter((_, j) => j !== i))} /> : null}
          </Card>
        ))}
        {items.length < 20 && !locked ? <Btn label="Add another item" ghost onPress={() => setItems((p) => [...p, blankItem()])} /> : null}

        {shown ? <ErrorBox text={shown} /> : null}
        {phase === 'ambiguous' ? <Text style={ui.hint} accessibilityLiveRegion="polite">{t('No answer from the server. Tap Send again: the same request is sent and it is never saved twice.')}</Text> : null}
        {phase === 'conflict'
          ? <Btn label="Back to old loans" onPress={() => (router.canGoBack() ? router.back() : router.replace('/old-loans'))} />
          : <Btn label={phase === 'ambiguous' ? 'Send again' : 'Bring in old loan'} busy={pending} onPress={send} />}
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

const s = StyleSheet.create({
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
  done: { backgroundColor: color.okBg, borderRadius: radius.md, padding: space.md, gap: space.xs },
  doneTitle: { color: color.ok, fontSize: font.title, fontWeight: '600' },
  doneText: { color: color.ok, fontSize: font.body },
});
