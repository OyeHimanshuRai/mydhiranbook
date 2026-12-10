import { useMutation } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { Alert, Pressable, StyleSheet, Switch, Text, TextInput, View } from 'react-native';
import { api, ApiError } from '../api';
import { useT } from '../i18n';
import { Dropdown } from '../Dropdown';
import { color, font, space, touch } from '../theme';
import { Btn, Card, ErrorBox, KV, ui } from './common';
import { LoanSettings, ReceiptSettings, SettingsData } from './types';

type Msg = { ok: boolean; text: string } | null;
type Errs = Record<string, string>;

/** PUT one settings block. A 422 names the field: it shows under that field, and as the top message too (some fields have no box of their own). */
function useSave(path: string, onSaved: (d: SettingsData) => void) {
  const t = useT();
  const [msg, setMsg] = useState<Msg>(null);
  const [errs, setErrs] = useState<Errs>({});
  const m = useMutation({
    retry: 0,
    mutationFn: (body: object) => api<SettingsData>(path, { method: 'PUT', body }),
    onSuccess: (d) => { setErrs({}); setMsg({ ok: true, text: t('Saved.') }); onSaved(d); },
    onError: (e) => {
      const err = e instanceof ApiError ? e : null;
      setErrs(err?.code === 'validation_failed' && err.field ? { [err.field]: err.message } : {});
      setMsg({ ok: false, text: err ? err.message : t('Something went wrong. Try again.') });
    },
  });
  const ask = (title: string, text: string, body: object) => Alert.alert(t(title), t(text), [{ text: t('Cancel'), style: 'cancel' }, { text: t('Save'), onPress: () => m.mutate(body) }]);
  return { m, msg, setMsg, errs, setErrs, ask };
}

function SaveBar({ save, busy, disabled, offline, msg }: { save: () => void; busy: boolean; disabled: boolean; offline: boolean; msg: Msg }) {
  const t = useT();
  return (
    <>
      {offline ? <Text style={ui.hint}>{t('You are offline. Connect to the internet to save.')}</Text> : null}
      {msg ? (msg.ok ? <Text style={s.ok} accessibilityLiveRegion="polite">{t(msg.text)}</Text> : <ErrorBox text={msg.text} />) : null}
      <Btn label="Save" onPress={save} busy={busy} disabled={disabled || offline} />
    </>
  );
}

/* ── Loan defaults ─────────────────────────────────────────────── */

type Num = { k: string; label: string; min: number; max: number; int?: boolean; hint?: string };
type Pick = { k: string; label: string; opts: [string, string][] };
const MONEY_MAX = 999999999999.99;
// The web's ranges, in the web's order (DhiranController rules in App\Services\Dhiran\SettingsSaver); the server has the last word.
const LAYOUT: (Num | Pick | string)[] = [
  'Interest',
  { k: 'default_interest_rate_monthly', label: 'Interest rate per month (%)', min: 0, max: 10 },
  { k: 'default_interest_type', label: 'Interest type', opts: [['flat', 'Flat (simple)'], ['daily', 'Daily'], ['compound', 'Compound']] },
  { k: 'default_penalty_rate_monthly', label: 'Penalty rate per month (%)', min: 0, max: 10 },
  { k: 'default_min_interest_months', label: 'Minimum interest (months)', min: 0, max: 12, int: true, hint: 'Charged even if the loan is closed or renewed sooner.' },
  'Loan value',
  { k: 'default_ltv_ratio', label: 'Loan value (% of market value)', min: 1, max: 100 },
  { k: 'high_value_threshold', label: 'Large loans from (₹)', min: 0, max: MONEY_MAX },
  { k: 'high_value_ltv_ratio', label: 'Large-loan value (%)', min: 1, max: 100, hint: 'Used instead of the normal % for loans of this size or more.' },
  'Loan amount',
  { k: 'min_loan_amount', label: 'Smallest loan (₹)', min: 0, max: MONEY_MAX },
  { k: 'max_loan_amount', label: 'Largest loan (₹)', min: 0, max: MONEY_MAX },
  { k: 'processing_fee_type', label: 'Processing fee', opts: [['flat', 'Fixed amount (₹)'], ['percent', '% of the loan']] },
  { k: 'processing_fee_value', label: 'Fee value', min: 0, max: 99999999.99, hint: 'In rupees or percent, as chosen above. 0 for no fee.' },
  'Timing',
  { k: 'default_tenure_months', label: 'Tenure (months)', min: 1, max: 60, int: true },
  { k: 'default_min_lock_months', label: 'Lock-in (months)', min: 0, max: 60, int: true, hint: 'The loan cannot be closed early before this.' },
  { k: 'grace_period_days', label: 'Grace period (days)', min: 0, max: 90, int: true, hint: 'Days after maturity before penalty applies and a forfeiture notice can be sent.' },
  { k: 'forfeiture_notice_days', label: 'Forfeiture notice period (days)', min: 0, max: 365, int: true, hint: 'Days the customer gets to pay after the notice, before forfeiture.' },
  'Interest paid in advance',
  { k: 'advance_interest_default_months', label: 'Months taken on the loan day', opts: [['1', '1 month'], ['2', '2 months'], ['3', '3 months']] },
  'Loan numbers',
  { k: 'loan_number_digits', label: 'Loan number length', opts: [['1', '1 (DH-1)'], ['3', '3 (DH-001)'], ['4', '4 (DH-0001)'], ['6', '6 (DH-000001)']] },
];
const NUMS = LAYOUT.filter((x): x is Num => typeof x !== 'string' && 'min' in x);
const TEXT_KEYS = ['default_interest_type', 'processing_fee_type', 'loan_number_prefix']; // everything else is sent as a number
const PREFIX_OK =/^[A-Za-z0-9\-_]{1,10}$/;
const tidy = (v: string | number) => String(typeof v === 'string' ? parseFloat(v) : v); // "2.50" -> "2.5", like the website

