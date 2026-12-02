import { useQuery } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { api, ApiError } from '../../src/api';
import { useAuth } from '../../src/auth';
import { ActionsCard, ActivityCard, BalanceCard, CustomerCard, EvidenceCard, InstallmentCard, ItemsCard, PaymentsCard, TermsCard } from '../../src/loanDetail';
import { useEvidenceUploadVisible } from '../../src/evidence/EvidenceUploadCard';
import { useT } from '../../src/i18n';
import { LoanExtras } from '../../src/loanExtras';
import { PaymentSheet } from '../../src/payments/PaymentSheet';
import { ConfirmActionSheet } from '../../src/actions/ConfirmActionSheet';
import { ReleaseSheet } from '../../src/actions/ReleaseSheet';
import { RenewSheet } from '../../src/actions/RenewSheet';
import { isPaymentKind } from '../../src/payments/types';
import { color, font, radius, space, toneFor, touch } from '../../src/theme';
import { isConfirmAction, LoanDetail } from '../../src/types/loan';

export default function LoanDetailScreen() {
  const { id: raw } = useLocalSearchParams<{ id: string }>();
  const id = Array.isArray(raw) ? raw[0] : raw;
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { signOut } = useAuth();
  const t = useT();
  const [pulling, setPulling] = useState(false);
  const [sheet, setSheet] = useState<string | null>(null); // the action key whose sheet is open

  const q = useQuery({
    queryKey: ['loan', id],
    queryFn: () => api<LoanDetail>(`/loans/${encodeURIComponent(id ?? '')}`),
    enabled: !!id,
  });

  const err = q.error instanceof ApiError ? q.error : null;
  const offline = err?.code === 'offline';
  useEffect(() => {
    if (err && (err.status === 401 || err.code === 'session_revoked')) void signOut();
  }, [err, signOut]);

  const d = q.data;
  const tone = d ? toneFor(d.loan.status) : null;
  const onRefresh = async () => { setPulling(true); try { await q.refetch(); } finally { setPulling(false); } };
  const back = () => (router.canGoBack() ? router.back() : router.replace('/loans'));

  let body;
  if (!id) body = <Message text={t('This loan is no longer available.')} />;
  else if (q.isPending) body = <Skeleton />;
  else if (!d) {
    body = err?.code === 'not_found' ? <Message text={t('This loan is no longer available.')} />
      : err?.status === 403 || err?.code === 'forbidden' ? <Message text={t('You do not have access to this loan.')} />
      : <Message text={err?.message ?? t('Something went wrong. Try again.')} onRetry={() => void q.refetch()} />;
  } else {
    body = (
      <>
        {q.isError ? (
          <View style={[s.banner, offline ? s.bannerCalm : s.bannerError]} accessibilityRole="alert">
            <Text style={[s.bannerText, { color: offline ? color.warn : color.danger }]}>
              {offline ? t('You are offline. Showing the last loaded details.') : err?.message ?? t('Something went wrong. Try again.')}
            </Text>
            {offline ? null : <Pressable onPress={() => void q.refetch()} style={s.bannerBtn} accessibilityRole="button" accessibilityLabel={t('Retry')}><Text style={s.retryText}>{t('Retry')}</Text></Pressable>}
          </View>
        ) : null}
        <BalanceCard money={d.money} />
        <TermsCard loan={d.loan} />
        {d.customer ? <CustomerCard customer={d.customer} onOpen={() => router.push(`/customer/${d.customer?.id}`)} /> : null}
        <ItemsCard items={d.items} />
        {d.installment ? <InstallmentCard inst={d.installment} /> : null}
        <PaymentsCard payments={d.payments} />
        <ReadOnlyEvidence detail={d} />
        <LoanExtras detail={d} />
        {d.activity ? <ActivityCard activity={d.activity} loanId={d.loan.id} /> : null}
        <ActionsCard actions={d.actions} onAction={setSheet} />
      </>
    );
  }

  return (
    <View style={s.page}>
      <View style={[s.header, { paddingTop: insets.top + space.sm }]}>
        <Pressable style={s.back} onPress={back} accessibilityRole="button" accessibilityLabel={t('Back')}><Text style={s.backText}>‹</Text></Pressable>
        <Text style={s.title} numberOfLines={1} accessibilityRole="header">{d?.loan.number ?? t('Loan')}</Text>
        {d && tone ? <View style={[s.pill, { backgroundColor: tone.bg }]}><Text style={[s.pillText, { color: tone.fg }]}>{t(d.loan.status_label)}</Text></View> : null}
      </View>
      <ScrollView
        contentContainerStyle={s.content}
        refreshControl={<RefreshControl refreshing={pulling} onRefresh={onRefresh} tintColor={color.cloth} colors={[color.cloth]} />}
      >
        {body}
      </ScrollView>
      {sheet && id && d ? (
        isPaymentKind(sheet) ? <PaymentSheet kind={sheet} loanId={id} detail={d} onClose={() => setSheet(null)} />
        : sheet === 'release_item' ? <ReleaseSheet loanId={id} detail={d} onClose={() => setSheet(null)} />
        : sheet === 'renew' ? <RenewSheet loanId={id} detail={d} onClose={() => setSheet(null)} onOpenLoan={(newId) => { setSheet(null); router.replace(`/loan/${newId}`); }} />
        : isConfirmAction(sheet) ? <ConfirmActionSheet kind={sheet} loanId={id} detail={d} onClose={() => setSheet(null)} />
        : null
      ) : null}
    </View>
  );
}

