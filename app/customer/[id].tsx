import { Ionicons } from '@expo/vector-icons';
import { useQuery } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { ReactNode, useEffect, useState } from 'react';
import { Image, Linking, Pressable, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { api, ApiError } from '../../src/api';
import { AppBar, IconButton } from '../../src/AppBar';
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
      <TopBar id={id} canEdit={!gate && profile?.access === 'ok' && !!id && /^\d+$/.test(id) && profile.permissions.includes('dhiran.create')} />
      {gate ? <View style={s.pad}><GateCard gate={gate} /></View>
        : profile?.access === 'ok' && id && /^\d+$/.test(id) ? <Detail id={id} />
        : <Message text={t('This customer is no longer available.')} />}
    </View>
  );
}

function TopBar({ id, canEdit }: { id?: string; canEdit: boolean }) {
  const t = useT();
  const router = useRouter();
  return (
    <AppBar
      title={t('Customer')} // the name is the first thing in the page, so the bar does not repeat it
      actions={canEdit && id ? <IconButton name="create-outline" label={t('Edit customer')} onPress={() => router.push(`/customer/edit/${id}`)} /> : null}
    />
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

        <View style={s.hero}>
          <View style={s.who}>
            <ProfilePhoto id={customer.id} name={customer.name} hasPhoto={customer.has_photo} stamp={q.dataUpdatedAt} />
            <View style={{ flex: 1, gap: 4 }}>
              <Text style={s.name} numberOfLines={2} maxFontSizeMultiplier={1.3}>{customer.name}</Text>
              {customer.customer_code ? <Text style={s.codeChip} numberOfLines={1}>{`${t('Code')} ${customer.customer_code}`}</Text> : null}
            </View>
          </View>
          {customer.mobile ? (
            <View style={s.contactRow}>
              <Pressable style={({ pressed }) => [s.actionBtn, s.callBtn, pressed && { opacity: 0.8 }]} onPress={() => open(`tel:${tel}`)} accessibilityRole="button" accessibilityLabel={t('Call {mobile}', { mobile: customer.mobile })}>
                <Ionicons name="call" size={20} color={color.onCloth} />
                <Text style={s.callText} numberOfLines={1} maxFontSizeMultiplier={1.3}>{customer.mobile}</Text>
              </Pressable>
              {canWhatsApp ? (
                <Pressable style={({ pressed }) => [s.actionBtn, s.waBtn, pressed && { opacity: 0.8 }]} onPress={() => open(`https://wa.me/91${digits}`)} accessibilityRole="button" accessibilityLabel={t('Open WhatsApp chat with {name}', { name: customer.name })}>
                  <Ionicons name="logo-whatsapp" size={20} color={color.ok} />
                  <Text style={s.waText} numberOfLines={1} maxFontSizeMultiplier={1.3}>WhatsApp</Text>
                </Pressable>
              ) : null}
            </View>
          ) : null}
          <View style={s.heroLine} />
          <Text style={s.label}>{t('Outstanding')}</Text>
          <Text style={s.big} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.7} maxFontSizeMultiplier={1.3} accessibilityLabel={`${t('Outstanding')} ${summary.outstanding_formatted}`}>{summary.outstanding_formatted}</Text>
          <View style={s.stats}>
            <Stat label="Active loans" value={String(summary.active_loans)} />
            <Stat label="Total loans" value={String(summary.total_loans)} />
          </View>
          {statusCounts.some(([key]) => key !== 'active') ? ( // only when there is more to say than the Active tile already says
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
        </View>

        <Card title="Details">
          {customer.address || customer.state_code || customer.notes ? (
            <>
              <Info icon="location-outline" label="Address" value={customer.address} />
              <Info icon="map-outline" label="State code" value={customer.state_code} />
              <Info icon="document-text-outline" label="Notes" value={customer.notes} />
            </>
          ) : <Text style={s.missing}>{t('No address, state code or notes recorded.')}</Text>}
        </Card>

        <Card title="KYC">
          <View style={s.stats}>
            <KycTile label="PAN" on={customer.kyc.has_pan} masked={customer.kyc.pan_masked} />
            <KycTile label="Aadhaar" on={customer.kyc.has_id_number} masked={customer.kyc.aadhaar_masked} />
          </View>
        </Card>

        <View style={s.sectionRow}>
          <Text style={s.sectionTitle} accessibilityRole="header">{t('Loans')}</Text>
          {loans.length ? <Text style={s.soft}>{loans.length}</Text> : null}
        </View>
        {loans.length ? loans.map((l) => <LoanCard key={l.id} loan={l} />) : <Text style={s.empty}>{t('No loans for this customer yet')}</Text>}
      </ScrollView>
    </>
  );
}

/** The private photo (fetched with the signed-in token, shown from memory); initials until it arrives or when there is none. */
function ProfilePhoto({ id, name, hasPhoto, stamp }: { id: number; name: string; hasPhoto: boolean; stamp: number }) {
  const { uri } = useCustomerPhoto(id, hasPhoto, stamp);
  const t = useT();
  return uri ? <Image source={{ uri }} style={s.photo} accessibilityLabel={t('Photo of {name}', { name })} /> : <Avatar name={name} size={64} />;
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

/** One recorded detail: icon, label above, value wrapping under it. Nothing is drawn for an empty value. */
function Info({ icon, label, value }: { icon: keyof typeof Ionicons.glyphMap; label: string; value: string | null }) {
  const t = useT();
  if (!value) return null;
  return (
    <View style={s.info} accessible accessibilityLabel={`${t(label)}: ${value}`}>
      <View style={s.infoIcon}><Ionicons name={icon} size={18} color={color.cloth} /></View>
      <View style={{ flex: 1 }}>
        <Text style={s.label}>{t(label)}</Text>
        <Text style={s.value}>{value}</Text>
      </View>
    </View>
  );
}

/** PAN or Aadhaar as a tile: green with the masked number when on file, amber "Missing" when not. */
function KycTile({ label, on, masked }: { label: string; on: boolean; masked: string | null }) {
  const t = useT();
  return (
    <View style={[s.kyc, { backgroundColor: on ? color.okBg : color.warnBg }]} accessible accessibilityLabel={`${label}: ${on ? `${t('on file')}${masked ? `, ${masked}` : ''}` : t('missing')}`}>
      <Ionicons name={on ? 'shield-checkmark' : 'shield-outline'} size={22} color={on ? color.ok : color.warn} />
      <Text style={[s.kycLabel, { color: on ? color.ok : color.warn }]}>{label}</Text>
      <Text style={[s.kycValue, { color: on ? color.ok : color.warn }]} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.8}>{on ? masked ?? t('On file') : t('Missing')}</Text>
    </View>
  );
}

function Stat({ label, value }: { label: string; value: string }) {
  const t = useT();
  return (
    <View style={s.stat} accessible accessibilityLabel={`${t(label)}: ${value}`}>
      <Text style={s.label} numberOfLines={1}>{t(label)}</Text>
      <Text style={s.amount} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.75} maxFontSizeMultiplier={1.3}>{value}</Text>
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
  scroll: { padding: space.md, gap: space.md },
  card: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md, gap: space.md },
  cardTitle: { color: color.cloth, fontSize: font.small, fontWeight: '600', textTransform: 'uppercase', letterSpacing: 0.5 },
  photo: { width: 64, height: 64, borderRadius: 32 },
  hero: { backgroundColor: color.card, borderRadius: radius.lg, borderWidth: 1, borderColor: color.line, padding: space.md, gap: space.sm },
  heroLine: { height: 1, backgroundColor: color.line, marginVertical: space.xs },
  big: { color: color.cloth, fontSize: 30, lineHeight: 38, fontWeight: '700' },
  who: { flexDirection: 'row', alignItems: 'center', gap: space.md },
  name: { color: color.ink, fontSize: font.title, lineHeight: 26, fontWeight: '600' },
  codeChip: { alignSelf: 'flex-start', color: color.soft, backgroundColor: color.paper, borderWidth: 1, borderColor: color.line, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 2, fontSize: 12, lineHeight: 17, fontWeight: '500', overflow: 'hidden' },
  soft: { color: color.soft, fontSize: font.small },
  contactRow: { flexDirection: 'row', gap: space.sm },
  actionBtn: { minHeight: 48, paddingHorizontal: space.md, borderRadius: radius.md, flexDirection: 'row', gap: space.sm, justifyContent: 'center', alignItems: 'center' },
  callBtn: { flex: 1, backgroundColor: color.cloth },
  callText: { color: color.onCloth, fontSize: font.body, fontWeight: '500', flexShrink: 1 },
  waBtn: { backgroundColor: color.okBg, borderWidth: 1, borderColor: color.ok },
  waText: { color: color.ok, fontSize: font.body, fontWeight: '500', flexShrink: 1 },
  info: { flexDirection: 'row', gap: space.sm, alignItems: 'flex-start' },
  infoIcon: { width: 34, height: 34, borderRadius: 17, backgroundColor: color.paper, borderWidth: 1, borderColor: color.line, alignItems: 'center', justifyContent: 'center' },
  label: { color: color.soft, fontSize: 12, lineHeight: 16 },
  value: { color: color.ink, fontSize: font.body, lineHeight: 21 },
  missing: { color: color.soft, fontSize: font.body, fontStyle: 'italic' },
  kyc: { flex: 1, borderRadius: radius.md, padding: space.sm + 2, gap: 2 },
  kycLabel: { fontSize: 12, lineHeight: 16, fontWeight: '600' },
  kycValue: { fontSize: font.body, lineHeight: 21, fontWeight: '500' },
  pill: { borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4 },
  pillText: { fontSize: 12, fontWeight: '500' },
  pills: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
  stats: { flexDirection: 'row', gap: space.sm },
  stat: { flex: 1, backgroundColor: color.paper, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.sm + 2, gap: 2 },
  amount: { color: color.ink, fontSize: font.title, lineHeight: 26, fontWeight: '600' },
  sectionRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: space.sm },
  sectionTitle: { color: color.ink, fontSize: font.body, fontWeight: '500' },
  empty: { color: color.soft, fontSize: font.body, textAlign: 'center', paddingVertical: space.lg },
  banner: { borderRadius: radius.md, paddingHorizontal: space.md, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm, minHeight: touch },
  bannerCalm: { backgroundColor: color.warnBg }, bannerError: { backgroundColor: color.dangerBg },
  bannerText: { flex: 1, fontSize: font.small, fontWeight: '500', paddingVertical: space.sm },
  bannerBtn: { minHeight: touch, justifyContent: 'center', paddingHorizontal: space.sm },
  link: { color: color.cloth, fontSize: font.small, fontWeight: '600' },
  center: { flex: 1, alignItems: 'center', justifyContent: 'center', padding: space.lg, gap: space.md },
  messageText: { color: color.soft, fontSize: font.body, textAlign: 'center' },
  retryBtn: { minHeight: touch, paddingHorizontal: space.lg, borderRadius: radius.md, backgroundColor: color.cloth, justifyContent: 'center' },
  retryBtnText: { color: color.onCloth, fontSize: font.body, fontWeight: '600' },
  bar: { height: 14, borderRadius: 7, backgroundColor: '#ece7e1' },
});