const loanValues = (l: LoanSettings): Record<string, string> => ({
  default_interest_rate_monthly: tidy(l.interest_rate_monthly), default_interest_type: l.interest_type, default_penalty_rate_monthly: tidy(l.penalty_rate_monthly),
  default_min_interest_months: tidy(l.min_interest_months), default_ltv_ratio: tidy(l.ltv_ratio), high_value_threshold: tidy(l.high_value_threshold),
  high_value_ltv_ratio: tidy(l.high_value_ltv_ratio), min_loan_amount: tidy(l.min_loan_amount), max_loan_amount: tidy(l.max_loan_amount),
  processing_fee_type: l.processing_fee_type, processing_fee_value: tidy(l.processing_fee_value), default_tenure_months: tidy(l.tenure_months),
  default_min_lock_months: tidy(l.min_lock_months), grace_period_days: tidy(l.grace_period_days), forfeiture_notice_days: tidy(l.forfeiture_notice_days),
  loan_number_prefix: l.loan_number_prefix ?? '', loan_number_digits: String(l.loan_number_digits), advance_interest_default_months: String(l.advance_interest_default_months),
});

export function LoanDefaultsCard({ loan, canEdit, offline, onSaved, onDirty }: { loan: LoanSettings; canEdit: boolean; offline: boolean; onSaved: (d: SettingsData) => void; onDirty: (dirty: boolean) => void }) {
  const t = useT();
  const [vals, setVals] = useState(() => loanValues(loan));
  const [adv, setAdv] = useState(loan.advance_interest_enabled);
  const [base, setBase] = useState(() => JSON.stringify([loanValues(loan), loan.advance_interest_enabled]));
  const sv = useSave('/settings/loan', (d) => { setVals(loanValues(d.loan)); setAdv(d.loan.advance_interest_enabled); setBase(JSON.stringify([loanValues(d.loan), d.loan.advance_interest_enabled])); onSaved(d); });
  const set = (k: string, v: string) => { setVals((p) => ({ ...p, [k]: v })); sv.setMsg(null); };
  const dirty = JSON.stringify([vals, adv]) !== base;
  useEffect(() => onDirty(dirty), [dirty, onDirty]);

  const check = (): Errs => {
    const e: Errs = {};
    for (const n of NUMS) {
      const raw = vals[n.k].trim(); const x = Number(raw);
      const max = n.k === 'processing_fee_value' && vals.processing_fee_type === 'percent' ? 100 : n.max;
      if (raw === '' || !Number.isFinite(x)) e[n.k] = t('Enter a number.');
      else if (n.int && !Number.isInteger(x)) e[n.k] = t('Whole numbers only.');
      else if (x < n.min) e[n.k] = t('At least {n}.', { n: n.min });
      else if (x > max) e[n.k] = max === MONEY_MAX ? t('Too large.') : t('At most {n}.', { n: max });
    }
    if (!e.max_loan_amount && !e.min_loan_amount && Number(vals.max_loan_amount) < Number(vals.min_loan_amount)) e.max_loan_amount = t('Must be at least the smallest loan.');
    const p = vals.loan_number_prefix.trim();
    if (p && !PREFIX_OK.test(p)) e.loan_number_prefix = t('Letters, numbers, - and _ only, up to 10.');
    return e;
  };
  const save = () => {
    const e = check();
    sv.setErrs(e);
    if (Object.keys(e).length) return sv.setMsg({ ok: false, text: t('Check the highlighted fields.') });
    const body: Record<string, unknown> = { advance_interest_enabled: adv };
    for (const k of Object.keys(vals)) body[k] = TEXT_KEYS.includes(k) ? vals[k].trim() : Number(vals[k]);
    sv.ask('Save loan defaults?', 'Every new loan will start from these. Loans already made keep the terms they were made with.', body);
  };

  if (!canEdit) {
    return (
      <Card title="Loan defaults">
        <Text style={ui.hint}>{t('You do not have permission to change these.')}</Text>
        {LAYOUT.map((x) => (typeof x === 'string' ? null : <KV key={x.k} label={x.label} value={'opts' in x ? t(x.opts.find(([v]) => v === vals[x.k])?.[1] ?? '') : vals[x.k]} />))}
        <KV label="Loan number prefix" value={vals.loan_number_prefix} />
        <KV label="Interest paid in advance" value={t(adv ? 'On' : 'Off')} />
      </Card>
    );
  }
  return (
    <Card title="Loan defaults">
      <Text style={ui.hint}>{t('Defaults for every new pledge loan. Loans already made keep their terms.')}</Text>
      {LAYOUT.map((x) => {
        if (typeof x === 'string') {
          return (
            <View key={x}>
              <Text style={s.group} accessibilityRole="header">{t(x)}</Text>
              {x === 'Interest paid in advance' ? (
                <View style={s.switchRow}>
                  <Text style={s.switchLabel}>{t('Allow interest paid in advance')}</Text>
                  <Switch value={adv} onValueChange={(v) => { setAdv(v); sv.setMsg(null); }} trackColor={{ true: color.cloth }} accessibilityLabel={t('Allow interest paid in advance')} />
                </View>
              ) : null}
              {x === 'Loan numbers' ? <PrefixField value={vals.loan_number_prefix} err={sv.errs.loan_number_prefix} onChange={(v) => set('loan_number_prefix', v)} /> : null}
            </View>
          );
        }
        if ('opts' in x) {
          return (
            <View key={x.k} style={s.field}>
              <Dropdown label={x.label} options={x.opts.map(([v, l]) => ({ value: v, label: l }))} value={String(vals[x.k] ?? '')} onChange={(v) => set(x.k, v)} error={sv.errs[x.k] ? t(sv.errs[x.k]) : null} />
            </View>
          );
        }
        const err = sv.errs[x.k];
        return (
          <View key={x.k} style={s.field}>
            <Text style={ui.label}>{t(x.label)}</Text>
            <TextInput style={[ui.input, err ? ui.inputBad : null]} value={vals[x.k]} keyboardType={x.int ? 'number-pad' : 'decimal-pad'} maxLength={15}
              onChangeText={(v) => set(x.k, x.int ? v.replace(/\D/g, '') : v.replace(/[^0-9.]/g, ''))} accessibilityLabel={t(x.label)} />
            {x.hint ? <Text style={ui.hint}>{t(x.hint)}</Text> : null}
            {err ? <Text style={s.err} accessibilityRole="alert">{t(err)}</Text> : null}
          </View>
        );
      })}
      <SaveBar save={save} busy={sv.m.isPending} disabled={!dirty} offline={offline} msg={sv.msg} />
    </Card>
  );
}