/** The upload card already lists evidence while it is visible, so the read-only card shows only otherwise. */
function ReadOnlyEvidence({ detail }: { detail: LoanDetail }) {
  return useEvidenceUploadVisible(detail) ? null : <EvidenceCard evidence={detail.evidence} />;
}

function Message({ text, onRetry }: { text: string; onRetry?: () => void }) {
  const t = useT();
  return (
    <View style={s.center}>
      <Text style={s.errorText} accessibilityRole="alert">{text}</Text>
      {onRetry ? <Pressable style={s.retryBtn} onPress={onRetry} accessibilityRole="button" accessibilityLabel={t('Retry')}><Text style={s.retryBtnText}>{t('Retry')}</Text></Pressable> : null}
    </View>
  );
}

function Skeleton() {
  const t = useT();
  return (
    <View style={{ gap: space.md }} accessibilityLabel={t('Loading loan')}>
      {[0, 1, 2].map((i) => (
        <View key={i} style={s.skelCard}>
          <View style={[s.bar, { width: '35%' }]} />
          <View style={[s.bar, { width: '60%', height: 22, marginTop: space.sm }]} />
          <View style={[s.bar, { width: '85%', marginTop: space.sm }]} />
        </View>
      ))}
    </View>
  );
}

const s = StyleSheet.create({
  page: { flex: 1, backgroundColor: color.paper },
  header: { backgroundColor: color.cloth, paddingHorizontal: space.sm, paddingBottom: space.md, flexDirection: 'row', alignItems: 'center', gap: space.sm },
  back: { width: touch, height: touch, alignItems: 'center', justifyContent: 'center' },
  backText: { color: color.onCloth, fontSize: 34, lineHeight: 38 },
  title: { color: color.onCloth, fontSize: font.title, fontWeight: '700', flex: 1 },
  pill: { borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4, marginRight: space.sm },
  pillText: { fontSize: 12, fontWeight: '700' },
  content: { padding: space.md, gap: space.md, paddingBottom: space.xl },
  banner: { borderRadius: radius.md, paddingHorizontal: space.md, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm, minHeight: touch },
  bannerCalm: { backgroundColor: color.warnBg }, bannerError: { backgroundColor: color.dangerBg },
  bannerText: { flex: 1, fontSize: font.small, fontWeight: '600', paddingVertical: space.sm },
  bannerBtn: { minHeight: touch, justifyContent: 'center', paddingHorizontal: space.sm },
  retryText: { color: color.cloth, fontSize: font.small, fontWeight: '700' },
  skelCard: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md },
  bar: { height: 14, borderRadius: 7, backgroundColor: '#ece7e1' },
  center: { alignItems: 'center', justifyContent: 'center', padding: space.lg, gap: space.md, paddingTop: space.xl },
  errorText: { color: color.danger, fontSize: font.body, textAlign: 'center' },
  retryBtn: { minHeight: touch, paddingHorizontal: space.lg, borderRadius: radius.md, backgroundColor: color.cloth, justifyContent: 'center' },
  retryBtnText: { color: color.onCloth, fontSize: font.body, fontWeight: '700' },
});
