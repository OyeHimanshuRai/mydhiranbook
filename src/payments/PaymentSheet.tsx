import { ReactNode, useState } from 'react';
import { ActivityIndicator, KeyboardAvoidingView, Modal, Pressable, ScrollView, StyleSheet, Text, TextInput, useWindowDimensions, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { ApiError } from '../api';
import { formatDate } from '../LoanCard';
import { color, font, radius, space, touch } from '../theme';
import { LoanDetail } from '../types/loan';
import { isFixedAmount, METHODS, PaymentKind, PaymentMethod } from './types';
import { RECORDED, usePayment, usePreclosePreview } from './usePayment';

const TITLE: Record<PaymentKind, string> = { pay_interest: 'Pay interest', repay: 'Repay principal', pre_close: 'Pre-close loan', pay_installment: 'Collect installment' };
const DONE: Record<PaymentKind, string> = { pay_interest: 'Interest payment recorded', repay: 'Repayment recorded', pre_close: 'Loan closed', pay_installment: 'Installment collected' };
const AMOUNT_RE = /^\d+(\.\d{1,2})?$/;

/** Keep digits and one dot, max 2 decimals, max 11 chars. */
function sanitize(t: string) {
  let v = t.replace(/[^0-9.]/g, '');
  const i = v.indexOf('.');
  if (i >= 0) v = v.slice(0, i + 1) + v.slice(i + 1).replace(/\./g, '').slice(0, 2);
  return v.slice(0, 11);
}

/** Display only: the typed text as en-IN rupees (12,34,567.50). No number maths. */
function inr(text: string) {
  const [i = '0', d = ''] = text.split('.');
  const int = i.replace(/^0+(?=\d)/, '');
  const rest = int.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, ',');
  return `₹${rest ? `${rest},` : ''}${int.slice(-3)}.${`${d}00`.slice(0, 2)}`;
}

type Props = { kind: PaymentKind; loanId: string; detail: LoanDetail; onClose: () => void };