function PrefixField({ value, err, onChange }: { value: string; err?: string; onChange: (v: string) => void }) {
  const t = useT();
  return (
    <View style={s.field}>
      <Text style={ui.label}>{t('Loan number prefix')}</Text>
      <TextInput style={[ui.input, err ? ui.inputBad : null]} value={value} maxLength={10} autoCapitalize="characters" autoCorrect={false} placeholder="DH-" onChangeText={onChange} accessibilityLabel={t('Loan number prefix')} />
      <Text style={ui.hint}>{t('Numbers continue from the last loan.')}</Text>
      {err ? <Text style={s.err} accessibilityRole="alert">{t(err)}</Text> : null}
    </View>
  );
}

/* ── Receipts ──────────────────────────────────────────────────── */

const onKeys = (r: ReceiptSettings) => r.documents.flatMap((d) => d.groups.flatMap((g) => g.fields.filter((f) => f.on).map((f) => f.key)));
const snap = (r: ReceiptSettings, texts = [r.terms_text ?? '', r.closure_text ?? '']) => JSON.stringify([[...onKeys(r)].sort(), texts]);

export function ReceiptCard({ receipt, canEdit, offline, onSaved, onDirty }: { receipt: ReceiptSettings; canEdit: boolean; offline: boolean; onSaved: (d: SettingsData) => void; onDirty: (dirty: boolean) => void }) {
  const t = useT();
  const [on, setOn] = useState(() => new Set(onKeys(receipt)));
  const [terms, setTerms] = useState(receipt.terms_text ?? '');
  const [closure, setClosure] = useState(receipt.closure_text ?? '');
  const [open, setOpen] = useState<string | null>(null);
  const [base, setBase] = useState(() => snap(receipt));
  const sv = useSave('/settings/receipt', (d) => {
    setOn(new Set(onKeys(d.receipt))); setTerms(d.receipt.terms_text ?? ''); setClosure(d.receipt.closure_text ?? ''); setBase(snap(d.receipt)); onSaved(d);
  });
  const dirty = JSON.stringify([[...on].sort(), [terms, closure]]) !== base;
  useEffect(() => onDirty(dirty), [dirty, onDirty]);
  const flip = (key: string, v: boolean) => { sv.setMsg(null); setOn((p) => { const x = new Set(p); if (v) x.add(key); else x.delete(key); return x; }); };
  const save = () => sv.ask('Save receipt settings?', 'New receipts, certificates and notices will print with these choices. Documents already given out do not change.',
    { show: [...on], receipt_terms_text: terms, closure_certificate_text: closure });

  if (!canEdit) {
    return (
      <Card title="Receipts">
        <Text style={ui.hint}>{t('You do not have permission to change these.')}</Text>
        {receipt.documents.map((d) => { const all = d.groups.flatMap((g) => g.fields); return <KV key={d.key} label={d.label} value={t('{n} of {total} fields printed', { n: all.filter((f) => f.on).length, total: all.length })} />; })}
      </Card>
    );
  }
  return (
    <Card title="Receipts">
      <Text style={ui.hint}>{t('Choose what each document prints. Photos are never printed unless switched on here.')}</Text>
      {receipt.documents.map((d) => {
        const all = d.groups.flatMap((g) => g.fields);
        const isOpen = open === d.key;
        return (
          <View key={d.key}>
            <Pressable style={s.docHead} onPress={() => setOpen(isOpen ? null : d.key)} accessibilityRole="button" accessibilityState={{ expanded: isOpen }} accessibilityLabel={`${d.label}, ${t('{n} of {total} fields printed', { n: all.filter((f) => on.has(f.key)).length, total: all.length })}`}>
              <Text style={s.docTitle}>{d.label}</Text>
              <Text style={s.docCount}>{all.filter((f) => on.has(f.key)).length}/{all.length} {isOpen ? '▲' : '▼'}</Text>
            </Pressable>
            {isOpen ? d.groups.map((g) => (
              <View key={g.label}>
                <Text style={s.group}>{g.label}</Text>
                {g.fields.map((f) => (
                  <View key={f.key} style={s.switchRow}>
                    <Text style={s.switchLabel}>{f.label}</Text>
                    <Switch value={on.has(f.key)} onValueChange={(v) => flip(f.key, v)} trackColor={{ true: color.cloth }} accessibilityLabel={`${d.label}: ${f.label}`} />
                  </View>
                ))}
              </View>
            )) : null}
          </View>
        );
      })}
      <TextBox label="Terms on the pledge receipt" value={terms} onChange={(v) => { setTerms(v); sv.setMsg(null); }} err={sv.errs.receipt_terms_text} rows={5} />
      <TextBox label="Text on the closure certificate" value={closure} onChange={(v) => { setClosure(v); sv.setMsg(null); }} err={sv.errs.closure_certificate_text} rows={3} />
      <SaveBar save={save} busy={sv.m.isPending} disabled={!dirty} offline={offline} msg={sv.msg} />
    </Card>
  );
}

