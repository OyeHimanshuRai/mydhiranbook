import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import * as Clipboard from 'expo-clipboard';
import { useState } from 'react';
import { Share, StyleSheet, Text, View } from 'react-native';
import { api, ApiError } from '../api';
import { useAuth } from '../auth';
import { IconBtn } from '../BtnContent';
import { t, useT } from '../i18n';
import { color, font, radius, space } from '../theme';
import { Btn, Card, day, ErrorBox, KV, QueryBody, retryOnce, ui } from './common';
import { Access, DeviceSession, Referral } from './types';

export function ReferralCard() {
  const q = useQuery({ queryKey: ['account', 'referral'], queryFn: () => api<Referral>('/referral'), retry: retryOnce });
  return (
    <Card title="Refer a jeweller">
      <QueryBody q={q}>{(r) => <ReferralBody r={r} />}</QueryBody>
    </Card>
  );
}

function ReferralBody({ r }: { r: Referral }) {
  useT();
  const [note, setNote] = useState<string | null>(null);
  const copy = async () => {
    try { await Clipboard.setStringAsync(r.link); setNote(t('Link copied.')); } catch { setNote(t('Could not copy. Use Share instead.')); }
  };
  const share = async () => {
    try { await Share.share({ message: t('Try MyDhiranBook for your pledge loans. Sign up with my link: {link}', { link: r.link }) }); } catch { setNote(t('Could not open sharing.')); }
  };
  return (
    <View style={{ gap: space.sm }}>
      <KV label="Your code" value={r.code} />
      <Text style={s.link} selectable accessibilityLabel={t('Your link {link}', { link: r.link })}>{r.link}</Text>
      <View style={[ui.row, { justifyContent: 'center' }]}>
        <IconBtn icon="copy-outline" label={t('Copy link')} onPress={() => void copy()} />
        <IconBtn icon="share-outline" label={t('Share')} onPress={() => void share()} />
      </View>
      {note ? <Text style={ui.hint} accessibilityLiveRegion="polite">{note}</Text> : null}
      <KV label="Shops approved" value={r.approved} />
      {r.referred.map((x, i) => <KV key={`${x.name}-${i}`} label={x.name} value={`${x.status}${x.date ? `, ${day(x.date)}` : ''}`} />)}
    </View>
  );
}

export function AccessCard() {
  const q = useQuery({ queryKey: ['account', 'access'], queryFn: () => api<Access>('/access'), retry: retryOnce });
  useT();
  return (
    <Card title="Your access">
      <QueryBody q={q}>{(a) => (
        a.state === null ? <Text style={ui.hint}>{t('No access term yet.')}</Text> : (
          <View style={{ gap: space.sm }}>
            <KV label="Plan" value={a.plan} />
            <KV label="Status" value={a.state_label} />
            <KV label="Access from" value={day(a.from)} />
            <KV label="Access until" value={day(a.until)} />
            <KV label="Days left" value={a.days_left} />
            <Text style={ui.hint}>{t('To extend your access, contact us')}{a.contact.email || a.contact.phone ? `: ${[a.contact.email, a.contact.phone].filter(Boolean).join(` ${t('or')} `)}` : '.'}</Text>
          </View>
        )
      )}</QueryBody>
    </Card>
  );
}

export function DevicesCard() {
  const { signOut } = useAuth();
  useT();
  const cache = useQueryClient();
  const q = useQuery({ queryKey: ['account', 'sessions'], queryFn: () => api<{ sessions: DeviceSession[] }>('/sessions'), retry: retryOnce });
  const [confirm, setConfirm] = useState<number | null>(null);
  const [err, setErr] = useState<string | null>(null);

  const m = useMutation({
    retry: 0,
    mutationFn: (id: number) => api<{ revoked: boolean; current: boolean }>(`/sessions/${id}`, { method: 'DELETE' }),
    onSuccess: async (res) => {
      setConfirm(null);
      if (res.current) { await signOut(); return; } // this phone's own session just ended
      void cache.invalidateQueries({ queryKey: ['account', 'sessions'] });
    },
    onError: (e) => {
      const ae = e instanceof ApiError ? e : null;
      if (ae?.code === 'not_found') { setConfirm(null); void cache.invalidateQueries({ queryKey: ['account', 'sessions'] }); return; } // already signed out elsewhere
      setErr(ae?.message ?? t('Something went wrong. Try again.'));
    },
  });

  return (
    <Card title="Signed-in devices">
      <QueryBody q={q}>{(d) => (
        <View style={{ gap: space.sm }}>
          {err ? <ErrorBox text={err} /> : null}
          {d.sessions.map((x) => (
            <View key={x.id} style={s.device} accessible={false}>
              <Text style={s.deviceName}>{x.device_name ?? `${x.platform} ${t('phone')}`}{x.current ? `  (${t('this device')})` : ''}</Text>
              <Text style={ui.hint}>{x.platform === 'ios' ? 'iPhone' : 'Android'}{x.app_version ? `, ${t('app')} ${x.app_version}` : ''}{x.last_seen_at ? `, ${t('last used')} ${day(x.last_seen_at)}` : ''}</Text>
              {confirm === x.id ? (
                <View style={{ gap: space.sm }}>
                  <Text style={ui.hint}>{x.current ? t('You will be signed out of this phone.') : t('That device will be signed out at once.')}</Text>
                  <View style={ui.row}>
                    <View style={{ flex: 1 }}><Btn label="Cancel" ghost onPress={() => setConfirm(null)} disabled={m.isPending} /></View>
                    <View style={{ flex: 1 }}><Btn label="Sign out" busy={m.isPending} onPress={() => { setErr(null); m.mutate(x.id); }} /></View>
                  </View>
                </View>
              ) : (
                <Btn label="Sign out this device" ghost onPress={() => { setErr(null); setConfirm(x.id); }} />
              )}
            </View>
          ))}
          {d.sessions.length === 0 ? <Text style={ui.hint}>{t('No devices.')}</Text> : null}
        </View>
      )}</QueryBody>
    </Card>
  );
}

const s = StyleSheet.create({
  link: { color: color.accent, fontSize: font.small },
  device: { borderTopWidth: 1, borderTopColor: color.line, paddingTop: space.sm, gap: space.xs },
  deviceName: { color: color.ink, fontSize: font.body, fontWeight: '600', borderRadius: radius.sm },
});
