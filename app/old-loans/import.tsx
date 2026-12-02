import { useRouter } from 'expo-router';
import { ScrollView, StyleSheet, Text, View } from 'react-native';
import { Btn, Card, ErrorBox, KV, Screen, ui } from '../../src/more/common';
import { ImportLoan, useOldLoanImport } from '../../src/more/useOldLoanImport';
import { color, font, space } from '../../src/theme';

/** Bring in old loans from a CSV: get the template, fill it in on a computer or phone, pick it here, read the check, confirm. */
export default function ImportOldLoans() {
  const router = useRouter();
  const { pick, confirm, reset, shareTemplate, preview, done, error, busy, final } = useOldLoanImport();
  const toList = () => router.replace('/old-loans');

  if (done) {
    return (
      <Screen title="Import old loans">
        <ScrollView contentContainerStyle={ui.body}>
          <View style={s.done} accessibilityRole="alert" accessibilityLiveRegion="polite">
            <Text style={s.doneTitle}>{'✓ '}{done.imported} old {done.imported === 1 ? 'loan' : 'loans'} brought in</Text>
            {done.skipped > 0 ? <Text style={s.doneText}>{done.skipped} skipped ({done.skipped_tickets.join(', ')}{done.skipped > done.skipped_tickets.length ? ', ...' : ''}). Fix those rows and import them again.</Text> : null}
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
            <Text style={ui.hint}>One row per pledged item. Rows with the same ticket number are one loan. Up to 2000 rows and 1 MB per file, saved as CSV.</Text>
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
              : <Btn label={error && error.code === 'offline' ? 'Send again' : `Bring in ${preview.ready} ${preview.ready === 1 ? 'loan' : 'loans'}`} busy={busy} disabled={preview.ready === 0} onPress={() => void confirm()} />}
            {final ? null : <Btn label="Choose another file" ghost disabled={busy} onPress={reset} />}
          </>
        ) : null}
      </ScrollView>
    </Screen>
  );
}

function LoanRow({ loan }: { loan: ImportLoan }) {
  const ok = loan.problem_count === 0;
  return (
    <View style={[s.row, ok ? s.rowOk : s.rowBad]} accessible accessibilityLabel={`Ticket ${loan.ticket}, ${ok ? 'ready' : `${loan.problem_count} problems`}`}>
      <Text style={s.ticket}>{loan.ticket}{loan.customer ? ` - ${loan.customer}` : ''}</Text>
      <Text style={ui.hint}>{[loan.lent_formatted && `Lent ${loan.lent_formatted}`, loan.owed_formatted && `Owed ${loan.owed_formatted}`, `${loan.items} ${loan.items === 1 ? 'item' : 'items'}`].filter(Boolean).join(' | ')}</Text>
      {ok ? <Text style={s.ok}>Ready</Text> : loan.problems.map((p) => <Text key={p} style={s.bad}>{p}</Text>)}
      {loan.problem_count > loan.problems.length ? <Text style={s.bad}>and {loan.problem_count - loan.problems.length} more</Text> : null}
    </View>
  );
}

const s = StyleSheet.create({
  done: { backgroundColor: color.okBg, borderRadius: 12, padding: space.md, gap: space.xs },
  doneTitle: { color: color.ok, fontSize: font.title, fontWeight: '700' },
  doneText: { color: color.ok, fontSize: font.body },
  row: { backgroundColor: color.card, borderRadius: 12, borderWidth: 1, padding: space.md, gap: space.xs },
  rowOk: { borderColor: color.line }, rowBad: { borderColor: color.danger },
  ticket: { color: color.ink, fontSize: font.body, fontWeight: '700' },
  ok: { color: color.ok, fontSize: font.small, fontWeight: '700' },
  bad: { color: color.danger, fontSize: font.small },
});
