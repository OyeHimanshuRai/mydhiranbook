import { useQuery } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { ReactNode, useEffect, useState } from 'react';
import { Image, Linking, Pressable, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { api, ApiError } from '../../src/api';
import { useAuth } from '../../src/auth';
import { Avatar } from '../../src/CustomerCard';
import { useCustomerPhoto } from '../../src/customers/photo';
import { useT } from '../../src/i18n';
import { LoanCard } from '../../src/LoanCard';
import { color, font, radius, space, toneFor, touch } from '../../src/theme';
import type { CustomerDetailResponse } from '../../src/types/customer';
import { GateCard, useGate } from '../../src/ui';

const STATUS_LABELS: Record<string, string> = {
  pending_evidence: 'Awaiting evidence', active: 'Active', closed: 'Closed', renewed: 'Renewed', forfeited: 'Forfeited', cancelled: 'Cancelled',
};
const statusLabel = (key: string) => STATUS_LABELS[key] ?? key.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());

export default function CustomerScreen() {
  const { id: rawId } = useLocalSearchParams<{ id: string }>();
  const id = Array.isArray(rawId) ? rawId[0] : rawId;
  const gate = useGate();
  const { profile } = useAuth();
  const t = useT();
  return (
    <View style={s.page}>
      <TopBar editId={!gate && profile?.access === 'ok' && id && /^\d+$/.test(id) && profile.permissions.includes('dhiran.create') ? id : undefined} />
      {gate ? <View style={s.pad}><GateCard gate={gate} /></View>
        : profile?.access === 'ok' && id && /^\d+$/.test(id) ? <Detail id={id} />
        : <Message text={t('This customer is no longer available.')} />}
    </View>
  );
}

function TopBar({ title, editId }: { title?: string; editId?: string }) {
  const insets = useSafeAreaInsets();
  const t = useT();
  const router = useRouter();
  const back = () => (router.canGoBack() ? router.back() : router.replace('/customers'));
  return (
    <View style={[s.header, { paddingTop: insets.top + space.sm }]}>
      <Pressable onPress={back} style={s.backBtn} accessibilityRole="button" accessibilityLabel={t('Back')} hitSlop={8}>
        <Text style={s.backText}>{`‹ ${t('Back')}`}</Text>
      </Pressable>
      <Text style={s.headerTitle} numberOfLines={1} accessibilityRole="header">{title ?? t('Customer')}</Text>
      {editId ? (
        <Pressable onPress={() => router.push(`/customer/edit/${editId}`)} style={s.backBtn} accessibilityRole="button" accessibilityLabel={t('Edit customer')} hitSlop={8}>
          <Text style={s.backText}>{t('Edit')}</Text>
        </Pressable>
      ) : null}
    </View>
  );
}