function TextBox({ label, value, onChange, err, rows }: { label: string; value: string; onChange: (v: string) => void; err?: string; rows: number }) {
  const t = useT();
  return (
    <View style={s.field}>
      <Text style={ui.label}>{t(label)}</Text>
      <TextInput style={[ui.input, s.area, { minHeight: touch + rows * 20 }, err ? ui.inputBad : null]} value={value} onChangeText={onChange} multiline maxLength={5000} textAlignVertical="top" accessibilityLabel={t(label)} />
      <Text style={ui.hint}>{t('Printed exactly as typed. {n} / 5,000', { n: value.length.toLocaleString('en-IN') })}</Text>
      {err ? <Text style={s.err} accessibilityRole="alert">{t(err)}</Text> : null}
    </View>
  );
}

const s = StyleSheet.create({
  field: { gap: space.xs, marginBottom: space.sm },
  group: { color: color.ink, fontSize: font.small, fontWeight: '600', marginTop: space.sm, marginBottom: space.xs },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
  err: { color: color.danger, fontSize: font.small, fontWeight: '500' },
  ok: { color: color.ok, fontSize: font.small, fontWeight: '500' },
  switchRow: { minHeight: touch, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.md },
  switchLabel: { color: color.ink, fontSize: font.small, flex: 1 },
  docHead: { minHeight: touch, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.md, borderTopWidth: 1, borderTopColor: color.line },
  docTitle: { color: color.ink, fontSize: font.body, fontWeight: '500', flex: 1 },
  docCount: { color: color.soft, fontSize: font.small },
  area: { paddingTop: space.sm },
});
