import { Ionicons } from '@expo/vector-icons';
import { useQuery } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useState } from 'react';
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
  const router = useRouter();
  const canEdit = !gate && profile?.access === 'ok' && !!id && /^\d+$/.test(id) && profile.permissions.includes('dhiran.create');
  return (
    <View style={s.page}>
      <AppBar
        title={t('Customer')} // the name is the first thing in the page, so the bar does not repeat it
        actions={canEdit && id ? <IconButton name="create-outline" label={t('Edit customer')} onPress={() => router.push(`/customer/edit/${id}`)} /> : null}
      />
      {gate ? <View style={s.pad}><GateCard gate={gate} /></View>
        : profile?.access === 'ok' && id && /^\d+$/.test(id) ? <Detail id={id} />
        : <Message text={t('This customer is no longer available.')} />}
    </View>
  );
}

function Detail({ id }: { id: string }) {
  const { signOut, profile } = useAuth();
  const t = useT();
  const router = useRouter();
  const canEdit = !!profile?.permissions.includes('dhiran.create'); // the same right the Edit button needs
  const goEdit = () => router.push(`/customer/edit/${id}`); // the edit form has the PAN and Aadhaar fields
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
  const details: [keyof typeof Ionicons.glyphMap, string, string | null][] = [
    ['location-outline', 'Address', customer.address], ['map-outline', 'State code', customer.state_code], ['document-text-outline', 'Notes', customer.notes],
  ];
  const recorded = details.filter(([, , v]) => !!v);

  return (
    <ScrollView
      contentContainerStyle={s.scroll}
      refreshControl={<RefreshControl refreshing={pulling} onRefresh={onRefresh} tintColor={color.onCloth} colors={[color.cloth]} progressBackgroundColor={color.card} />}
    >
      {/* The header continues the maroon top bar: who this is, and the two ways to reach them. */}
      <View style={s.header}>
        <View style={s.who}>
          <ProfilePhoto id={customer.id} name={customer.name} hasPhoto={customer.has_photo} stamp={q.dataUpdatedAt} />
          <View style={{ flex: 1, gap: 6 }}>
            <Text style={s.name} numberOfLines={2} maxFontSizeMultiplier={1.3}>{customer.name}</Text>
            {customer.customer_code ? <Text style={s.codeChip} numberOfLines={1}>{`${t('Code')} ${customer.customer_code}`}</Text> : null}
          </View>
        </View>
      </View>

      <View style={s.body}>
        {q.isError ? (
          <View style={[s.banner, offline ? s.bannerCalm : s.bannerError]} accessibilityRole="alert">
            <Text style={[s.bannerText, { color: offline ? color.warn : color.danger }]}>
              {offline ? t('You are offline. Showing the last loaded details.') : err?.message ?? t('Something went wrong. Try again.')}
            </Text>
            {offline ? null : <Pressable onPress={() => void q.refetch()} style={s.bannerBtn} accessibilityRole="button" accessibilityLabel={t('Retry')}><Text style={s.link}>{t('Retry')}</Text></Pressable>}
          </View>
        ) : null}

        {/* One card overlapping the header: the money first, then how many loans. */}
        <View style={s.float}>
          <View style={s.money} accessible accessibilityLabel={`${t('Outstanding')} ${summary.outstanding_formatted}`}>
            <Text style={s.label}>{t('Outstanding')}</Text>
            <Text style={s.big} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.6} maxFontSizeMultiplier={1.3}>{summary.outstanding_formatted}</Text>
          </View>
          <View style={s.counts}>
            <View style={s.count} accessible accessibilityLabel={`${t('Active loans')}: ${summary.active_loans}`}>
              <Text style={s.countValue}>{summary.active_loans}</Text>
              <Text style={s.label} numberOfLines={2}>{t('Active loans')}</Text>
            </View>
            <View style={s.countSep} />
            <View style={s.count} accessible accessibilityLabel={`${t('Total loans')}: ${summary.total_loans}`}>
              <Text style={s.countValue}>{summary.total_loans}</Text>
              <Text style={s.label} numberOfLines={2}>{t('Total loans')}</Text>
            </View>
          </View>
          {statusCounts.some(([key]) => key !== 'active') ? (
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

        <Text style={s.section} accessibilityRole="header">{t('Details')}</Text>
        <View style={s.list}>
          {customer.mobile ? (
            <View style={s.row}>
              <Ionicons name="phone-portrait-outline" size={20} color={color.soft} style={s.rowIcon} />
              <View style={{ flex: 1 }} accessible accessibilityLabel={`${t('Mobile')}: ${customer.mobile}`}>
                <Text style={s.label}>{t('Mobile')}</Text>
                <Text style={s.value} numberOfLines={1}>{customer.mobile}</Text>
              </View>
              <Pressable style={({ pressed }) => [s.round, s.roundCall, pressed && { opacity: 0.8 }]} onPress={() => open(`tel:${tel}`)} accessibilityRole="button" accessibilityLabel={t('Call {mobile}', { mobile: customer.mobile })}>
                <Ionicons name="call" size={18} color={color.onCloth} />
              </Pressable>
              {canWhatsApp ? (
                <Pressable style={({ pressed }) => [s.round, s.roundWa, pressed && { opacity: 0.8 }]} onPress={() => open(`https://wa.me/91${digits}`)} accessibilityRole="button" accessibilityLabel={t('Open WhatsApp chat with {name}', { name: customer.name })}>
                  <Ionicons name="logo-whatsapp" size={20} color={color.onCloth} />
                </Pressable>
              ) : null}
            </View>
          ) : null}
          {recorded.length || customer.mobile ? recorded.map(([icon, label, value], i) => (
            <View key={label} style={[s.row, (i > 0 || !!customer.mobile) && s.rowSep]} accessible accessibilityLabel={`${t(label)}: ${value}`}>
              <Ionicons name={icon} size={20} color={color.soft} style={s.rowIcon} />
              <View style={{ flex: 1 }}>
                <Text style={s.label}>{t(label)}</Text>
                <Text style={s.value}>{value}</Text>
              </View>
            </View>
          )) : <Text style={s.missing}>{t('No address, state code or notes recorded.')}</Text>}
        </View>

        <Text style={s.section} accessibilityRole="header">KYC</Text>
        <View style={s.list}>
          <KycRow label="PAN" on={customer.kyc.has_pan} masked={customer.kyc.pan_masked} onAdd={canEdit ? goEdit : undefined} />
          <View style={s.rowSepLine} />
          <KycRow label="Aadhaar" on={customer.kyc.has_id_number} masked={customer.kyc.aadhaar_masked} onAdd={canEdit ? goEdit : undefined} />
        </View>

        <View style={s.sectionRow}>
          <Text style={s.section} accessibilityRole="header">{t('Loans')}</Text>
          {loans.length ? <Text style={s.soft}>{loans.length}</Text> : null}
        </View>
        {loans.length ? loans.map((l) => <LoanCard key={l.id} loan={l} />) : <Text style={s.empty}>{t('No loans for this customer yet')}</Text>}
      </View>
    </ScrollView>
  );
}

/** The private photo (fetched with the signed-in token, shown from memory); initials until it arrives or when there is none. */
function ProfilePhoto({ id, name, hasPhoto, stamp }: { id: number; name: string; hasPhoto: boolean; stamp: number }) {
  const { uri } = useCustomerPhoto(id, hasPhoto, stamp);
  const t = useT();
  return (
    <View style={s.ring}>
      {uri ? <Image source={{ uri }} style={s.photo} accessibilityLabel={t('Photo of {name}', { name })} /> : <Avatar name={name} size={76} />}
    </View>
  );
}

/** PAN or Aadhaar as one list row: the masked number when on file, a status pill on the right. */
function KycRow({ label, on, masked, onAdd }: { label: string; on: boolean; masked: string | null; onAdd?: () => void }) {
  const t = useT();
  return (
    <View style={s.row} accessible={!onAdd} accessibilityLabel={`${label}: ${on ? `${t('on file')}${masked ? `, ${masked}` : ''}` : t('missing')}`}>
      <Ionicons name={on ? 'shield-checkmark' : 'shield-outline'} size={20} color={on ? color.ok : color.warn} style={s.rowIcon} />
      <View style={{ flex: 1 }}>
        <Text style={s.label}>{label}</Text>
        {on && masked ? <Text style={s.value}>{masked}</Text> : <Text style={s.missingTxt}>{t('Missing')}</Text>}
      </View>
      {on ? (
        <View style={[s.pill, { backgroundColor: color.okBg }]}><Text style={[s.pillText, { color: color.ok }]}>{t('On file')}</Text></View>
      ) : onAdd ? (
        <Pressable style={({ pressed }) => [s.addBtn, pressed && { opacity: 0.8 }]} onPress={onAdd} accessibilityRole="button" accessibilityLabel={`${t('Add')} ${label}`}>
          <Ionicons name="add" size={18} color={color.cloth} />
          <Text style={s.addText}>{t('Add')}</Text>
        </Pressable>
      ) : null}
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
    <View accessibilityLabel={t('Loading customer')}>
      <View style={[s.header, { height: 170 }]} />
      <View style={s.body}>
        {[0, 1].map((i) => (
          <View key={i} style={s.float}>
            <View style={[s.bar, { width: '40%' }]} />
            <View style={[s.bar, { width: '70%' }]} />
          </View>
        ))}
      </View>
    </View>
  );
}

const s = StyleSheet.create({
  page: { flex: 1, backgroundColor: color.paper },
  pad: { padding: space.md },
  scroll: { paddingBottom: space.xl },
  header: { backgroundColor: color.cloth, paddingHorizontal: space.md, paddingTop: space.xs, paddingBottom: 60, gap: space.md },
  who: { flexDirection: 'row', alignItems: 'center', gap: space.md },
  ring: { width: 84, height: 84, borderRadius: 42, borderWidth: 3, borderColor: 'rgba(255,255,255,0.85)', backgroundColor: color.card, alignItems: 'center', justifyContent: 'center', overflow: 'hidden' }, // white behind the initial: the avatar's own tint is invisible on the maroon header
  photo: { width: 78, height: 78, borderRadius: 39 },
  name: { color: color.onCloth, fontSize: font.title + 2, lineHeight: 28, fontWeight: '600' },
  codeChip: { alignSelf: 'flex-start', color: color.onCloth, backgroundColor: 'rgba(255,255,255,0.18)', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 2, fontSize: 12, lineHeight: 17, fontWeight: '500', overflow: 'hidden' },
  round: { width: 40, height: 40, borderRadius: 20, alignItems: 'center', justifyContent: 'center' },
  roundCall: { backgroundColor: color.cloth },
  roundWa: { backgroundColor: color.ok },
  body: { paddingHorizontal: space.md, gap: space.sm, marginTop: -44 },
  float: { backgroundColor: color.card, borderRadius: radius.lg, borderWidth: 1, borderColor: color.line, padding: space.md, gap: space.md },
  money: { gap: 2 },
  big: { color: color.cloth, fontSize: 30, lineHeight: 38, fontWeight: '700' },
  counts: { flexDirection: 'row', alignItems: 'center', backgroundColor: color.paper, borderRadius: radius.md },
  count: { flex: 1, paddingVertical: space.sm, paddingHorizontal: space.md, gap: 2 },
  countSep: { width: 1, alignSelf: 'stretch', marginVertical: space.sm, backgroundColor: color.line },
  countValue: { color: color.ink, fontSize: font.title, lineHeight: 26, fontWeight: '600' },
  section: { color: color.soft, fontSize: 12, lineHeight: 16, fontWeight: '600', textTransform: 'uppercase', letterSpacing: 0.6, marginTop: space.md, marginLeft: 4 },
  sectionRow: { flexDirection: 'row', alignItems: 'flex-end', justifyContent: 'space-between' },
  list: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, paddingHorizontal: space.md },
  row: { minHeight: touch + 8, flexDirection: 'row', alignItems: 'center', gap: space.sm, paddingVertical: space.sm },
  rowSep: { borderTopWidth: 1, borderTopColor: color.line },
  rowSepLine: { height: 1, backgroundColor: color.line },
  rowIcon: { width: 24, textAlign: 'center' },
  label: { color: color.soft, fontSize: 12, lineHeight: 16 },
  value: { color: color.ink, fontSize: font.body, lineHeight: 21 },
  missing: { color: color.soft, fontSize: font.body, fontStyle: 'italic', paddingVertical: space.md },
  missingTxt: { color: color.warn, fontSize: font.body, lineHeight: 21, fontWeight: '500' },
  addBtn: { minHeight: 40, flexDirection: 'row', alignItems: 'center', gap: 4, borderRadius: 999, borderWidth: 1, borderColor: color.cloth, paddingHorizontal: space.md },
  addText: { color: color.cloth, fontSize: font.small, fontWeight: '600' },
  soft: { color: color.soft, fontSize: font.small },
  pill: { borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4 },
  pillText: { fontSize: 12, fontWeight: '500' },
  pills: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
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