/** Mounted only while open, so every open gets a fresh idempotency key and fresh state. */
export function PaymentSheet({ kind, loanId, detail, onClose }: Props) {
  const insets = useSafeAreaInsets();
  const { height } = useWindowDimensions();
  const pay = usePayment(loanId, kind);
  const preview = usePreclosePreview(loanId, kind === 'pre_close');
  const [text, setText] = useState('');
  const [method, setMethod] = useState<PaymentMethod>('cash');
  const [localErr, setLocalErr] = useState<string | null>(null);
  const [confirming, setConfirming] = useState(false);
  const [summary, setSummary] = useState(''); // frozen at Review so a background refetch cannot change what a retry says

  const isClose = kind === 'pre_close';
  const isInst = kind === 'pay_installment';
  const noAmount = isFixedAmount(kind);
  const inst = detail.installment;
  const locked = pay.phase === 'ambiguous'; // values are read-only until the outcome is known
  const recorded = pay.phase === 'conflict';
  const methodLabel = METHODS.find((m) => m.key === method)?.label ?? method;
  const err: ApiError | null = pay.error;
  const fieldErr = err?.code === 'validation_failed' ? err.field : null;
  const amountErr = localErr ?? (fieldErr === 'amount' ? err?.message ?? null : null);
  const methodErr = fieldErr === 'payment_method' ? err?.message ?? null : null;
  const boxErr = err && fieldErr !== 'amount' && fieldErr !== 'payment_method' ? err.message : null;
  const pv = preview.data;
  const blocked = (isClose && (!pv || !pv.allowed)) || (isInst && !inst);
  const checkLoan = () => { pay.refresh(); onClose(); };
  const close = () => { if (pay.pending) return; if (locked) pay.refresh(); onClose(); };

  const review = () => {
    if (!noAmount && !(AMOUNT_RE.test(text) && Number(text) > 0)) { setLocalErr('Enter an amount like 250 or 250.50, more than zero.'); return; }
    setLocalErr(null);
    setSummary(
      isClose ? `Close this loan and collect ${pv?.collect_formatted ?? ''}?`
        : isInst ? `Collect ${inst?.amount_formatted ?? ''} by ${methodLabel}?`
        : `Record ${inr(text)} ${kind === 'repay' ? 'principal repayment' : 'interest payment'} by ${methodLabel}?`,
    );
    setConfirming(true);
  };
  const confirm = async () => {
    const out = await pay.submit(noAmount ? { payment_method: method } : { amount: Number(text), payment_method: method });
    if (out === 'rejected') setConfirming(false); // definite no: fix the values and review again under a new key
    // ambiguous: stay on the confirm step, values locked, same key. conflict: the sheet switches to the notice.
  };
  const edit = (fn: () => void) => { if (locked) return; fn(); setLocalErr(null); pay.clearError(); };

  const m = detail.money;

  let body: ReactNode;
  if (pay.result) {
    const p = pay.result.payment;
    body = (
      <View style={s.stack}>
        <View style={s.okBox} accessibilityRole="alert" accessibilityLiveRegion="polite">
          <Text style={s.okTitle}>{'✓ '}{DONE[kind]}</Text>
          {p ? <Text style={s.okText}>{[p.amount_formatted, formatDate(p.date) ?? p.date].filter(Boolean).join(' · ')}</Text> : null}
          {pay.result.replayed ? <Text style={s.okText}>This was already recorded, nothing was charged twice.</Text> : null}
        </View>
        <Btn label="Done" onPress={onClose} />
      </View>
    );
  } else if (recorded) {
    body = (
      <View style={s.stack}>
        <View style={s.warnBox} accessibilityRole="alert" accessibilityLiveRegion="assertive"><Text style={s.warnText}>{RECORDED}</Text></View>
        <Btn label="Check payment history" onPress={checkLoan} />
      </View>
    );
  } else if (confirming || locked) {
    body = (
      <View style={s.stack}>
        <Text style={s.confirm} accessibilityRole="header">{summary}</Text>
        {isClose || isInst || locked ? <Line label="Payment method" value={methodLabel} /> : null}
        {locked ? (
          <>
            <ErrorBox text={`${boxErr ?? 'Something went wrong.'} We could not confirm whether this payment was recorded.`} />
            <Text style={s.muted}>The values are locked so a retry is exactly the same payment. Retrying is safe: it cannot be recorded twice.</Text>
            <View style={s.rowBtns}>
              <Btn label="Check the loan first" kind="ghost" disabled={pay.pending} onPress={checkLoan} />
              <Btn label={pay.pending ? 'Sending' : 'Retry the same payment'} busy={pay.pending} disabled={pay.pending} onPress={() => void confirm()} />
            </View>
          </>
        ) : (
          <>
            {boxErr ? <ErrorBox text={boxErr} /> : null}
            <View style={s.rowBtns}>
              <Btn label="Back" kind="ghost" disabled={pay.pending} onPress={() => { setConfirming(false); pay.clearError(); }} />
              <Btn label={pay.pending ? 'Sending' : 'Confirm'} busy={pay.pending} disabled={pay.pending} onPress={() => void confirm()} />
            </View>
          </>
        )}
      </View>
    );
  } else {
    body = (
      <View style={s.stack}>
        {kind === 'pay_interest' ? (<><Line label="Interest due" value={m.outstanding_interest_formatted} /><Line label="Penalty due" value={m.outstanding_penalty_formatted} /></>) : null}
        {kind === 'repay' ? <Line label="Outstanding principal" value={m.outstanding_principal_formatted} /> : null}
        {isInst ? (
          inst ? (
            <View style={s.stack}>
              <Text style={s.confirm}>Installment due {formatDate(inst.due_date) ?? inst.due_date ?? ''} · {inst.amount_formatted}</Text>
              {inst.late ? <Text style={s.lateText}>Late</Text> : null}
            </View>
          ) : <ErrorBox text="No installment is due right now. Close this and refresh the loan." />
        ) : null}
        {isClose ? <Preview loading={preview.isPending} error={preview.err?.message ?? null} data={pv} onRetry={() => void preview.refetch()} /> : isInst ? null : (
          <View>
            <Text style={s.label}>Amount (₹)</Text>
            <TextInput
              style={[s.input, amountErr ? s.inputBad : null]}
              value={text}
              onChangeText={(t) => edit(() => setText(sanitize(t)))}
              keyboardType="decimal-pad"
              maxLength={11}
              placeholder="0.00"
              placeholderTextColor={color.soft}
              accessibilityLabel="Amount in rupees"
              returnKeyType="done"
              autoFocus
            />
            {amountErr ? <Text style={s.fieldErr} accessibilityRole="alert">{amountErr}</Text> : null}
          </View>
        )}
        <View>
          <Text style={s.label}>Payment method</Text>
          <View style={s.chips} accessibilityRole="radiogroup">
            {METHODS.map((o) => {
              const on = o.key === method;
              return (
                <Pressable key={o.key} style={[s.chip, on && s.chipOn]} onPress={() => edit(() => setMethod(o.key))} accessibilityRole="radio" accessibilityState={{ selected: on }} accessibilityLabel={o.label}>
                  <Text style={[s.chipText, on && s.chipTextOn]}>{o.label}</Text>
                </Pressable>
              );
            })}
          </View>
          {methodErr ? <Text style={s.fieldErr} accessibilityRole="alert">{methodErr}</Text> : null}
        </View>
        {boxErr ? <ErrorBox text={boxErr} /> : null}
        <Btn label="Review" disabled={blocked} danger={isClose} onPress={review} />
      </View>
    );
  }

  return (
    <Modal visible transparent animationType="slide" onRequestClose={close} statusBarTranslucent>
      <KeyboardAvoidingView style={s.backdrop} behavior="padding">
        <Pressable style={StyleSheet.absoluteFill} onPress={close} accessibilityRole="button" accessibilityLabel="Close" />
        <View style={[s.sheet, { maxHeight: height * 0.92, paddingBottom: insets.bottom + space.md }]} accessibilityViewIsModal>
          <View style={s.head}>
            <View style={{ flex: 1 }}>
              <Text style={s.title} accessibilityRole="header">{TITLE[kind]}</Text>
              <Text style={s.muted}>{detail.loan.number}</Text>
            </View>
            <Pressable style={s.x} onPress={close} disabled={pay.pending} accessibilityRole="button" accessibilityLabel="Close"><Text style={s.xText}>✕</Text></Pressable>
          </View>
          <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingBottom: space.sm }}>{body}</ScrollView>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