function Detail({ id }: { id: string }) {
  const { signOut } = useAuth();
  const t = useT();
  const [pulling, setPulling] = useState(false);

  const q = useQuery({
    queryKey: ['customer', id],
    queryFn: () => api<CustomerDetailResponse>(`/customers/${id}`),
    retry: (n, e) => !(e instanceof ApiError && (e.code === 'not_found' || e.code === 'forbidden')) && n < 1,
  });

  const err = q.error instanceof ApiError ? q.error : null;
  const offline = err?.code === 'offline';
  useEffect(() => {
    if (err && (err.status === 401 || err.code === 'session_revoked')) void signOut();
  }, [err, signOut]);

  const onRefresh = async () => { setPulling(true); try { await q.refetch(); } finally { setPulling(false); } };

  if (q.isPending) return <Skeleton />;
  if (!q.data) {
    const text = err?.code === 'not_found' ? t('This customer is no longer available.') : err?.message ?? t('Something went wrong. Try again.');
    return <Message text={text} onRetry={err?.code === 'not_found' ? undefined : () => void q.refetch()} />;
  }

  const { customer, summary, loans } = q.data;
  const digits = (customer.mobile ?? '').replace(/\D/g, '');
  const tel = (customer.mobile ?? '').replace(/[^\d+]/g, '');
  const canWhatsApp = digits.length === 10;
  const open = (url: string) => { void Linking.openURL(url).catch(() => undefined); };
  const statusCounts = Object.entries(summary.loans_by_status).filter(([, n]) => n > 0);

  return (
    <>
      <ScrollView
        contentContainerStyle={s.scroll}
        refreshControl={<RefreshControl refreshing={pulling} onRefresh={onRefresh} tintColor={color.cloth} colors={[color.cloth]} />}
      >
        {q.isError ? (
          <View style={[s.banner, offline ? s.bannerCalm : s.bannerError]} accessibilityRole="alert">
            <Text style={[s.bannerText, { color: offline ? color.warn : color.danger }]}>
              {offline ? t('You are offline. Showing the last loaded details.') : err?.message ?? t('Something went wrong. Try again.')}
            </Text>
            {offline ? null : <Pressable onPress={() => void q.refetch()} style={s.bannerBtn} accessibilityRole="button" accessibilityLabel={t('Retry')}><Text style={s.link}>{t('Retry')}</Text></Pressable>}
          </View>
        ) : null}

        <Card title="Profile">
          <View style={s.who}>
            <ProfilePhoto id={customer.id} name={customer.name} hasPhoto={customer.has_photo} stamp={q.dataUpdatedAt} />
            <View style={{ flex: 1 }}>
              <Text style={s.name}>{customer.name}</Text>
              {customer.customer_code ? <Text style={s.soft}>{customer.customer_code}</Text> : null}
            </View>
          </View>
          {customer.mobile ? (
            <View style={s.contactRow}>
              <Pressable style={[s.actionBtn, s.callBtn]} onPress={() => open(`tel:${tel}`)} accessibilityRole="button" accessibilityLabel={t('Call {mobile}', { mobile: customer.mobile })}>
                <Text style={s.callText} numberOfLines={1}>{t('Call {mobile}', { mobile: customer.mobile })}</Text>
              </Pressable>
              {canWhatsApp ? (
                <Pressable style={[s.actionBtn, s.waBtn]} onPress={() => open(`https://wa.me/91${digits}`)} accessibilityRole="button" accessibilityLabel={t('Open WhatsApp chat with {name}', { name: customer.name })}>
                  <Text style={s.waText}>WhatsApp</Text>
                </Pressable>
              ) : null}
            </View>
          ) : <Field label="Mobile" value={null} />}
          <Field label="Address" value={customer.address} />
          <Field label="State code" value={customer.state_code} />
          <Field label="Notes" value={customer.notes} />
        </Card>

        <Card title="KYC">
          <KycRow label="PAN" on={customer.kyc.has_pan} masked={customer.kyc.pan_masked} />
          <KycRow label="Aadhaar" on={customer.kyc.has_id_number} masked={customer.kyc.aadhaar_masked} />
        </Card>

        <Card title="Loan summary">
          <View style={s.stats}>
            <Stat label="Active loans" value={String(summary.active_loans)} />
            <Stat label="Total loans" value={String(summary.total_loans)} />
          </View>
          <Stat label="Outstanding" value={summary.outstanding_formatted} />
          {statusCounts.length ? (
            <View style={s.pills}>
              {statusCounts.map(([key, n]) => {
                const tone = toneFor(key);
                return (
                  <View key={key} style={[s.pill, { backgroundColor: tone.bg }]} accessible accessibilityLabel={`${t(statusLabel(key))}: ${n}`}>
                    <Text style={[s.pillText, { color: tone.fg }]}>{`${t(statusLabel(key))} ${n}`}</Text>
                  </View>
                );
              })}
            </View>
          ) : null}
        </Card>

        <Text style={s.sectionTitle} accessibilityRole="header">{t('Loans')}</Text>
        {loans.length ? loans.map((l) => <LoanCard key={l.id} loan={l} />) : <Text style={s.empty}>{t('No loans for this customer yet')}</Text>}
      </ScrollView>
    </>
  );
}

/** The private photo (fetched with the signed-in token, shown from memory); initials until it arrives or when there is none. */
function ProfilePhoto({ id, name, hasPhoto, stamp }: { id: number; name: string; hasPhoto: boolean; stamp: number }) {
  const { uri } = useCustomerPhoto(id, hasPhoto, stamp);
  const t = useT();
  return uri ? <Image source={{ uri }} style={s.photo} accessibilityLabel={t('Photo of {name}', { name })} /> : <Avatar name={name} size={56} />;
}

function Card({ title, children }: { title: string; children: ReactNode }) {
  const t = useT();
  return (
    <View style={s.card}>
      <Text style={s.cardTitle} accessibilityRole="header">{t(title)}</Text>
      {children}
    </View>
  );
}

function Field({ label, value }: { label: string; value: string | null }) {
  const t = useT();
  return (
    <View style={s.field} accessible accessibilityLabel={`${t(label)}: ${value || t('not recorded')}`}>
      <Text style={s.label}>{t(label)}</Text>
      <Text style={value ? s.value : s.missing}>{value || t('Not recorded')}</Text>
    </View>
  );
}

function KycRow({ label, on, masked }: { label: string; on: boolean; masked: string | null }) {
  const t = useT();
  return (
    <View style={s.kycRow} accessible accessibilityLabel={`${label}: ${on ? `${t('on file')}${masked ? `, ${masked}` : ''}` : t('missing')}`}>
      <View style={{ flex: 1 }}>
        <Text style={s.label}>{label}</Text>
        {on && masked ? <Text style={s.value}>{masked}</Text> : null}
      </View>
      <View style={[s.pill, { backgroundColor: on ? color.okBg : color.warnBg }]}>
        <Text style={[s.pillText, { color: on ? color.ok : color.warn }]}>{on ? t('On file') : t('Missing')}</Text>
      </View>
    </View>
  );
}

