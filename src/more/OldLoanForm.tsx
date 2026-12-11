import { useQuery } from '@tanstack/react-query';
import { useNavigation, useRouter } from 'expo-router';
import { usePreventRemove } from 'expo-router/react-navigation';
import { useRef, useState } from 'react';
import { Alert, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { KeyboardSpace } from '../KeyboardSpace';
import { api } from '../api';
import { Dropdown } from '../Dropdown';
import { useT } from '../i18n';
import { useOnline } from '../network';
import { OfflineHint } from '../ui';
import { BorrowerStep } from '../newloan/Steps';
import { Borrower, Options } from '../newloan/types';
import { tenDigits } from '../customers/CustomerForm';
import { DateField } from '../DateField';
import { todayYmd } from '../dateFormat';
import { realDate } from '../reports/query';
import { color, font, radius, space } from '../theme';
import { Btn, Card, ErrorBox, ui } from './common';
import { RECORDED, useOldLoanSubmit } from './useOldLoan';

type Metal = 'gold' | 'silver' | 'other';
type Item = { id: string; description: string; metal: Metal; pick: string; purity: string; gross: string; stone: string; rate: string; value: string };
let itemCounter = 0; // a stable key per item card (the list index changes when an item above is removed)
const blankItem = (): Item => ({ id: `o${itemCounter++}`, description: '', metal: 'gold', pick: '22', purity: '22', gross: '', stone: '', rate: '', value: '' });
const TYPES = [['flat', 'Flat'], ['daily', 'Daily'], ['compound', 'Compound (monthly)']] as const;
const METALS: [Metal, string][] = [['gold', 'Gold'], ['silver', 'Silver'], ['other', 'Other (appraised)']];
// The web old-loan form's own choices.
const PURITIES: Record<'gold' | 'silver', [string, string][]> = {
  gold: ['24', '22', '20', '18', '14'].map((p) => [p, `${p}K`]), silver: ['999', '958', '925', '900', '800'].map((p) => [p, p]),
};

const money = (t: string) => { let v = t.replace(/[^0-9.]/g, ''); const i = v.indexOf('.'); if (i >= 0) v = v.slice(0, i + 1) + v.slice(i + 1).replace(/\./g, '').slice(0, 2); return v.slice(0, 14); };
const weight = (t: string) => { let v = t.replace(/[^0-9.]/g, ''); const i = v.indexOf('.'); if (i >= 0) v = v.slice(0, i + 1) + v.slice(i + 1).replace(/\./g, '').slice(0, 3); return v.slice(0, 10); };
const digits = (t: string, max: number) => t.replace(/\D/g, '').slice(0, max);
const PAN_RE = /^[A-Z]{5}[0-9]{4}[A-Z]$/;

/** The old loan form, in the web page's order and words. Mounted fresh for every open (so each open has its own idempotency key); the server decides every rule. */
export function OldLoanForm({ onAnother }: { onAnother: () => void }) {
  const router = useRouter();
  const t = useT();
  const online = useOnline();
  const { submit, pending, error, result, phase } = useOldLoanSubmit();
  // null = untouched: the shop's own default shows (and is sent) until the person types over it, as the web prefills them.
  const [f, setF] = useState({ ticket: '', loanDate: '', lent: '', owed: '', rate: null as string | null, type: null as string | null, tenure: null as string | null, penalty: null as string | null, grace: null as string | null, goldRate: '', silverRate: '', paidUntil: '', unpaid: '', first: '', last: '', mobile: '', address: '', pan: '', aadhaar: '', notes: '' });
  const [borrower, setBorrower] = useState<Borrower | null>(null);
  const [items, setItems] = useState<Item[]>([blankItem()]);
  const [local, setLocal] = useState<string | null>(null);
  const defaults = useQuery({ queryKey: ['old-loan-options'], queryFn: () => api<Options>('/old-loans/options') }).data?.defaults;
  const rate = f.rate ?? defaults?.interest_rate_monthly ?? '';
  const type = f.type ?? defaults?.interest_type ?? '';
  const tenure = f.tenure ?? defaults?.tenure_months ?? '';
  const penalty = f.penalty ?? defaults?.penalty_rate_monthly ?? '';
  const grace = f.grace ?? defaults?.grace_period_days ?? '';
  const locked = phase === 'ambiguous' || phase === 'conflict' || pending; // after an unresolved attempt the typed values cannot change
  const set = (k: keyof typeof f) => (v: string) => setF((p) => ({ ...p, [k]: v }));
  const setItem = (i: number, patch: Partial<Item>) => setItems((p) => p.map((x, j) => (j === i ? { ...x, ...patch } : x)));
  const bad = (field: string) => error?.field === field;

  // Back never throws typed details away without asking, and never leaves while the loan is being sent.
  const navigation = useNavigation();
  const snapshot = () => JSON.stringify([f, items.map(({ id: _id, ...x }) => x)]);
  const initial = useRef(snapshot());
  const dirty = !!borrower || snapshot() !== initial.current;
  usePreventRemove(phase !== 'conflict' && !result && (pending || phase === 'ambiguous' || dirty), ({ data }) => {
    const leave = () => navigation.dispatch(data.action);
    if (data.action.type !== 'GO_BACK' && data.action.type !== 'POP') return leave(); // the screen's own buttons
    if (pending) return Alert.alert(t('Please wait'), t('The old loan is still being saved.'));
    const [title, text] = phase === 'ambiguous'
      ? [t('Leave this form?'), t(RECORDED)]
      : [t('Discard changes?'), t('What you typed will be lost.')];
    Alert.alert(title, text, [{ text: t('Stay'), style: 'cancel' }, { text: t('Leave'), style: 'destructive', onPress: leave }]);
  });

  if (result) {
    return (
      <ScrollView contentContainerStyle={ui.body}>
        <View style={s.done} accessibilityRole="alert" accessibilityLiveRegion="polite">
          <Text style={s.doneTitle}>{'✓ '}{t('Old loan {number} brought in', { number: result.loan.loan.number })}</Text>
          <Text style={s.doneText}>{t('It is active now. Add the item photo and ID proof from the loan page.')}</Text>
          {result.warning ? <Text style={s.doneText}>{result.warning}</Text> : null}
        </View>
        <Btn label="Open loan" onPress={() => router.replace(`/loan/${result.loan.loan.id}`)} />
        <Btn label="Add another" ghost onPress={onAnother} />
        <Btn label="Back to old loans" ghost onPress={() => (router.canGoBack() ? router.back() : router.replace('/old-loans'))} />
      </ScrollView>
    );
  }

  const send = () => {
    setLocal(null);
    const required = [f.ticket, f.loanDate, f.lent, f.owed, rate, type, tenure, f.paidUntil];
    if (required.some((v) => v.trim() === '')) return setLocal(t('Fill in every field marked with a star.'));
    if (!borrower && (f.first.trim() === '' || f.mobile === '')) return setLocal(t("Pick a customer, or type the new customer's first name and mobile."));
    if (!borrower && f.pan && !PAN_RE.test(f.pan)) return setLocal(t('PAN looks like ABCDE1234F.'));
    if (!realDate(f.loanDate) || !realDate(f.paidUntil)) return setLocal(t('Write dates as YYYY-MM-DD, for example 2026-03-15.'));
    if (items.some((i) => i.description.trim() === '' || (i.metal === 'other' ? i.value === '' : i.gross === '' || i.purity === '' || i.rate === ''))) return setLocal(t('Every item needs its details (weight, purity and rate per gram, or an appraised value).'));
    // A blank "rate used" falls back to the first such item's rate per gram.
    const goldRate = f.goldRate || items.find((i) => i.metal === 'gold')?.rate;
    const silverRate = f.silverRate || items.find((i) => i.metal === 'silver')?.rate;
    void submit({
      ...(borrower
        ? { customer_id: borrower.id }
        : { borrower: { first_name: f.first.trim(), last_name: f.last.trim() || null, mobile: f.mobile, address: f.address.trim() || null, pan: f.pan || null, id_number: f.aadhaar || null } }),
      paper_loan_number: f.ticket.trim(), loan_date: f.loanDate, principal_amount: f.lent, principal_owed: f.owed,
      interest_rate_monthly: rate, interest_type: type, tenure_months: tenure, interest_paid_until: f.paidUntil,
      ...(f.unpaid !== '' ? { unpaid_interest: f.unpaid } : {}), // blank = the server works it out from the paid-up date
      ...(penalty !== '' ? { penalty_rate_monthly: penalty } : {}), ...(grace !== '' ? { grace_period_days: grace } : {}), // blank = the shop's setting
      ...(goldRate ? { gold_rate_on_date: goldRate } : {}), ...(silverRate ? { silver_rate_on_date: silverRate } : {}),
      ...(f.notes.trim() ? { notes: f.notes.trim() } : {}),
      items: items.map((i) => (i.metal === 'other'
        ? { description: i.description.trim(), metal_type: 'other', value_mode: 'appraised', market_value: i.value }
        : { description: i.description.trim(), metal_type: i.metal, purity: i.purity, gross_weight: i.gross, stone_weight: i.stone || '0', rate_per_gram_at_pledge: i.rate })),
    });
  };

  const removeItem = (i: number) => {
    const drop = () => setItems((p) => p.filter((_, j) => j !== i));
    const x = items[i];
    if (!x.description.trim() && !x.gross && !x.value) return drop();
    Alert.alert(t('Remove item {n}?', { n: i + 1 }), undefined, [{ text: t('Cancel'), style: 'cancel' }, { text: t('Remove'), style: 'destructive', onPress: drop }]);
  };

  const input = (enLabel: string, value: string, onChange: (v: string) => void, opts: { field?: string; keyboard?: 'default' | 'numeric' | 'decimal-pad' | 'number-pad' | 'phone-pad'; placeholder?: string; max?: number; multi?: boolean } = {}) => { const label = t(enLabel); return (
    <View>
      <Text style={ui.label}>{label}</Text>
      <TextInput
        style={[ui.input, opts.field && bad(opts.field) ? ui.inputBad : null, opts.multi && s.notes, locked && { opacity: 0.6 }]}
        value={value} onChangeText={onChange} editable={!locked} keyboardType={opts.keyboard ?? 'default'}
        placeholder={opts.placeholder ? t(opts.placeholder) : undefined} placeholderTextColor="#a8a29e" maxLength={opts.max ?? 100} autoCorrect={false} multiline={opts.multi}
        accessibilityLabel={label}
      />
    </View>
  ); };
  const choice = <T extends string>(label: string, value: T, options: readonly (readonly [T, string])[], onChange: (v: T) => void) => (
    <Dropdown label={label} options={options.map(([k, l]) => ({ value: k, label: l }))} value={value} onChange={(v) => onChange(v as T)} disabled={locked} />
  );

  const shown = local ?? error?.message ?? null;
  return (
    <KeyboardSpace style={{ flex: 1 }}>
      <ScrollView contentContainerStyle={ui.body} keyboardShouldPersistTaps="handled">
        <Text style={ui.hint}>{t('A loan already running in your paper book, entered as it stands today. Nothing goes into the cash book.')} {t('* means required.')}</Text>
        <Card title="Borrower">
          <Text style={ui.hint}>{t('Choose someone you already have, or type a new customer.')}</Text>
          <View style={[s.gap, locked && s.locked]} pointerEvents={locked ? 'none' : 'auto'}>
            <BorrowerStep label="Already a customer?" borrower={borrower} onPick={setBorrower} searchPath="/old-loans/borrowers" />
          </View>
          {borrower ? null : (
            <>
              {input('First name', f.first, set('first'), { field: 'borrower.first_name', max: 100 })}
              {input('Last name', f.last, set('last'), { field: 'borrower.last_name', max: 100 })}
              {input('Mobile number', f.mobile, (v) => set('mobile')(tenDigits(v)), { field: 'borrower.mobile', keyboard: 'phone-pad', max: 16, placeholder: '10 digits' })}
              {input('PAN', f.pan, (v) => set('pan')(v.toUpperCase().replace(/[^A-Z0-9]/g, '')), { field: 'borrower.pan', max: 10, placeholder: 'ABCDE1234F' })}
              {input('Aadhaar card', f.aadhaar, (v) => set('aadhaar')(digits(v, 12)), { field: 'borrower.id_number', keyboard: 'number-pad', max: 12 })}
              {input('Address', f.address, set('address'), { field: 'borrower.address', max: 500 })}
            </>
          )}
        </Card>
        <Card title="Loan in your book">
          <Text style={ui.hint}>{t('Copy it as it stands today.')}</Text>
          {input('Ticket number in your book *', f.ticket, set('ticket'), { field: 'paper_loan_number', max: 30 })}
          <DateField label={t('Date the loan was given *')} value={f.loanDate} onChange={set('loanDate')} maximumDate={f.paidUntil || todayYmd()} error={bad('loan_date')} disabled={locked} />
          {input('Amount lent (₹) *', f.lent, (v) => set('lent')(money(v)), { field: 'principal_amount', keyboard: 'decimal-pad' })}
          {input('Principal still owed today (₹) *', f.owed, (v) => set('owed')(money(v)), { field: 'principal_owed', keyboard: 'decimal-pad' })}
          {input('Interest rate (% / month) *', rate, (v) => set('rate')(money(v)), { field: 'interest_rate_monthly', keyboard: 'decimal-pad', max: 5 })}
          {input('Tenure (months) *', tenure, (v) => set('tenure')(digits(v, 2)), { field: 'tenure_months', keyboard: 'number-pad', max: 2 })}
          <DateField label={t('Interest paid up to *')} value={f.paidUntil} onChange={set('paidUntil')} minimumDate={f.loanDate || undefined} maximumDate={todayYmd()} error={bad('interest_paid_until')} disabled={locked} />
          {input('Interest unpaid since then, as per your book (₹)', f.unpaid, (v) => set('unpaid')(money(v)), { field: 'unpaid_interest', keyboard: 'decimal-pad' })}
          <Text style={ui.hint}>{t('Leave blank to work it out from the paid-up date at this rate.')}</Text>
          {input('Penalty rate (% / month)', penalty, (v) => set('penalty')(money(v)), { field: 'penalty_rate_monthly', keyboard: 'decimal-pad', max: 5 })}
          {input('Grace days after maturity', grace, (v) => set('grace')(digits(v, 2)), { field: 'grace_period_days', keyboard: 'number-pad', max: 2 })}
          {input('Gold rate used (₹ / g)', f.goldRate, (v) => set('goldRate')(money(v)), { field: 'gold_rate_on_date', keyboard: 'decimal-pad' })}
          {input('Silver rate used (₹ / g)', f.silverRate, (v) => set('silverRate')(money(v)), { field: 'silver_rate_on_date', keyboard: 'decimal-pad' })}
          <Text style={ui.hint}>{t("Leave a rate blank to use the item's rate per gram.")}</Text>
          {choice('Interest type *', type, TYPES as readonly (readonly [string, string])[], set('type'))}
        </Card>
        {items.map((it, i) => (
          <Card key={it.id} title={t('Item {n}', { n: i + 1 })}>
            {input('Description *', it.description, (v) => setItem(i, { description: v }), { field: `items.${i}.description`, max: 255, placeholder: 'e.g. Gold chain' })}
            {choice('Metal', it.metal, METALS, (m) => { const d = m === 'silver' ? '925' : m === 'gold' ? '22' : ''; setItem(i, { metal: m, pick: d, purity: d }); })}
            {it.metal === 'other' ? (
              input('Appraised value (₹) *', it.value, (v) => setItem(i, { value: money(v) }), { field: `items.${i}.market_value`, keyboard: 'decimal-pad' })
            ) : (
              <>
                {choice('Purity', it.pick, [...PURITIES[it.metal], ['other', 'Other']], (pick) => { if (pick !== it.pick) setItem(i, { pick, purity: pick === 'other' ? '' : pick }); })}
                {it.pick === 'other' ? input(it.metal === 'silver' ? 'Custom fineness' : 'Custom karat', it.purity, (v) => setItem(i, { purity: money(v).slice(0, 7) }), { field: `items.${i}.purity`, keyboard: 'decimal-pad', placeholder: it.metal === 'silver' ? 'e.g. 925.5' : 'e.g. 22.5', max: 7 }) : null}
                {input('Gross weight (g) *', it.gross, (v) => setItem(i, { gross: weight(v) }), { field: `items.${i}.gross_weight`, keyboard: 'decimal-pad' })}
                {input('Stone weight (g)', it.stone, (v) => setItem(i, { stone: weight(v) }), { field: `items.${i}.stone_weight`, keyboard: 'decimal-pad' })}
                {input('Rate per gram at pledge (₹) *', it.rate, (v) => setItem(i, { rate: money(v) }), { field: `items.${i}.rate_per_gram_at_pledge`, keyboard: 'decimal-pad' })}
              </>
            )}
            {items.length > 1 && !locked ? <Btn label="Remove item" ghost onPress={() => removeItem(i)} /> : null}
          </Card>
        ))}
        {items.length < 20 && !locked ? <Btn label="Add another item" ghost onPress={() => setItems((p) => [...p, blankItem()])} /> : null}
        <Card title="Notes">
          {input('Anything from the paper book worth keeping.', f.notes, set('notes'), { field: 'notes', max: 1000, multi: true })}
        </Card>
        <Text style={ui.hint}>{t('Nothing is saved until you press the button.')}</Text>

        {shown ? <ErrorBox text={shown} /> : null}
        {phase === 'ambiguous' ? <Text style={ui.hint} accessibilityLiveRegion="polite">{t('No answer from the server. Tap Send again: the same request is sent and it is never saved twice.')}</Text> : null}
        {phase === 'conflict' ? null : <OfflineHint />}
        {phase === 'conflict'
          ? <Btn label="Back to old loans" onPress={() => (router.canGoBack() ? router.back() : router.replace('/old-loans'))} />
          : <Btn label={phase === 'ambiguous' ? 'Send again' : 'Bring in loan'} busy={pending} disabled={!online} onPress={send} />}
      </ScrollView>
    </KeyboardSpace>
  );
}

const s = StyleSheet.create({
  notes: { minHeight: 96, textAlignVertical: 'top', paddingTop: space.md },
  gap: { gap: space.sm },
  locked: { opacity: 0.6 },
  done: { backgroundColor: color.okBg, borderRadius: radius.md, padding: space.md, gap: space.xs },
  doneTitle: { color: color.ok, fontSize: font.title, fontWeight: '600' },
  doneText: { color: color.ok, fontSize: font.body },
});