function Line({ label, value }: { label: string; value: string }) {
  return (
    <View style={s.line} accessible accessibilityLabel={`${label}: ${value}`}>
      <Text style={s.muted}>{label}</Text>
      <Text style={s.lineVal}>{value}</Text>
    </View>
  );
}

function Preview({ loading, error, data, onRetry }: { loading: boolean; error: string | null; data: { collect_formatted: string; through_date: string; allowed: boolean; reason: string | null } | undefined; onRetry: () => void }) {
  if (loading) return <ActivityIndicator color={color.cloth} accessibilityLabel="Loading pre-close amount" />;
  if (!data) {
    return (
      <View style={s.stack}>
        <ErrorBox text={error ?? 'Could not load the pre-close amount.'} />
        <Btn label="Retry" kind="ghost" onPress={onRetry} />
      </View>
    );
  }
  return data.allowed ? (
    <Text style={s.confirm}>Collect {data.collect_formatted} to close this loan (up to {formatDate(data.through_date) ?? data.through_date})</Text>
  ) : (
    <ErrorBox text={data.reason ?? 'This loan cannot be pre-closed right now.'} />
  );
}

function ErrorBox({ text }: { text: string }) {
  return <View style={s.errBox} accessibilityRole="alert" accessibilityLiveRegion="assertive"><Text style={s.errText}>{text}</Text></View>;
}