function Stat({ label, value }: { label: string; value: string }) {
  const t = useT();
  return (
    <View style={s.stat} accessible accessibilityLabel={`${t(label)}: ${value}`}>
      <Text style={s.label}>{t(label)}</Text>
      <Text style={s.amount}>{value}</Text>
    </View>
  );
}

function Message({ text, onRetry }: { text: string; onRetry?: () => void }) {
  const t = useT();
  return (
    <View style={s.center}>
      <Text style={s.messageText} accessibilityRole="alert">{text}</Text>
      {onRetry ? <Pressable style={s.retryBtn} onPress={onRetry} accessibilityRole="button" accessibilityLabel={t('Retry')}><Text style={s.retryBtnText}>{t('Retry')}</Text></Pressable> : null}
    </View>
  );
}

function Skeleton() {
  const t = useT();
  return (
    <View style={s.scroll} accessibilityLabel={t('Loading customer')}>
      {[0, 1, 2].map((i) => (
        <View key={i} style={s.card}>
          <View style={[s.bar, { width: '40%' }]} />
          <View style={[s.bar, { width: '70%' }]} />
          <View style={[s.bar, { width: '55%' }]} />
        </View>
      ))}
    </View>
  );
}

const s = StyleSheet.create({
  page: { flex: 1, backgroundColor: color.paper },
  pad: { padding: space.md },
  header: { backgroundColor: color.cloth, paddingHorizontal: space.md, paddingBottom: space.md, flexDirection: 'row', alignItems: 'center', gap: space.sm },
  backBtn: { minHeight: touch, minWidth: touch, justifyContent: 'center' },
  backText: { color: color.onCloth, fontSize: font.body, fontWeight: '600' },
  headerTitle: { flex: 1, color: color.onCloth, fontSize: font.title, fontWeight: '700' },
  scroll: { padding: space.md, gap: space.md },
  card: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md, gap: space.md },
  cardTitle: { color: color.cloth, fontSize: font.small, fontWeight: '700', textTransform: 'uppercase', letterSpacing: 0.5 },
  photo: { width: 56, height: 56, borderRadius: 28 },
  who: { flexDirection: 'row', alignItems: 'center', gap: space.md },
  name: { color: color.ink, fontSize: font.title, fontWeight: '700' },
  soft: { color: color.soft, fontSize: font.small },
  contactRow: { flexDirection: 'row', gap: space.sm, flexWrap: 'wrap' },
  actionBtn: { minHeight: touch, paddingHorizontal: space.md, borderRadius: radius.md, justifyContent: 'center', alignItems: 'center' },
  callBtn: { flex: 1, minWidth: 140, backgroundColor: color.cloth },
  callText: { color: color.onCloth, fontSize: font.body, fontWeight: '700' },
  waBtn: { backgroundColor: color.okBg, borderWidth: 1, borderColor: color.ok },
  waText: { color: color.ok, fontSize: font.body, fontWeight: '700' },
  field: { gap: 2 },
  label: { color: color.soft, fontSize: 12 },
  value: { color: color.ink, fontSize: font.body },
  missing: { color: color.soft, fontSize: font.body, fontStyle: 'italic' },
  kycRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm, minHeight: touch },
  pill: { borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4 },
  pillText: { fontSize: 12, fontWeight: '700' },
  pills: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
  stats: { flexDirection: 'row', gap: space.md },
  stat: { flex: 1 },
  amount: { color: color.ink, fontSize: font.body, fontWeight: '700' },
  sectionTitle: { color: color.ink, fontSize: font.body, fontWeight: '700', marginTop: space.sm },
  empty: { color: color.soft, fontSize: font.body, textAlign: 'center', paddingVertical: space.lg },
  banner: { borderRadius: radius.md, paddingHorizontal: space.md, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm, minHeight: touch },
  bannerCalm: { backgroundColor: color.warnBg }, bannerError: { backgroundColor: color.dangerBg },
  bannerText: { flex: 1, fontSize: font.small, fontWeight: '600', paddingVertical: space.sm },
  bannerBtn: { minHeight: touch, justifyContent: 'center', paddingHorizontal: space.sm },
  link: { color: color.cloth, fontSize: font.small, fontWeight: '700' },
  center: { flex: 1, alignItems: 'center', justifyContent: 'center', padding: space.lg, gap: space.md },
  messageText: { color: color.soft, fontSize: font.body, textAlign: 'center' },
  retryBtn: { minHeight: touch, paddingHorizontal: space.lg, borderRadius: radius.md, backgroundColor: color.cloth, justifyContent: 'center' },
  retryBtnText: { color: color.onCloth, fontSize: font.body, fontWeight: '700' },
  bar: { height: 14, borderRadius: 7, backgroundColor: '#ece7e1' },
});
