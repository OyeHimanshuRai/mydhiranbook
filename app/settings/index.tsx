import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useCallback, useRef, useState } from 'react';
import { Alert, RefreshControl, ScrollView, StyleSheet, Switch, Text, TextInput, View } from 'react-native';
import { api, ApiError } from '../../src/api';
import { useAuth } from '../../src/auth';
import { useT } from '../../src/i18n';
import { useOnline } from '../../src/network';
import { Btn, Card, ErrorBox, QueryBody, retryOnce, Screen, ui } from '../../src/more/common';
import { LoanDefaultsCard, ReceiptCard } from '../../src/more/SettingsForms';
import { NotificationSettings, SettingsData } from '../../src/more/types';
import { color, font, space, touch } from '../../src/theme';

export default function Settings() {
  const cache = useQueryClient();
  const { profile } = useAuth();
  const canEdit = !!profile?.permissions.includes('dhiran.settings'); // the server enforces it again on every save
  const q = useQuery({ queryKey: ['settings'], queryFn: () => api<SettingsData>('/settings'), retry: retryOnce });
  const offline = !useOnline();
  const [pulling, setPulling] = useState(false);
  const [rev, setRev] = useState(0); // bumped by a pull-to-refresh: the forms start again from what the server has
  const dirty = useRef({ loan: false, receipt: false });
  const loanDirty = useCallback((d: boolean) => { dirty.current.loan = d; }, []);
  const receiptDirty = useCallback((d: boolean) => { dirty.current.receipt = d; }, []);
  const t = useT();
  // The forms restart only after a refresh that worked, and never over unsaved typing without asking.
  const reload = async () => { setPulling(true); try { const r = await q.refetch(); if (r.isSuccess) setRev((n) => n + 1); } finally { setPulling(false); } };
  const onRefresh = () => {
    if (!dirty.current.loan && !dirty.current.receipt) return void reload();
    Alert.alert(t('Discard changes?'), t('Refreshing replaces what you typed with the saved settings.'), [
      { text: t('Stay'), style: 'cancel' }, { text: t('Refresh'), style: 'destructive', onPress: () => void reload() },
    ]);
  };
  const saved = (d: SettingsData) => cache.setQueryData<SettingsData>(['settings'], (old) => (old ? { ...old, loan: d.loan, receipt: d.receipt } : d));
  return (
    <Screen title="Settings">
      <ScrollView contentContainerStyle={ui.body} keyboardShouldPersistTaps="handled" refreshControl={<RefreshControl refreshing={pulling} onRefresh={onRefresh} tintColor={color.cloth} colors={[color.cloth]} />}>
        <QueryBody q={q}>{(d) => (
          <>
            <Notifications n={d.notifications} onSaved={(n) => { cache.setQueryData<SettingsData>(['settings'], (old) => (old ? { ...old, notifications: n } : old)); void cache.invalidateQueries({ queryKey: ['notices'] }); }} />
            <LoanDefaultsCard key={`loan${rev}`} onDirty={loanDirty} loan={d.loan} canEdit={canEdit} offline={offline} onSaved={saved} />
            <ReceiptCard key={`rcpt${rev}`} onDirty={receiptDirty} receipt={d.receipt} canEdit={canEdit} offline={offline} onSaved={saved} />
          </>
        )}</QueryBody>
      </ScrollView>
    </Screen>
  );
}

/** The one editable block: the daily notice card. Same rules as the website (each window longer than the one before); the server has the last word. */
function Notifications({ n, onSaved }: { n: NotificationSettings; onSaved: (n: NotificationSettings) => void }) {
  const tr = useT();
  const [popup, setPopup] = useState(n.popup);
  const [days, setDays] = useState(n.days.map(String));
  const [forfeit, setForfeit] = useState(String(n.forfeit_days));
  const [on, setOn] = useState(() => new Set(n.toggles.filter((t) => t.on).map((t) => t.key)));
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);

  const m = useMutation({
    retry: 0,
    mutationFn: (body: object) => api<{ notifications: NotificationSettings }>('/settings/notifications', { method: 'PUT', body }),
    onSuccess: (r) => { onSaved(r.notifications); setMsg({ ok: true, text: tr('Notification settings saved.') }); },
    onError: (e) => setMsg({ ok: false, text: e instanceof ApiError ? e.message : tr('Something went wrong. Try again.') }),
  });

  const save = () => {
    setMsg(null);
    const d = days.map((x) => parseInt(x, 10));
    const f = parseInt(forfeit, 10);
    if (d.some((x) => !(x >= 1 && x <= 90)) || !(f >= 1 && f <= 90)) return setMsg({ ok: false, text: tr('Day windows must be between 1 and 90.') });
    if (!(d[0] < d[1] && d[1] < d[2])) return setMsg({ ok: false, text: tr('Each window must be longer than the one before (for example 3, 7, 30).') });
    m.mutate({ popup, days: d, forfeit_days: f, show: n.toggles.filter((t) => on.has(t.key)).map((t) => t.key) });
  };
  const flip = (key: string, v: boolean) => setOn((p) => { const x = new Set(p); if (v) x.add(key); else x.delete(key); return x; });

  return (
    <Card title="Notifications">
      <View style={s.switchRow}>
        <Text style={s.switchLabel}>{tr('Show the daily notice card')}</Text>
        <Switch value={popup} onValueChange={setPopup} trackColor={{ true: color.cloth }} accessibilityLabel={tr('Show the daily notice card')} />
      </View>
      <Text style={ui.label}>{tr('Windows in days (short, medium, long)')}</Text>
      <View style={ui.row}>
        {days.map((v, i) => (
          <TextInput key={i} style={[ui.input, { flex: 1 }]} value={v} onChangeText={(t) => setDays((p) => p.map((x, j) => (j === i ? t.replace(/\D/g, '').slice(0, 2) : x)))}
            keyboardType="number-pad" maxLength={2} accessibilityLabel={tr('Window {n} in days', { n: i + 1 })} />
        ))}
      </View>
      <Text style={ui.label}>{tr('Forfeiture notice (days)')}</Text>
      <TextInput style={ui.input} value={forfeit} onChangeText={(t) => setForfeit(t.replace(/\D/g, '').slice(0, 2))} keyboardType="number-pad" maxLength={2} accessibilityLabel={tr('Forfeiture notice days')} />
      <Text style={ui.label}>{tr('Show these notices')}</Text>
      {n.toggles.map((t) => (
        <View key={t.key} style={s.switchRow}>
          <Text style={s.switchLabel}>{t.label}</Text>
          <Switch value={on.has(t.key)} onValueChange={(v) => flip(t.key, v)} trackColor={{ true: color.cloth }} accessibilityLabel={t.label} />
        </View>
      ))}
      {msg ? (msg.ok ? <Text style={s.ok} accessibilityLiveRegion="polite">{msg.text}</Text> : <ErrorBox text={msg.text} />) : null}
      <Btn label="Save notification settings" onPress={save} busy={m.isPending} />
    </Card>
  );
}

const s = StyleSheet.create({
  switchRow: { minHeight: touch, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.md },
  switchLabel: { color: color.ink, fontSize: font.small, flex: 1 },
  ok: { color: color.ok, fontSize: font.small, fontWeight: '500' },
});
