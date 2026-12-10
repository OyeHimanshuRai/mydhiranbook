import { Ionicons } from '@expo/vector-icons';
import { useQuery } from '@tanstack/react-query';
import * as Clipboard from 'expo-clipboard';
import { useState } from 'react';
import { Linking, Share, StyleSheet, Text, View } from 'react-native';
import { api } from '../api';
import { IconBtn } from '../BtnContent';
import { t, useT } from '../i18n';
import { color, font, radius, space } from '../theme';
import { Card, day, KV, QueryBody, retryOnce, ui } from './common';
import { Access, Referral } from './types';

// The two things the web offers an account: "Your access" (subscription/status) and "Refer a jeweller" (dhiran/referrals), in the web's words.

type Tone = { fg: string; bg: string };
const OK: Tone = { fg: color.ok, bg: color.okBg };
const WARN: Tone = { fg: color.warn, bg: color.warnBg };
const BAD: Tone = { fg: color.danger, bg: color.dangerBg };
const MUTED: Tone = { fg: color.soft, bg: color.paper };
const STATE_TONE: Record<string, Tone> = { active: OK, ending: WARN, grace: BAD, ended: BAD };
// A referred shop's state as the web words it (a suspended shop was approved once).
const referredBadge = (status: string): [string, Tone] => (status === 'active' || status === 'suspended' ? ['Approved', OK] : status === 'rejected' ? ['Not approved', MUTED] : ['Waiting', WARN]);
const STEPS = ['Share your link with a jeweller.', 'They register and send their shop details.', 'We check and approve it. It then counts here.'];

function Head({ icon, tint, ink, title, about }: { icon: keyof typeof Ionicons.glyphMap; tint: string; ink: string; title: string; about?: string | null }) {
  return (
    <View style={s.head}>
      <View style={[s.icon, { backgroundColor: tint }]}><Ionicons name={icon} size={22} color={ink} /></View>
      <View style={{ flex: 1, gap: 2 }}>
        <Text style={s.title} accessibilityRole="header">{title}</Text>
        {about ? <Text style={ui.hint}>{about}</Text> : null}
      </View>
    </View>
  );
}

function Badge({ text, tone }: { text: string; tone: Tone }) {
  return <Text style={[s.badge, { color: tone.fg, backgroundColor: tone.bg }]}>{text}</Text>;
}

export function AccessCard() {
  const q = useQuery({ queryKey: ['account', 'access'], queryFn: () => api<Access>('/access'), retry: retryOnce });
  useT();
  return (
    <Card>
      <Head icon="shield-checkmark-outline" tint={color.okBg} ink={color.ok} title={t('Your access')} about={q.data?.plan} />
      <QueryBody q={q}>{(a) => <AccessBody a={a} />}</QueryBody>
    </Card>
  );
}

function AccessBody({ a }: { a: Access }) {
  const { email, phone } = a.contact;
  const open = (url: string) => void Linking.openURL(url).catch(() => {});
  return (
    <View style={s.body}>
      {a.state === null ? <Text style={ui.hint}>{t('No access term yet.')}</Text> : (
        <>
          <View style={s.badgeRow}><Badge text={t(a.state_label ?? '')} tone={STATE_TONE[a.state] ?? MUTED} /></View>
          <KV label="Access from" value={day(a.from)} />
          <KV label="Access until" value={day(a.until)} />
          <KV label="Days left" value={a.days_left} />
        </>
      )}
      <View style={s.line} />
      <Text style={ui.hint}>{t('To extend your access, contact us')}</Text>
      {email ? <Text style={s.link} onPress={() => open(`mailto:${email}`)} accessibilityRole="link">{email}</Text> : null}
      {phone ? <Text style={s.link} onPress={() => open(`tel:${phone.replace(/[^+\d]/g, '')}`)} accessibilityRole="link">{phone}</Text> : null}
    </View>
  );
}

