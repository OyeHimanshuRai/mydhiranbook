import { ReactNode } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Profile } from './api';
import { useAuth } from './auth';
import { useT } from './i18n';
import { color, font, radius, space } from './theme';

export const GATES = {
  pending: { tone: 'warn', title: 'Waiting for approval', text: 'Your shop request is being reviewed. You will be able to use the app once it is approved.' },
  rejected: { tone: 'danger', title: 'Request not approved', text: 'Your shop request was not approved. Open the website to fix the details and send it again.' },
  blocked: { tone: 'danger', title: 'Shop is switched off', text: 'This shop or account is suspended. Contact MyDhiranBook support.' },
  expired: { tone: 'warn', title: 'Access has ended', text: 'Your year of access is over. Ask support to extend it and the app will open again.' },
} as const satisfies Record<Exclude<Profile['access'], 'ok'>, { tone: 'warn' | 'danger'; title: string; text: string }>;

/** The gate message for the signed-in user, or null when access is ok. */
export function useGate() {
  const { profile } = useAuth();
  return profile && profile.access !== 'ok' ? GATES[profile.access] : null;
}

export function GateCard({ gate }: { gate: (typeof GATES)[keyof typeof GATES] }) {
  const t = useT();
  return (
    <View style={[s.gate, gate.tone === 'danger' ? s.gateDanger : s.gateWarn]} accessibilityRole="alert">
      <Text style={s.gateTitle}>{t(gate.title)}</Text>
      <Text style={s.gateText}>{t(gate.text)}</Text>
    </View>
  );
}

/** Oxblood cloth header shared by every tab; children render under the title (e.g. a search box). */
export function ScreenHeader({ title, sub, children }: { title: string; sub?: string; children?: ReactNode }) {
  const insets = useSafeAreaInsets();
  return (
    <View style={[s.header, { paddingTop: insets.top + space.md }]}>
      <View style={s.headerRow}>
        <Text style={s.title} accessibilityRole="header">{title}</Text>
        {sub ? <Text style={s.sub}>{sub}</Text> : null}
      </View>
      {children}
    </View>
  );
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
  title: { color: color.onCloth, fontSize: font.title, fontWeight: '700', flexShrink: 1 },
  sub: { color: color.onClothSoft, fontSize: font.small },
  gate: { borderRadius: radius.md, padding: space.lg, gap: space.sm },
  gateWarn: { backgroundColor: color.warnBg }, gateDanger: { backgroundColor: color.dangerBg },
  gateTitle: { color: color.ink, fontSize: font.title, fontWeight: '700' },
  gateText: { color: color.soft, fontSize: font.body, lineHeight: 22 },
  soon: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.lg, gap: space.sm },
  soonTitle: { color: color.ink, fontSize: font.body, fontWeight: '700' },
  soonText: { color: color.soft, fontSize: font.body, lineHeight: 22 },
});
