import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useMemo, useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useAuth } from '../../src/auth';
import { useT } from '../../src/i18n';
import { Card, Row } from '../../src/loanDetail';
import { fetchBorrower, useCreateLoan, useLoanDraft, useLoanPreview } from '../../src/newloan/hooks';
import { uploadPhoto } from '../../src/newloan/photo';
import { BorrowerStep, Btn, ItemsStep, PreviewPanel, TermsStep } from '../../src/newloan/Steps';
import { Borrower, createBody, draftHasContent, emptyItem, emptyTerms, fromDraft, itemReady, ItemForm, previewBody, TermsForm, toDraft } from '../../src/newloan/types';
import { color, font, radius, space, touch } from '../../src/theme';

const STEPS = ['Borrower', 'Items', 'Terms', 'Review'];
const first = (v: string | string[] | undefined) => (Array.isArray(v) ? v[0] : v);

export default function NewLoan() {
  const { profile } = useAuth();
  const t = useT();
  const insets = useSafeAreaInsets();
  const router = useRouter();
  const back = () => (router.canGoBack() ? router.back() : router.replace('/loans'));
  const allowed = profile?.access === 'ok' && profile.permissions.includes('dhiran.create');
  return (
    <View style={s.page}>
      <View style={[s.header, { paddingTop: insets.top + space.sm }]}>
        <Pressable style={s.backBtn} onPress={back} accessibilityRole="button" accessibilityLabel={t('Back')}><Text style={s.backText}>‹</Text></Pressable>
        <Text style={s.title} accessibilityRole="header">{t('New loan')}</Text>
      </View>
      {allowed ? <Wizard /> : <Text style={s.denied} accessibilityRole="alert">{t('You do not have permission to create loans.')}</Text>}
    </View>
  );
}

