import { useState } from 'react';
import { ActivityIndicator, Text, TextInput, View } from 'react-native';
import { IconBtn } from '../BtnContent';
import { useT } from '../i18n';
import { useOnline } from '../network';
import { OfflineHint } from '../ui';
import { METHODS, PaymentMethod } from '../payments/types';
import { color } from '../theme';
import { LoanDetail } from '../types/loan';
import { Btn, ErrorBox, Line, MethodChips, OkBox, Sheet, ss, WarnBox, useArmed } from './SheetShell';
import { loanToOpen, RECORDED_ACTION, useAction, useRenewPreview } from './useAction';

const TENURE_RE = /^\d{1,2}$/;
const RATE_RE = /^\d{1,2}(\.\d{1,2})?$/;
const validTenure = (t: string) => TENURE_RE.test(t) && Number(t) >= 1 && Number(t) <= 60;
const validRate = (t: string) => RATE_RE.test(t) && Number(t) >= 0 && Number(t) <= 10;
/** "2.00" -> "2", "1.50" -> "1.5": the stored rate as the person would type it. */
const plain = (v: string | number | null | undefined) => (v === null || v === undefined ? '' : String(v).replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, ''));

type Props = { loanId: string; detail: LoanDetail; onClose: () => void; onOpenLoan: (id: number) => void };