function Btn({ label, onPress, disabled, busy, kind = 'solid', danger }: { label: string; onPress: () => void; disabled?: boolean; busy?: boolean; kind?: 'solid' | 'ghost'; danger?: boolean }) {
  const ghost = kind === 'ghost';
  return (
    <Pressable
      style={({ pressed }) => [s.btn, ghost ? s.btnGhost : danger ? s.btnDanger : s.btnSolid, disabled && s.btnOff, pressed && !disabled && { opacity: 0.8 }]}
      onPress={onPress}
      disabled={disabled}
      accessibilityRole="button"
      accessibilityLabel={label}
      accessibilityState={{ disabled: !!disabled, busy: !!busy }}
    >
      {busy ? <ActivityIndicator color={color.onCloth} /> : <Text style={[s.btnText, ghost && { color: color.cloth }]}>{label}</Text>}
    </Pressable>
  );
}

const s = StyleSheet.create({
  backdrop: { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  sheet: { backgroundColor: color.card, borderTopLeftRadius: radius.lg, borderTopRightRadius: radius.lg, paddingHorizontal: space.md, paddingTop: space.md },
  head: { flexDirection: 'row', alignItems: 'center', gap: space.sm, marginBottom: space.md },
  title: { color: color.ink, fontSize: font.title, fontWeight: '700' },
  x: { width: touch, height: touch, alignItems: 'center', justifyContent: 'center' },
  xText: { color: color.soft, fontSize: 20 },
  stack: { gap: space.md },
  line: { flexDirection: 'row', justifyContent: 'space-between', gap: space.md },
  lineVal: { color: color.ink, fontSize: font.body, fontWeight: '700' },
  muted: { color: color.soft, fontSize: font.small, lineHeight: 19 },
  label: { color: color.soft, fontSize: font.small, fontWeight: '600', marginBottom: space.xs },
  input: { minHeight: touch, borderWidth: 1, borderColor: color.line, borderRadius: radius.md, paddingHorizontal: space.md, fontSize: font.title, color: color.ink, backgroundColor: color.paper },
  inputBad: { borderColor: color.danger },
  fieldErr: { color: color.danger, fontSize: font.small, marginTop: space.xs },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
  chip: { minHeight: touch, paddingHorizontal: space.md, borderRadius: 999, borderWidth: 1, borderColor: color.line, backgroundColor: color.paper, justifyContent: 'center' },
  chipOn: { backgroundColor: color.cloth, borderColor: color.cloth },
  chipText: { color: color.ink, fontSize: font.body, fontWeight: '600' },
  chipTextOn: { color: color.onCloth },
  confirm: { color: color.ink, fontSize: font.body, fontWeight: '700', lineHeight: 23 },
  warnBox: { backgroundColor: color.warnBg, borderRadius: radius.md, padding: space.md },
  warnText: { color: color.warn, fontSize: font.body, fontWeight: '600', lineHeight: 23 },
  lateText: { color: color.danger, fontSize: font.small, fontWeight: '700' },
  errBox: { backgroundColor: color.dangerBg, borderRadius: radius.md, padding: space.md },
  errText: { color: color.danger, fontSize: font.body, fontWeight: '600' },
  okBox: { backgroundColor: color.okBg, borderRadius: radius.md, padding: space.md, gap: space.xs },
  okTitle: { color: color.ok, fontSize: font.title, fontWeight: '700' },
  okText: { color: color.ok, fontSize: font.body },
  rowBtns: { flexDirection: 'row', gap: space.sm },
  btn: { flex: 1, minHeight: touch, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center', paddingHorizontal: space.md },
  btnSolid: { backgroundColor: color.cloth },
  btnDanger: { backgroundColor: color.danger },
  btnGhost: { backgroundColor: color.card, borderWidth: 1, borderColor: color.cloth },
  btnOff: { opacity: 0.5 },
  btnText: { color: color.onCloth, fontSize: font.body, fontWeight: '700' },
});