export function ReferralCard() {
  const q = useQuery({ queryKey: ['account', 'referral'], queryFn: () => api<Referral>('/referral'), retry: retryOnce });
  useT();
  return (
    <Card>
      <Head icon="gift-outline" tint={color.clothTint} ink={color.cloth} title={t('Refer a jeweller')} about={t('Know another shop that would use MyDhiranBook? Share your link.')} />
      <QueryBody q={q}>{(r) => <ReferralBody r={r} />}</QueryBody>
    </Card>
  );
}

function ReferralBody({ r }: { r: Referral }) {
  const [note, setNote] = useState<string | null>(null);
  const copy = async () => {
    try { await Clipboard.setStringAsync(r.link); setNote(t('Link copied.')); } catch { setNote(t('Could not copy. Use Share instead.')); }
  };
  const share = async () => {
    try { await Share.share({ message: t('Try MyDhiranBook for your pledge loans. Sign up with my link: {link}', { link: r.link }) }); } catch { setNote(t('Could not open sharing.')); }
  };
  return (
    <View style={s.body}>
      <View style={s.linkBox}>
        <Text style={[s.linkText, { flex: 1 }]} selectable accessibilityLabel={t('Your link {link}', { link: r.link })}>{r.link}</Text>
        <IconBtn icon="copy-outline" label={t('Copy link')} onPress={() => void copy()} />
        <IconBtn icon="share-outline" label={t('Share')} onPress={() => void share()} />
      </View>
      {note ? <Text style={ui.hint} accessibilityLiveRegion="polite">{note}</Text> : null}
      <KV label="Your referral code" value={r.code} />
      {STEPS.map((step, i) => (
        <View key={step} style={s.step}>
          <Text style={s.num}>{i + 1}</Text>
          <Text style={[ui.hint, { flex: 1 }]}>{t(step)}</Text>
        </View>
      ))}
      <View style={s.line} />
      <View style={s.listHead}>
        <Text style={s.sub} accessibilityRole="header">{t('Shops you referred')}</Text>
        <Text style={ui.hint}>{t('{n} approved', { n: r.approved })}</Text>
      </View>
      {r.referred.length === 0 ? <Text style={ui.hint}>{t('No shop has come through your link yet.')}</Text> : r.referred.map((x, i) => {
        const [label, tone] = referredBadge(x.status);
        return (
          <View key={`${x.name}-${i}`} style={s.shop}>
            <View style={{ flex: 1 }}>
              <Text style={s.name}>{x.name}</Text>
              {x.date ? <Text style={ui.hint}>{day(x.date)}</Text> : null}
            </View>
            <Badge text={t(label)} tone={tone} />
          </View>
        );
      })}
    </View>
  );
}

const s = StyleSheet.create({
  head: { flexDirection: 'row', alignItems: 'center', gap: space.md },
  icon: { width: 44, height: 44, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center' },
  title: { color: color.ink, fontSize: font.body, fontWeight: '600' },
  body: { gap: space.sm, marginTop: space.md },
  badgeRow: { flexDirection: 'row' },
  badge: { fontSize: font.small, fontWeight: '600', paddingHorizontal: space.sm, paddingVertical: 2, borderRadius: radius.lg, overflow: 'hidden' },
  line: { height: StyleSheet.hairlineWidth, backgroundColor: color.line, marginVertical: space.xs },
  link: { color: color.accent, fontSize: font.body, fontWeight: '600', paddingVertical: space.xs },
  linkBox: { flexDirection: 'row', alignItems: 'center', gap: space.xs, borderWidth: 1, borderColor: color.line, borderRadius: radius.md, backgroundColor: color.paper, paddingLeft: space.md, paddingRight: space.xs, paddingVertical: space.xs },
  linkText: { color: color.accent, fontSize: font.small },
  step: { flexDirection: 'row', gap: space.sm },
  num: { color: color.cloth, fontSize: font.small, fontWeight: '600', width: 16 },
  listHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: space.sm },
  sub: { color: color.ink, fontSize: font.body, fontWeight: '600' },
  shop: { flexDirection: 'row', alignItems: 'center', gap: space.sm },
  name: { color: color.ink, fontSize: font.small },
});