function Wizard() {
  const t = useT();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const params = useLocalSearchParams<{ customer_id?: string | string[] }>();
  const customerParam = first(params.customer_id);

  const [step, setStep] = useState(1);
  const [borrower, setBorrower] = useState<Borrower | null>(null);
  const [items, setItems] = useState<ItemForm[]>(() => [emptyItem()]);
  const [terms, setTerms] = useState<TermsForm>(emptyTerms);
  const [uploading, setUploading] = useState<{ done: number; total: number } | null>(null);
  const [skipped, setSkipped] = useState<{ id: number; failed: number } | null>(null);

  // A customer just added on the customer screen comes back as ?customer_id=.
  useEffect(() => {
    if (!customerParam || !/^\d+$/.test(customerParam)) return;
    let live = true;
    void fetchBorrower(customerParam).then((b) => { if (live && b) { setBorrower(b); setStep((n) => (n === 1 ? 2 : n)); } });
    return () => { live = false; };
  }, [customerParam]);

  const create = useCreateLoan();
  const locked = create.phase !== 'idle';

  const draftFields = useMemo(() => toDraft(items, terms), [items, terms]);
  const draft = useLoanDraft(draftFields, !locked && draftHasContent(draftFields));
  const restore = () => {
    if (!draft.found) return;
    const d = fromDraft(draft.found);
    if (d.items.length) setItems(d.items);
    setTerms(d.terms);
    draft.accept();
  };

  const preview = useLoanPreview(step >= 2 && items.some((i) => i.description.trim() || i.gross.trim() || i.value.trim()) ? previewBody(items, terms) : null);

  const ready = [!!borrower, items.every(itemReady), !!terms.principal.trim()];
  const shown = locked ? 4 : step;

  const submit = async () => {
    if (!borrower) return;
    const d = await create.submit(createBody(borrower, items, terms));
    if (!d) return;
    draft.stop();
    // Item photos: the new loan's items come back in the order they were listed.
    const serverItems = [...d.loan.items].sort((a, b) => a.id - b.id);
    const jobs = items.map((it, n) => ({ photo: it.photo, id: serverItems[n]?.id })).filter((j): j is { photo: NonNullable<ItemForm['photo']>; id: number } => !!j.photo && j.id !== undefined);
    let failed = 0;
    setUploading({ done: 0, total: jobs.length });
    for (const [n, j] of jobs.entries()) {
      try { await uploadPhoto(d.loan.loan.id, j.photo, 'item_photo', j.id); } catch { failed++; }
      setUploading({ done: n + 1, total: jobs.length });
    }
    if (failed) { setSkipped({ id: d.loan.loan.id, failed }); return; }
    router.replace(`/loan/${d.loan.loan.id}`);
  };

  if (skipped) {
    return (
      <View style={s.body}>
        <Card title="Loan created">
          <Text style={s.text}>{skipped.failed === 1 ? t('The loan was created, but 1 item photo was not uploaded. Add it on the loan screen.') : t('The loan was created, but {n} item photos were not uploaded. Add them on the loan screen.', { n: skipped.failed })}</Text>
          <Btn label="Open loan" onPress={() => router.replace(`/loan/${skipped.id}`)} />
        </Card>
      </View>
    );
  }

  return (
    <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <ScrollView contentContainerStyle={s.content} keyboardShouldPersistTaps="handled">
        <Text style={s.stepLabel} accessibilityLabel={t('Step {n} of 4: {name}', { n: shown, name: t(STEPS[shown - 1]) })}>{t('Step {n} of 4', { n: shown })} · {t(STEPS[shown - 1])}</Text>

        {draft.found && !locked ? (
          <View style={s.notice} accessibilityRole="alert">
            <Text style={s.noticeText}>{t('You have an unsaved loan from earlier. The borrower is not saved: choose them again.')}</Text>
            <View style={s.row}>
              <Btn label="Restore" onPress={restore} />
              <Btn label="Discard" kind="plain" onPress={() => void draft.discard()} />
            </View>
          </View>
        ) : null}

        {shown === 1 ? <BorrowerStep borrower={borrower} onPick={setBorrower} onAddNew={() => router.push({ pathname: '/customer/new', params: { returnTo: 'newloan' } } as never)} /> : null}
        {shown === 2 ? <ItemsStep items={items} onChange={setItems} previewItems={preview.data?.items} /> : null}
        {shown === 3 ? (
          <>
            <TermsStep terms={terms} onChange={setTerms} />
            <PreviewPanel data={preview.data} loading={preview.loading} error={preview.error} />
          </>
        ) : null}
        {shown === 4 ? (
          <>
            <Card title="Borrower">
              <Row label="Name" value={borrower?.name} />
              <Row label="Mobile" value={borrower?.mobile} />
            </Card>
            <Card title="Items">
              {items.map((it, n) => (
                <Row key={it.key} label={`${n + 1}. ${it.description}`} value={preview.data?.items[n]?.market_value_formatted ?? it.metal} />
              ))}
            </Card>
            <Card title="Terms">
              <Row label="Loan amount" value={terms.principal ? `Rs ${terms.principal}` : null} />
              <Row label="Interest rate" value={terms.rate ? `${terms.rate}% ${t('per month')}` : t('Shop default')} />
              <Row label="Tenure" value={terms.tenure ? `${terms.tenure} ${t('months')}` : t('Shop default')} />
              <Row label="Interest type" value={terms.interestType || t('Shop default')} />
              <Row label="Paid out by" value={t(terms.method.replace('_', ' '))} />
            </Card>
            <PreviewPanel data={preview.data} loading={preview.loading} error={preview.error} />
            {create.phase === 'ambiguous' ? (
              <View style={s.notice} accessibilityRole="alert">
                <Text style={s.noticeText}>{t('We could not confirm whether the loan was created. Your details are locked. Try again to send the same request safely, or look in the Loans list first.')}</Text>
                <Btn label="Open Loans" kind="plain" onPress={() => router.replace('/loans')} />
              </View>
            ) : null}
            {create.phase === 'conflict' ? (
              <View style={s.notice} accessibilityRole="alert">
                <Text style={s.noticeText}>{t('This request was already recorded. Check the Loans list before creating another loan.')}</Text>
                <Btn label="Open Loans" onPress={() => router.replace('/loans')} />
              </View>
            ) : null}
            {create.error && create.phase !== 'conflict' ? <Text style={s.error} accessibilityRole="alert">{t(create.error.message)}</Text> : null}
            {uploading ? <Text style={s.text} accessibilityRole="alert">{t('Loan created. Uploading photos {done} of {total}...', { done: uploading.done, total: uploading.total })}</Text> : null}
          </>
        ) : null}
      </ScrollView>

      <View style={[s.footer, { paddingBottom: insets.bottom + space.sm }]}>
        {!locked && shown > 1 ? <Btn label="Back" kind="plain" onPress={() => setStep(shown - 1)} /> : null}
        <View style={{ flex: 1 }}>
          {shown < 4 ? <Btn label="Next" disabled={!ready[shown - 1]} onPress={() => setStep(shown + 1)} />
            : create.phase === 'conflict' || create.phase === 'done' ? null
            : <Btn label={create.phase === 'ambiguous' ? 'Try again' : 'Create loan'} busy={create.pending} onPress={() => void submit()} />}
        </View>
      </View>
    </KeyboardAvoidingView>
  );
}

const s = StyleSheet.create({
  page: { flex: 1, backgroundColor: color.paper },
  header: { backgroundColor: color.cloth, paddingHorizontal: space.sm, paddingBottom: space.md, flexDirection: 'row', alignItems: 'center', gap: space.sm },
  backBtn: { width: touch, height: touch, alignItems: 'center', justifyContent: 'center' },
  backText: { color: color.onCloth, fontSize: 34, lineHeight: 38 },
  title: { color: color.onCloth, fontSize: font.title, fontWeight: '700', flex: 1 },
  denied: { color: color.danger, fontSize: font.body, padding: space.lg, textAlign: 'center' },
  content: { padding: space.md, gap: space.md, paddingBottom: space.xl },
  body: { padding: space.md },
  stepLabel: { color: color.soft, fontSize: font.small, fontWeight: '700' },
  text: { color: color.ink, fontSize: font.body, lineHeight: 22 },
  error: { color: color.danger, fontSize: font.body, fontWeight: '600' },
  notice: { backgroundColor: color.warnBg, borderRadius: radius.md, padding: space.md, gap: space.sm },
  noticeText: { color: color.warn, fontSize: font.small, fontWeight: '600', lineHeight: 19 },
  row: { flexDirection: 'row', gap: space.sm },
  footer: { flexDirection: 'row', gap: space.sm, paddingHorizontal: space.md, paddingTop: space.sm, backgroundColor: color.paper, borderTopWidth: 1, borderTopColor: color.line },
});
