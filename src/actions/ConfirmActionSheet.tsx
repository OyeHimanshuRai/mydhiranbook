import { useState } from 'react';
import { Text, TextInput, View } from 'react-native';
import { useT } from '../i18n';
import { useOnline } from '../network';
import { OfflineHint } from '../ui';
import { color } from '../theme';
import { ACTION_LABELS, ConfirmAction, isDestructiveAction, LoanDetail } from '../types/loan';
import { Btn, ErrorBox, OkBox, Sheet, ss, WarnBox, useArmed } from './SheetShell';
import { RECORDED_ACTION, useAction } from './useAction';

const PATH: Record<ConfirmAction, string> = { cancel: 'cancel', activate: 'activate', send_notice: 'send-notice', forfeit: 'forfeit' };
const TITLE: Record<ConfirmAction, string> = { cancel: 'Cancel this loan?', activate: 'Activate this loan?', send_notice: 'Send forfeiture notice?', forfeit: 'Forfeit this loan?' };
const DONE: Record<ConfirmAction, string> = { cancel: 'Loan cancelled', activate: 'Loan activated', send_notice: 'Forfeiture notice sent', forfeit: 'Loan forfeited' };
const WORKING: Record<ConfirmAction, string> = { cancel: 'Cancelling', activate: 'Activating', send_notice: 'Sending', forfeit: 'Forfeiting' };
const WHAT: Record<ConfirmAction, string> = {
  cancel: 'Cancelling reverses what was booked when the loan was made: the payout goes back in, any processing fee goes back out, and the pledged items are marked as returned to the borrower. The loan is closed for good. This cannot be undone.',
  activate: 'The required photo and ID proof are on file. The loan becomes active and can take payments.',
  send_notice: 'The notice records today’s balance and starts the notice period. When that period ends, the pledged items can be forfeited. The borrower should be told.',
  forfeit: 'The pledged items are marked as forfeited and the whole outstanding balance is written off. The borrower loses the items. This cannot be undone.',
};
const SURE: Partial<Record<ConfirmAction, string>> = {
  cancel: 'Last check. Cancel the loan now?',
  forfeit: 'Last check. Forfeit the loan and write off its balance now?',
};

type Props = { kind: ConfirmAction; loanId: string; detail: LoanDetail; onClose: () => void };

/** Cancel, activate, send notice, forfeit. Cancel and forfeit need a second, explicit tap. Mounted only while open (one idempotency key per open). */
export function ConfirmActionSheet({ kind, loanId, detail, onClose }: Props) {
  const act = useAction(loanId, PATH[kind]);
  const online = useOnline();
  const t = useT();
  const danger = isDestructiveAction(kind);
  const [sure, setSure] = useState(false);
  const armed = useArmed(!danger || sure);
  const [reason, setReason] = useState('');
  const locked = act.phase === 'ambiguous';
  const recorded = act.phase === 'conflict';
  const err = act.error;
  const reasonErr = err?.code === 'validation_failed' && err.field === 'reason' ? err.message : null;
  const boxErr = err && !reasonErr ? err.message : null;
  const checkLoan = () => { act.refresh(); onClose(); };

  const confirm = async () => {
    const body = kind === 'cancel' && reason.trim() ? { reason: reason.trim() } : {};
    const out = await act.submit(body);
    if (out === 'rejected') setSure(false); // a definite no: read the reason and decide again under a new key
  };

  let body;
  if (act.result) {
    body = (
      <View style={ss.stack}>
        <OkBox title={DONE[kind]} lines={[act.result.replayed ? 'This was already done, nothing happened twice.' : null]} />
        <Btn label="Done" onPress={onClose} />
      </View>
    );
  } else if (recorded) {
    body = (
      <View style={ss.stack}>
        <WarnBox text={RECORDED_ACTION} />
        <Btn label="Check the loan" onPress={checkLoan} />
      </View>
    );
  } else if (locked) {
    body = (
      <View style={ss.stack}>
        <ErrorBox text={`${boxErr ?? t('Something went wrong.')} ${t('We could not confirm whether this was done.')}`} />
        <Text style={ss.muted}>{t('Retrying is safe: it cannot happen twice.')}</Text>
        <OfflineHint />
            <View style={ss.rowBtns}>
          <Btn label="Check the loan first" kind="ghost" disabled={act.pending} onPress={checkLoan} />
          <Btn label={act.pending ? WORKING[kind] : 'Retry the same'} busy={act.pending} disabled={act.pending || !online} danger={danger} onPress={() => void confirm()} />
        </View>
      </View>
    );
  } else {
    const second = danger && sure;
    body = (
      <View style={ss.stack}>
        <Text style={ss.body}>{t(WHAT[kind])}</Text>
        {kind === 'cancel' && !second ? (
          <View>
            <Text style={ss.label}>{t('Reason (optional)')}</Text>
            <TextInput
              style={[ss.input, ss.inputSmall, reasonErr ? ss.inputBad : null]}
              value={reason}
              onChangeText={(t) => { setReason(t); act.clearError(); }}
              maxLength={255}
              placeholder={t('Why is this loan cancelled?')}
              placeholderTextColor={color.soft}
              accessibilityLabel={t('Reason for cancelling, optional')}
            />
            {reasonErr ? <Text style={ss.fieldErr} accessibilityRole="alert">{reasonErr}</Text> : null}
          </View>
        ) : null}
        {second ? <Text style={[ss.confirm, { color: color.danger }]} accessibilityRole="header">{t(SURE[kind] ?? '')}</Text> : null}
        {boxErr ? <ErrorBox text={boxErr} /> : null}
        <OfflineHint />
            <View style={ss.rowBtns}>
          {second ? <Btn label="Back" kind="ghost" disabled={act.pending} onPress={() => { setSure(false); act.clearError(); }} /> : <Btn label="Not now" kind="ghost" disabled={act.pending} onPress={onClose} />}
          {danger && !sure ? (
            <Btn label="Continue" danger onPress={() => { act.clearError(); setSure(true); }} />
          ) : (
            <Btn label={act.pending ? WORKING[kind] : t('Yes, {action}', { action: t(ACTION_LABELS[kind] ?? kind).toLowerCase() })} busy={act.pending} disabled={act.pending || !armed || !online} danger={danger} onPress={() => void confirm()} />
          )}
        </View>
      </View>
    );
  }

  return (
    <Sheet title={TITLE[kind]} sub={detail.loan.number} pending={act.pending} locked={locked} onClose={onClose}>
      {body}
    </Sheet>
  );
}
