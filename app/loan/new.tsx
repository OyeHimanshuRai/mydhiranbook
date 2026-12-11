import { usePreventRemove } from 'expo-router/react-navigation';
import { useQuery } from '@tanstack/react-query';
import { useLocalSearchParams, useNavigation, useRouter } from 'expo-router';
import { useEffect, useMemo, useState } from 'react';
import { Alert, ScrollView, StyleSheet, Text, View } from 'react-native';
import { KeyboardSpace } from '../../src/KeyboardSpace';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { api } from '../../src/api';
import { useArmed } from '../../src/actions/SheetShell';
import { AppBar } from '../../src/AppBar';
import { useAuth } from '../../src/auth';
import { useT } from '../../src/i18n';
import { useOnline } from '../../src/network';
import { OfflineHint } from '../../src/ui';
import { Card } from '../../src/loanDetail';
import { fetchBorrower, useCreateLoan, useLoanDraft, useLoanPreview } from '../../src/newloan/hooks';
import { uploadPhoto } from '../../src/newloan/photo';
import { BorrowerKyc, BorrowerStep, Btn, DOCS, ItemsStep, KycStep, PreviewPanel, ReviewStep, Stepper, TermsStep } from '../../src/newloan/Steps';
import { Borrower, createBody, Docs, draftHasContent, emptyItem, emptyTerms, fromDraft, itemReady, ItemForm, Options, previewBody, rateError, TermsForm, toDraft, withDefaults } from '../../src/newloan/types';
import { color, font, radius, space, readable } from '../../src/theme';

const STEPS = ['Borrower', 'Items', 'Terms', 'KYC', 'Review']; // the web form's sections, then a last look
const LAST = STEPS.length;
const first = (v: string | string[] | undefined) => (Array.isArray(v) ? v[0] : v);

export default function NewLoan() {
  const { profile } = useAuth();
  const t = useT();
  const allowed = profile?.access === 'ok' && profile.permissions.includes('dhiran.create');
  return (
    <View style={s.page}>
      <AppBar title={t('New loan')} />
      {allowed ? <Wizard /> : <Text style={s.denied} accessibilityRole="alert">{t('You do not have permission to create loans.')}</Text>}
    </View>
  );
}

