import { useRouter } from 'expo-router';
import { ScrollView, StyleSheet, Text, View } from 'react-native';
import { isNetworkError } from '../../src/api';
import { useT } from '../../src/i18n';
import { Btn, Card, ErrorBox, KV, Screen, ui } from '../../src/more/common';
import { ImportGate } from '../../src/more/ImportGate';
import { ImportLoan, useOldLoanImport } from '../../src/more/useOldLoanImport';
import { color, font, space } from '../../src/theme';

/** Bring in old loans from a CSV: get the template, fill it in on a computer or phone, pick it here, read the check, confirm. */
export default function ImportOldLoans() {
  return <ImportGate title="Import old loans"><ImportOldLoansScreen /></ImportGate>;
}

function ImportOldLoansScreen() {
  const router = useRouter();
  const t = useT();
  const { pick, confirm, reset, shareTemplate, preview, done, error, busy, final } = useOldLoanImport();
  const toList = () => router.replace('/old-loans');

  if (done) {
    return (
      <Screen title="Import old loans">
        <ScrollView contentContainerStyle={ui.body}>
          <View style={s.done} accessibilityRole="alert" accessibilityLiveRegion="polite">
            <Text style={s.doneTitle}>{'✓ '}{done.imported === 1 ? t('1 old loan brought in') : t('{n} old loans brought in', { n: done.imported })}</Text>
            {done.skipped > 0 ? <Text style={s.doneText}>{t('{n} skipped ({tickets}). Fix those rows and import them again.', { n: done.skipped, tickets: `${done.skipped_tickets.join(', ')}${done.skipped > done.skipped_tickets.length ? ', ...' : ''}` })}</Text> : null}
          </View>
          <Btn label="Back to old loans" onPress={toList} />
          <Btn label="Import another file" ghost onPress={reset} />
        </ScrollView>
      </Screen>
    );
  }

  return (
    <Screen title="Import old loans">
      <ScrollView contentContainerStyle={ui.body}>
        {!preview ? (
          <>
            <Text style={ui.hint}>{t('One row per pledged item. Rows with the same ticket number are one loan. Up to 2000 rows and 1 MB per file, saved as CSV.')}</Text>
            <Btn label="Get the template" ghost busy={busy} onPress={() => void shareTemplate()} />
            <Btn label="Choose a CSV file" busy={busy} onPress={() => void pick()} />
          </>
        ) : (
          <>
            <Card title="What the file holds">
              <KV label="Loans in the file" value={preview.total} />
              <KV label="Ready to bring in" value={preview.ready} />
              <KV label="With problems (skipped)" value={preview.with_problems} />
            </Card>
            {preview.loans.map((l) => <LoanRow key={`${l.ticket}-${l.row}`} loan={l} />)}
          </>
        )}
        {error ? <ErrorBox text={error.message} /> : null}
        {preview ? (
          <>
            {final
              ? <Btn label="Back to old loans" onPress={toList} />
              : <Btn label={error && isNetworkError(error) && error.code !== 'no_network' ? 'Send again' : preview.ready === 1 ? 'Bring in 1 loan' : t('Bring in {n} loans', { n: preview.ready })} busy={busy} disabled={preview.ready === 0} onPress={() => void confirm()} />}
            {final ? null : <Btn label="Choose another file" ghost disabled={busy} onPress={reset} />}
          </>
        ) : null}
      </ScrollView>
    </Screen>
  );
}

function LoanRow({ loan }: { loan: ImportLoan }) {
  const t = useT();
  const ok = loan.problem_count === 0;
  return (
    <View style={[s.row, ok ? s.rowOk : s.rowBad]} accessible accessibilityLabel={ok ? t('Ticket {ticket}, ready', { ticket: loan.ticket }) : t('Ticket {ticket}, {n} problems', { ticket: loan.ticket, n: loan.problem_count })}>
      <Text style={s.ticket}>{loan.ticket}{loan.customer ? ` - ${loan.customer}` : ''}</Text>
      <Text style={ui.hint}>{[loan.lent_formatted && t('Lent {amount}', { amount: loan.lent_formatted }), loan.owed_formatted && t('Owed {amount}', { amount: loan.owed_formatted }), loan.items === 1 ? t('1 item') : t('{n} items', { n: loan.items })].filter(Boolean).join(' | ')}</Text>
      {ok ? <Text style={s.ok}>{t('Ready')}</Text> : loan.problems.map((p) => <Text key={p} style={s.bad}>{t(p)}</Text>)}
      {loan.problem_count > loan.problems.length ? <Text style={s.bad}>{t('and {n} more', { n: loan.problem_count - loan.problems.length })}</Text> : null}
    </View>
  );
}

const s = StyleSheet.create({
  done: { backgroundColor: color.okBg, borderRadius: 12, padding: space.md, gap: space.xs },
  doneTitle: { color: color.ok, fontSize: font.title, fontWeight: '600' },
  doneText: { color: color.ok, fontSize: font.body },
  row: { backgroundColor: color.card, borderRadius: 12, borderWidth: 1, padding: space.md, gap: space.xs },
  rowOk: { borderColor: color.line }, rowBad: { borderColor: color.danger },
  ticket: { color: color.ink, fontSize: font.body, fontWeight: '600' },
  ok: { color: color.ok, fontSize: font.small, fontWeight: '600' },
  bad: { color: color.danger, fontSize: font.small },
});