/** Renew with new terms. The amount comes from the server's renew-preview (the same helpers the renewal charges with) and is frozen at Review. Mounted only while open. */
export function RenewSheet({ loanId, detail, onClose, onOpenLoan }: Props) {
  const act = useAction(loanId, 'renew');
  const online = useOnline();
  const t = useT();
  const [tenure, setTenure] = useState(plain(detail.loan.tenure_months));
  const [rate, setRate] = useState(plain(detail.loan.interest_rate_monthly));
  const [method, setMethod] = useState<PaymentMethod>('cash');
  const [confirming, setConfirming] = useState(false);
  const armed = useArmed(confirming);
  const [summary, setSummary] = useState('');
  const [note, setNote] = useState(''); // frozen "advance months" line

  const okTerms = validTenure(tenure) && validRate(rate);
  const preview = useRenewPreview(loanId, tenure, rate, okTerms);
  const pv = preview.data;
  const locked = act.phase === 'ambiguous';
  const recorded = act.phase === 'conflict';
  const methodLabel = METHODS.find((m) => m.key === method)?.label ?? method;
  const err = act.error;
  const fieldErr = err?.code === 'validation_failed' ? err.field : null;
  const tenureErr = fieldErr === 'tenure_months' ? err?.message ?? null : !tenure || validTenure(tenure) ? null : t('Enter whole months from 1 to 60.');
  const rateErr = fieldErr === 'interest_rate_monthly' ? err?.message ?? null : !rate || validRate(rate) ? null : t('Enter a rate from 0 to 10, like 1.5.');
  const methodErr = fieldErr === 'payment_method' ? err?.message ?? null : null;
  const boxErr = err && !['tenure_months', 'interest_rate_monthly', 'payment_method'].includes(fieldErr ?? '') ? err.message : null;
  const checkLoan = () => { act.refresh(); onClose(); };
  const edit = (fn: () => void) => { if (locked) return; fn(); act.clearError(); };
  const openNew = () => { if (act.result) onOpenLoan(loanToOpen(act.result)); };

  const review = () => {
    if (!pv || !pv.allowed) return;
    setSummary(t('Renew for {n} {months} at {rate}% a month and collect {amount} by {method}?', { n: tenure, months: t(tenure === '1' ? 'month' : 'months'), rate, amount: pv.collect_now_formatted, method: t(methodLabel) }));
    setNote(pv.advance_months > 0 ? t('Includes {amount} advance interest for {n} {months}.', { amount: pv.advance_amount_formatted, n: pv.advance_months, months: t(pv.advance_months === 1 ? 'month' : 'months') }) : '');
    setConfirming(true);
  };
  const confirm = async () => {
    const out = await act.submit({ tenure_months: Number(tenure), interest_rate_monthly: Number(rate), payment_method: method });
    if (out === 'rejected') setConfirming(false);
  };

  let body;
  if (act.result) {
    const p = act.result.payment;
    body = (
      <View style={ss.stack}>
        <OkBox title="Loan renewed" lines={[p?.amount_formatted ? t('Collected {amount}', { amount: p.amount_formatted }) : null, act.result.replayed ? t('This was already done, nothing was charged twice.') : null, t('The new loan is open next.')]} />
        <Btn label="Open the renewed loan" onPress={openNew} />
      </View>
    );
  } else if (recorded) {
    body = (
      <View style={ss.stack}>
        <WarnBox text={RECORDED_ACTION} />
        <Btn label="Check the loan" onPress={checkLoan} />
      </View>
    );
  } else if (confirming || locked) {
    body = (
      <View style={ss.stack}>
        <Text style={ss.confirm} accessibilityRole="header">{summary}</Text>
        {note ? <Text style={ss.muted}>{note}</Text> : null}
        {locked ? (
          <>
            <ErrorBox text={`${boxErr ?? t('Something went wrong.')} ${t('We could not confirm whether this renewal was recorded.')}`} />
            <Text style={ss.muted}>{t('The values are locked so a retry is exactly the same renewal. Retrying is safe: it cannot happen twice.')}</Text>
            <OfflineHint />
            <View style={ss.rowBtns}>
              <Btn label="Check the loan first" kind="ghost" disabled={act.pending} onPress={checkLoan} />
              <Btn label={act.pending ? 'Sending' : 'Retry the same renewal'} busy={act.pending} disabled={act.pending || !online} onPress={() => void confirm()} />
            </View>
          </>
        ) : (
          <>
            {boxErr ? <ErrorBox text={boxErr} /> : null}
            <OfflineHint />
            <View style={ss.rowBtns}>
              <Btn label="Back" kind="ghost" disabled={act.pending} onPress={() => { setConfirming(false); act.clearError(); }} />
              <Btn label={act.pending ? 'Sending' : 'Confirm renewal'} busy={act.pending} disabled={act.pending || !armed || !online} onPress={() => void confirm()} />
            </View>
          </>
        )}
      </View>
    );
  } else {
    body = (
      <View style={ss.stack}>
        <Text style={ss.muted}>{t('The old loan closes as renewed and a new loan starts today with the same items and principal. Interest and penalty due are collected now.')}</Text>
        <View>
          <Text style={ss.label}>{t('New tenure (months)')}</Text>
          <TextInput
            style={[ss.input, tenureErr ? ss.inputBad : null]}
            value={tenure}
            onChangeText={(t) => edit(() => setTenure(t.replace(/\D/g, '').replace(/^0+(?=\d)/, '').slice(0, 2)))}
            keyboardType="number-pad"
            maxLength={2}
            accessibilityLabel={t('New tenure in months')}
          />
          {tenureErr ? <Text style={ss.fieldErr} accessibilityRole="alert">{tenureErr}</Text> : null}
        </View>
        <View>
          <Text style={ss.label}>{t('Interest rate (% a month)')}</Text>
          <TextInput
            style={[ss.input, rateErr ? ss.inputBad : null]}
            value={rate}
            onChangeText={(t) => edit(() => setRate(t.replace(/[^0-9.]/g, '').slice(0, 5)))}
            keyboardType="decimal-pad"
            maxLength={5}
            accessibilityLabel={t('Interest rate per month')}
          />
          {rateErr ? <Text style={ss.fieldErr} accessibilityRole="alert">{rateErr}</Text> : null}
        </View>
        <MethodChips method={method} onChange={(m) => edit(() => setMethod(m))} error={methodErr} />
        {okTerms ? (
          preview.ready && pv ? (
            pv.allowed ? (
              <View style={ss.stack} accessibilityLiveRegion="polite">
                <Line label="Interest and penalty due" value={pv.renewal_due_formatted} />
                {pv.advance_months > 0 ? <Line label={t('Advance interest ({n} {months})', { n: pv.advance_months, months: t(pv.advance_months === 1 ? 'month' : 'months') })} value={pv.advance_amount_formatted} /> : null}
                <Line label="Collect now" value={pv.collect_now_formatted} />
              </View>
            ) : <ErrorBox text="Only an active loan can be renewed." />
          ) : preview.err ? (
            <View style={ss.stack}>
              <ErrorBox text={preview.err.message} />
              <IconBtn icon="refresh" label={t('Retry')} onPress={() => void preview.refetch()} />
            </View>
          ) : <ActivityIndicator color={color.cloth} accessibilityLabel={t('Working out the amount')} />
        ) : null}
        {boxErr ? <ErrorBox text={boxErr} /> : null}
        <Btn label="Review" disabled={!okTerms || !preview.ready || !pv?.allowed} onPress={review} />
      </View>
    );
  }

  return (
    <Sheet title="Renew loan" sub={detail.loan.number} pending={act.pending} locked={locked} onClose={() => { if (act.result) openNew(); else onClose(); }}>
      {body}
    </Sheet>
  );
}
