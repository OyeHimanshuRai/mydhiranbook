import { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, Text, TextInput, View } from 'react-native';
import { useT } from '../i18n';
import { useOnline } from '../network';
import { OfflineHint } from '../ui';
import { formatDate } from '../LoanCard';
import { METHODS, PaymentMethod } from '../payments/types';
import { color } from '../theme';
import { LoanDetail } from '../types/loan';
import { AMOUNT_RE, Btn, ErrorBox, inr, Line, MethodChips, OkBox, Sheet, sanitize, ss, WarnBox, useArmed } from './SheetShell';
import { RECORDED_ACTION, useAction, useReleasePreview } from './useAction';

type Props = { loanId: string; detail: LoanDetail; onClose: () => void };

/** Release one pledged item against a payment. The server says the least it accepts (shown and prefilled); it still decides. Mounted only while open. */
export function ReleaseSheet({ loanId, detail, onClose }: Props) {
  const items = detail.items.filter((i) => i.status === 'pledged');
  const act = useAction(loanId, 'release-item');
  const online = useOnline();
  const t = useT();
  const [itemId, setItemId] = useState<number | null>(items.length === 1 ? items[0].id : null);
  const preview = useReleasePreview(loanId, itemId);
  const [text, setText] = useState('');
  const [touched, setTouched] = useState(false);
  const [note, setNote] = useState('');
  const [method, setMethod] = useState<PaymentMethod>('cash');
  const [localErr, setLocalErr] = useState<string | null>(null);
  const [confirming, setConfirming] = useState(false);
  const armed = useArmed(confirming);
  const [summary, setSummary] = useState(''); // frozen at Review so a refetch cannot change what a retry says

  const min = preview.data?.minimum ?? null;
  useEffect(() => { if (!touched && min) setText(min); }, [min, touched]);

  const locked = act.phase === 'ambiguous';
  const recorded = act.phase === 'conflict';
  const item = items.find((i) => i.id === itemId);
  const methodLabel = METHODS.find((m) => m.key === method)?.label ?? method;
  const err = act.error;
  const fieldErr = err?.code === 'validation_failed' ? err.field : null;
  const amountErr = localErr ?? (fieldErr === 'payment_amount' ? err?.message ?? null : null);
  const noteErr = fieldErr === 'condition_note' ? err?.message ?? null : null;
  const methodErr = fieldErr === 'payment_method' ? err?.message ?? null : null;
  const itemErr = fieldErr === 'item_id' ? err?.message ?? null : null;
  const boxErr = err && !['payment_amount', 'condition_note', 'payment_method', 'item_id'].includes(fieldErr ?? '') ? err.message : null;
  const checkLoan = () => { act.refresh(); onClose(); };
  const edit = (fn: () => void) => { if (locked) return; fn(); setLocalErr(null); act.clearError(); };

  const review = () => {
    if (!item) { setLocalErr(t('Choose the item to release.')); return; }
    if (!(AMOUNT_RE.test(text) && Number(text) >= 0)) { setLocalErr(t('Enter an amount like 250 or 250.50.')); return; }
    setLocalErr(null);
    setSummary(t('Release {item} and record {amount} by {method}?', { item: item.description, amount: inr(text), method: t(methodLabel) }));
    setConfirming(true);
  };
  const confirm = async () => {
    const out = await act.submit({ item_id: itemId, payment_amount: Number(text), payment_method: method, ...(note.trim() ? { condition_note: note.trim() } : {}) });
    if (out === 'rejected') setConfirming(false);
  };

  let body;
  if (act.result) {
    const p = act.result.payment;
    body = (
      <View style={ss.stack}>
        <OkBox title="Item released" lines={[p?.amount_formatted ? [p.amount_formatted, formatDate(p.date ?? null) ?? p.date].filter(Boolean).join(' · ') : null, act.result.replayed ? t('This was already recorded, nothing was charged twice.') : null]} />
        <Btn label="Done" onPress={onClose} />
      </View>
    );
  } else if (recorded) {
    body = (
      <View style={ss.stack}>
        <WarnBox text={RECORDED_ACTION} />
        <Btn label="Check payment history" onPress={checkLoan} />
      </View>
    );
  } else if (confirming || locked) {
    body = (
      <View style={ss.stack}>
        <Text style={ss.confirm} accessibilityRole="header">{summary}</Text>
        {note.trim() ? <Line label="Condition note" value={note.trim()} /> : null}
        {locked ? (
          <>
            <ErrorBox text={`${boxErr ?? t('Something went wrong.')} ${t('We could not confirm whether this release was recorded.')}`} />
            <Text style={ss.muted}>{t('The values are locked so a retry is exactly the same release. Retrying is safe: it cannot be recorded twice.')}</Text>
            <OfflineHint />
            <View style={ss.rowBtns}>
              <Btn label="Check the loan first" kind="ghost" disabled={act.pending} onPress={checkLoan} />
              <Btn label={act.pending ? 'Sending' : 'Retry the same release'} busy={act.pending} disabled={act.pending || !online} onPress={() => void confirm()} />
            </View>
          </>
        ) : (
          <>
            {boxErr ? <ErrorBox text={boxErr} /> : null}
            <OfflineHint />
            <View style={ss.rowBtns}>
              <Btn label="Back" kind="ghost" disabled={act.pending} onPress={() => { setConfirming(false); act.clearError(); }} />
              <Btn label={act.pending ? 'Sending' : 'Confirm release'} busy={act.pending} disabled={act.pending || !armed || !online} onPress={() => void confirm()} />
            </View>
          </>
        )}
      </View>
    );
  } else if (items.length === 0) {
    body = <ErrorBox text="No pledged item is left to release. Close this and refresh the loan." />;
  } else {
    body = (
      <View style={ss.stack}>
        <View>
          <Text style={ss.label}>{t('Item to release')}</Text>
          <View style={{ gap: 8 }} accessibilityRole="radiogroup">
            {items.map((i) => {
              const on = i.id === itemId;
              return (
                <Pressable key={i.id} style={[ss.pick, on && ss.pickOn]} onPress={() => edit(() => { setItemId(i.id); setTouched(false); setText(''); })} accessibilityRole="radio" accessibilityState={{ selected: on }} accessibilityLabel={`${i.description}, ${i.market_value_formatted ?? ''}`}>
                  <Text style={ss.lineVal}>{i.description}</Text>
                  <Text style={ss.muted}>{[i.purity_label, i.net_weight ? `${i.net_weight} g ${t('net')}` : null, i.market_value_formatted].filter(Boolean).join(' · ')}</Text>
                </Pressable>
              );
            })}
          </View>
          {itemErr ? <Text style={ss.fieldErr} accessibilityRole="alert">{itemErr}</Text> : null}
        </View>
        {itemId !== null ? (
          <View>
            <Text style={ss.label}>{t('Amount to record (₹)')}</Text>
            {preview.isPending ? <ActivityIndicator color={color.cloth} accessibilityLabel={t('Loading release amount')} /> : null}
            {preview.data?.minimum_formatted ? <Text style={ss.muted}>{t('Least that releases this item: {amount} (interest and penalty due, plus its share of the principal)', { amount: preview.data.minimum_formatted })}</Text> : null}
            {preview.err ? <Text style={ss.fieldErr}>{preview.err.message}</Text> : null}
            <TextInput
              style={[ss.input, amountErr ? ss.inputBad : null, { marginTop: 4 }]}
              value={text}
              onChangeText={(t) => edit(() => { setTouched(true); setText(sanitize(t)); })}
              keyboardType="decimal-pad"
              maxLength={11}
              placeholder="0.00"
              placeholderTextColor={color.soft}
              accessibilityLabel={t('Amount in rupees')}
              returnKeyType="done"
            />
            {amountErr ? <Text style={ss.fieldErr} accessibilityRole="alert">{amountErr}</Text> : null}
          </View>
        ) : null}
        <MethodChips method={method} onChange={(m) => edit(() => setMethod(m))} error={methodErr} />
        <View>
          <Text style={ss.label}>{t('Condition note (optional)')}</Text>
          <TextInput
            style={[ss.input, ss.inputSmall, noteErr ? ss.inputBad : null]}
            value={note}
            onChangeText={(t) => edit(() => setNote(t))}
            maxLength={500}
            placeholder={t('Condition of the item when handed back')}
            placeholderTextColor={color.soft}
            accessibilityLabel={t('Condition note, optional')}
          />
          {noteErr ? <Text style={ss.fieldErr} accessibilityRole="alert">{noteErr}</Text> : null}
        </View>
        {boxErr ? <ErrorBox text={boxErr} /> : null}
        <Btn label="Review" disabled={itemId === null || preview.isPending} onPress={review} />
      </View>
    );
  }

  return (
    <Sheet title="Release item" sub={detail.loan.number} pending={act.pending} locked={locked} onClose={onClose}>
      {body}
    </Sheet>
  );
}
