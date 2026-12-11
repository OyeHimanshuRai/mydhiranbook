import { ReactNode, useState } from 'react';
import { Linking, Pressable, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { AppBar, AppBarFilter, AppBarSearch } from './AppBar';
import { Profile } from './api';
import { useAuth } from './auth';
import { useT } from './i18n';
import { useOnline } from './network';
import { color, font, radius, space, touch } from './theme';

export const GATES = {
  pending: { tone: 'warn', title: 'Waiting for approval', text: 'Your shop request is being reviewed. You will be able to use the app once it is approved.' },
  rejected: { tone: 'danger', title: 'Request not approved', text: 'Your shop request was not approved. Open the website to fix the details and send it again.' },
  blocked: { tone: 'danger', title: 'Shop is switched off', text: 'This shop or account is suspended. Contact MyDhiranBook support.' },
  expired: { tone: 'warn', title: 'Access has ended', text: 'Your year of access is over. Ask support to extend it and the app will open again.' },
} as const satisfies Record<Exclude<Profile['access'], 'ok'>, { tone: 'warn' | 'danger'; title: string; text: string }>;

export type GateInfo = {
  tone: 'warn' | 'danger';
  title: string;
  text: string;
  reason?: string | null;
  endedOn?: string | null;
  contactEmail?: string | null;
  contactPhone?: string | null;
};

/** The gate message and server-supplied reason for the signed-in user, or null when access is ok. */
export function useGate(): GateInfo | null {
  const { profile } = useAuth();
  if (!profile || profile.access === 'ok') return null;

  const detail = profile.access_detail;
  const contact = detail ? { contactEmail: detail.contact_email, contactPhone: detail.contact_phone } : {};
  if (detail?.kind === 'account_inactive') {
    return {
      tone: 'danger',
      title: 'Your account is switched off',
      text: 'Your login was switched off, so you cannot open the software. Nothing was deleted. Ask the owner of your shop to switch it back on.',
      ...contact,
    };
  }
  if (detail?.kind === 'shop_suspended') {
    return {
      tone: 'danger',
      title: 'This shop is suspended',
      text: 'This shop was suspended, so nobody of the shop can open the software for now. Nothing was deleted.',
      reason: detail.reason,
      ...contact,
    };
  }
  if (detail?.kind === 'shop_rejected') {
    return { ...GATES.rejected, reason: detail.reason, ...contact };
  }
  if (detail?.kind === 'access_expired') {
    return { ...GATES.expired, endedOn: detail.ended_on, ...contact };
  }
  return { ...GATES[profile.access], ...contact };
}

export function GateCard({ gate }: { gate: GateInfo }) {
  const t = useT();
  const { refresh } = useAuth();
  const [checking, setChecking] = useState(false);

  const recheck = () => {
    setChecking(true);
    refresh().catch(() => {}).finally(() => setChecking(false));
  };

  return (
    <View style={[s.gate, gate.tone === 'danger' ? s.gateDanger : s.gateWarn]} accessibilityRole="alert">
      <Text style={s.gateTitle}>{t(gate.title)}</Text>
      <Text style={s.gateText}>{t(gate.text)}</Text>
      {gate.reason ? (
        <View style={s.gateReason}>
          <Text style={s.gateReasonLabel}>{t('Reason')}</Text>
          <Text style={s.gateReasonText}>{gate.reason}</Text>
        </View>
      ) : null}
      {gate.endedOn ? <Text style={s.gateMeta}>{t('Ended on')}: {gate.endedOn}</Text> : null}
      {(gate.contactPhone || gate.contactEmail) ? (
        <View style={s.gateLinks}>
          {gate.contactPhone ? (
            <Pressable onPress={() => void Linking.openURL(`tel:${gate.contactPhone}`).catch(() => {})} accessibilityRole="link">
              <Text style={s.gateLink}>{gate.contactPhone}</Text>
            </Pressable>
          ) : null}
          {gate.contactEmail ? (
            <Pressable onPress={() => void Linking.openURL(`mailto:${gate.contactEmail}`).catch(() => {})} accessibilityRole="link">
              <Text style={s.gateLink}>{gate.contactEmail}</Text>
            </Pressable>
          ) : null}
        </View>
      ) : null}
      <Pressable onPress={recheck} disabled={checking} style={[s.gateBtn, checking && s.gateBtnDisabled]} accessibilityRole="button">
        <Text style={s.gateBtnText}>{checking ? t('Checking…') : t('Check again')}</Text>
      </Pressable>
    </View>
  );
}

/** Oxblood cloth header shared by every tab; children render under the title (e.g. a search box). */
export function ScreenHeader({ title, sub, search, filter, actions, children }: { title: string; sub?: string; search?: AppBarSearch; filter?: AppBarFilter; actions?: ReactNode; children?: ReactNode }) {
  return <AppBar title={title} sub={sub} search={search} filter={filter} actions={actions}>{children}</AppBar>;
}

/** A tab with a header; shows the gate message instead of its content when access is not ok. */
export function TabScreen({ title, children }: { title: string; children: ReactNode }) {
  const gate = useGate();
  return (
    <View style={s.page}>
      <ScreenHeader title={title} />
      {gate ? <View style={s.pad}><GateCard gate={gate} /></View> : children}
    </View>
  );
}

export function ComingNext({ what }: { what: string }) {
  const t = useT();
  return (
    <View style={s.pad}>
      <View style={s.soon}>
        <Text style={s.soonTitle}>{t('Coming next')}</Text>
        <Text style={s.soonText}>{t('{what} will open here in an upcoming update.', { what })}</Text>
      </View>
    </View>
  );
}

const s = StyleSheet.create({
  page: { flex: 1, backgroundColor: color.paper },
  pad: { padding: space.md },
  header: { backgroundColor: color.cloth, paddingHorizontal: space.lg, paddingBottom: space.md },
  headerRow: { flexDirection: 'row', alignItems: 'baseline', justifyContent: 'space-between', gap: space.md },
  title: { color: color.onCloth, fontSize: font.title, fontWeight: '600', flexShrink: 1 },
  sub: { color: color.onClothSoft, fontSize: font.small },
  gate: { borderRadius: radius.md, padding: space.lg, gap: space.sm },
  gateWarn: { backgroundColor: color.warnBg }, gateDanger: { backgroundColor: color.dangerBg },
  gateTitle: { color: color.ink, fontSize: font.title, fontWeight: '600' },
  gateText: { color: color.soft, fontSize: font.body, lineHeight: 22 },
  gateReason: { backgroundColor: color.card, borderRadius: radius.sm, borderWidth: 1, borderColor: color.line, padding: space.md, gap: space.xs },
  gateReasonLabel: { color: color.ink, fontSize: font.small, fontWeight: '600' },
  gateReasonText: { color: color.ink, fontSize: font.body, lineHeight: 21 },
  gateMeta: { color: color.ink, fontSize: font.small, fontWeight: '600' },
  gateLinks: { flexDirection: 'row', flexWrap: 'wrap', gap: space.md },
  gateLink: { color: color.cloth, fontSize: font.body, fontWeight: '600', textDecorationLine: 'underline' },
  gateBtn: { alignSelf: 'flex-start', minHeight: touch, paddingHorizontal: space.md, justifyContent: 'center', borderRadius: radius.sm, backgroundColor: color.cloth, marginTop: space.xs },
  gateBtnDisabled: { opacity: 0.6 },
  gateBtnText: { color: color.onCloth, fontSize: font.body, fontWeight: '600' },
  soon: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.lg, gap: space.sm },
  soonTitle: { color: color.ink, fontSize: font.body, fontWeight: '600' },
  soonText: { color: color.soft, fontSize: font.body, lineHeight: 22 },
});

/** Under a save button: why it is switched off while the phone has no internet. */
export function OfflineHint() {
  const t = useT();
  return useOnline() ? null : <Text style={{ color: color.soft, fontSize: font.small }} accessibilityLiveRegion="polite">{t('Connect to the internet to save.')}</Text>;
}