function Wizard() {
  const t = useT();
  const online = useOnline();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const params = useLocalSearchParams<{ customer_id?: string | string[] }>();
  const customerParam = first(params.customer_id);

  const [step, setStep] = useState(1);
  const [borrower, setBorrower] = useState<Borrower | null>(null);
  const [items, setItems] = useState<ItemForm[]>(() => [emptyItem()]);
  const [terms, setTerms] = useState<TermsForm>(emptyTerms);
  const [docs, setDocs] = useState<Docs>({});
  const [uploading, setUploading] = useState<{ done: number; total: number } | null>(null);
  const [skipped, setSkipped] = useState<{ id: number; failed: number } | null>(null);

  // A customer just added on the customer screen comes back as ?customer_id=.
  useEffect(() => {
    if (!customerParam || !/^\d+$/.test(customerParam)) return;
    let live = true;
    void fetchBorrower(customerParam).then((b) => { if (live && b) { setBorrower(b); setStep((n) => (n === 1 ? 2 : n)); } });
    return () => { live = false; };
  }, [customerParam]);

  const options = useQuery({ queryKey: ['new-loan-options'], queryFn: () => api<Options>('/new-loan/options') });
  useEffect(() => { if (options.data) setTerms((now) => withDefaults(now, options.data)); }, [options.data]);
  const kyc = useQuery({
    queryKey: ['customer', String(borrower?.id), 'kyc'], enabled: !!borrower,
    queryFn: () => api<{ customer: { kyc: BorrowerKyc } }>(`/customers/${borrower?.id}`).then((d) => d.customer.kyc),
  });
  useEffect(() => { setDocs({}); }, [borrower?.id]); // never carry one borrower's papers to the next

  const create = useCreateLoan();
  const locked = create.pending || create.phase !== 'idle'; // while Create is being sent nothing can be edited either

  const draftFields = useMemo(() => toDraft(items, terms), [items, terms]);
  const draft = useLoanDraft(draftFields, !locked && draftHasContent(draftFields));
  const restore = () => {
    if (!draft.found) return;
    const d = fromDraft(draft.found);
    if (d.items.length) setItems(d.items);
    setTerms(options.data ? withDefaults(d.terms, options.data) : d.terms);
    draft.accept();
  };

  const validRates = !rateError(terms.rate) && !rateError(terms.penalty);
  const preview = useLoanPreview(validRates && step >= 2 && items.some((i) => i.description.trim() || i.gross.trim() || i.value.trim()) ? previewBody(items, terms) : null);

  const validLimit = !preview.loading && !preview.error && preview.data?.itemsDone === true && preview.data.principalProblem === false && preview.data.overLimit === false;
  const termsReady = validRates && !!terms.principal.trim() && items.every((i) => itemReady(i)) && validLimit;
  const ready = [!!borrower, items.every((i) => itemReady(i, true)), termsReady, termsReady];
  const shown = locked ? LAST : step;
  const armed = useArmed(shown === LAST); // Create sits where Next was: a double tap must not skip Review

  // Back goes one step, then asks before leaving; it never leaves while the loan or its photos are being sent.
  const navigation = useNavigation();
  const sending = create.pending || (!!uploading && uploading.done < uploading.total);
  const unsaved = !!borrower || draftHasContent(draftFields) || Object.keys(docs).length > 0 || items.some((i) => i.photos.length > 0);
  usePreventRemove(sending || create.phase === 'ambiguous' || (create.phase === 'idle' && (step > 1 || unsaved)), ({ data }) => {
    const leave = () => navigation.dispatch(data.action);
    if (data.action.type !== 'GO_BACK' && data.action.type !== 'POP') return leave(); // the screen's own buttons
    if (sending) return Alert.alert(t('Please wait'), t('The loan is still being saved.'));
    if (create.phase === 'idle' && step > 1) return setStep(step - 1);
    const [title, text] = create.phase === 'ambiguous'
      ? [t('Leave this loan?'), t('The loan may already be created. Check the Loans list before making it again.')]
      : [t('Leave without creating the loan?'), t('The borrower and photos will be lost.')];
    Alert.alert(title, text, [{ text: t('Stay'), style: 'cancel' }, { text: t('Leave'), style: 'destructive', onPress: leave }]);
  });

  const submit = async () => {
    if (!borrower || !validRates || (create.phase === 'idle' && !termsReady)) return;
    const d = await create.submit(createBody(borrower, items, terms));
    if (!d) return;
    draft.stop();
    // Item photos and the borrower's papers: the new loan's items come back in the order they were listed.
    const serverItems = [...d.loan.items].sort((a, b) => a.id - b.id);
    const jobs = items.flatMap((it, n) => {
      const id = serverItems[n]?.id;
      return id === undefined ? [] : it.photos.map((photo) => ({ photo, type: 'item_photo', id: id as number | undefined }));
    });
    for (const doc of DOCS) {
      const photo = docs[doc.key];
      if (photo) jobs.push({ photo, type: doc.key, id: undefined });
    }
    let failed = 0;
    setUploading({ done: 0, total: jobs.length });
    for (const [n, j] of jobs.entries()) {
      try { await uploadPhoto(d.loan.loan.id, j.photo, j.type, j.id); } catch { failed++; }
      setUploading({ done: n + 1, total: jobs.length });
    }
    if (failed) { setSkipped({ id: d.loan.loan.id, failed }); return; }
    router.replace(`/loan/${d.loan.loan.id}`);
  };

  if (skipped) {
    return (
      <View style={s.body}>
        <Card title="Loan created">
          <Text style={s.text}>{skipped.failed === 1 ? t('The loan was created, but 1 photo was not uploaded. Add it on the loan screen.') : t('The loan was created, but {n} photos were not uploaded. Add them on the loan screen.', { n: skipped.failed })}</Text>
          <Btn label="Open loan" onPress={() => router.replace(`/loan/${skipped.id}`)} />
        </Card>
      </View>
    );
  }

  return (
    <KeyboardSpace style={{ flex: 1 }}>
      <ScrollView contentContainerStyle={s.content} keyboardShouldPersistTaps="handled">
        <Stepper step={shown} names={STEPS} onGo={locked ? undefined : setStep} />
        {options.isError ? (
          <View style={s.notice} accessibilityRole="alert">
            <Text style={s.noticeText}>{t('Could not load the shop settings.')}</Text>
            <Btn label="Try again" kind="plain" onPress={() => void options.refetch()} />
          </View>
        ) : null}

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
        {shown === 2 ? <ItemsStep items={items} onChange={setItems} previewItems={preview.data?.items} options={options.data} goldRate={terms.goldRate} /> : null}
        {shown === 3 ? (
          <>
            <TermsStep terms={terms} onChange={setTerms} items={items} onItems={setItems} options={options.data} preview={preview.data} />
            {validRates ? <PreviewPanel data={preview.data} loading={preview.loading} error={preview.error} onRetry={preview.retry} /> : null}
          </>
        ) : null}
        {shown === 4 ? (
          <>
            <KycStep kyc={kyc.data} docs={docs} onDocs={setDocs} notes={terms.notes} onNotes={(notes) => setTerms({ ...terms, notes })} />
            {preview.error ? <PreviewPanel data={preview.data} loading={preview.loading} error={preview.error} onRetry={preview.retry} /> : null}
          </>
        ) : null}
        {shown === LAST ? (
          <>
            <ReviewStep borrower={borrower} items={items} terms={terms} docs={docs} options={options.data} preview={preview.data} onEdit={locked ? undefined : setStep} />
            {validRates ? <PreviewPanel data={preview.data} loading={preview.loading} error={preview.error} onRetry={preview.retry} /> : null}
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
          {shown < LAST ? <Btn label="Next" disabled={!ready[shown - 1]} onPress={() => { if (ready[shown - 1]) setStep(shown + 1); }} />
            : create.phase === 'conflict' || create.phase === 'done' ? null
            : <><OfflineHint /><Btn label={create.phase === 'ambiguous' ? 'Try again' : 'Create loan'} busy={create.pending} disabled={!online || (create.phase === 'idle' && (!armed || !termsReady))} onPress={() => void submit()} /></>}
        </View>
      </View>
    </KeyboardSpace>
  );
}

const s = StyleSheet.create({
  page: { flex: 1, backgroundColor: color.paper },
  denied: { color: color.danger, fontSize: font.body, padding: space.lg, textAlign: 'center' },
  content: { ...readable, padding: space.md, gap: space.md, paddingBottom: space.xl },
  body: { padding: space.md },
  text: { color: color.ink, fontSize: font.body, lineHeight: 22 },
  error: { color: color.danger, fontSize: font.body, fontWeight: '500' },
  notice: { backgroundColor: color.warnBg, borderRadius: radius.md, padding: space.md, gap: space.sm },
  noticeText: { color: color.warn, fontSize: font.small, fontWeight: '500', lineHeight: 19 },
  row: { flexDirection: 'row', gap: space.sm },
  footer: { flexDirection: 'row', gap: space.sm, paddingHorizontal: space.md, paddingTop: space.sm, backgroundColor: color.paper, borderTopWidth: 1, borderTopColor: color.line },
});
