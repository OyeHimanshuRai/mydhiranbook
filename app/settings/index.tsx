import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { RefreshControl, ScrollView, StyleSheet, Switch, Text, TextInput, View } from 'react-native';
import { api, ApiError } from '../../src/api';
import { Btn, Card, ErrorBox, KV, QueryBody, retryOnce, Screen, ui } from '../../src/more/common';
import { NotificationSettings, SettingsData } from '../../src/more/types';
import { color, font, space, touch } from '../../src/theme';

const yn = (v: unknown) => (v ? 'On' : 'Off');
const text = (v: unknown) => (v === null || v === undefined || v === '' ? '-' : String(v));

export default function Settings() {
  const cache = useQueryClient();
  const q = useQuery({ queryKey: ['settings'], queryFn: () => api<SettingsData>('/settings'), retry: retryOnce });
  const [pulling, setPulling] = useState(false);
  const onRefresh = async () => { setPulling(true); try { await q.refetch(); } finally { setPulling(false); } };
  return (
    <Screen title="Settings">
      <ScrollView contentContainerStyle={ui.body} keyboardShouldPersistTaps="handled" refreshControl={<RefreshControl refreshing={pulling} onRefresh={onRefresh} tintColor={color.cloth} colors={[color.cloth]} />}>
        <QueryBody q={q}>{(d) => (
          <>
            <Notifications n={d.notifications} onSaved={(n) => { cache.setQueryData<SettingsData>(['settings'], (old) => (old ? { ...old, notifications: n } : old)); void cache.invalidateQueries({ queryKey: ['notices'] }); }} />
            <Card title="Loan defaults">
              <Text style={ui.hint}>To change these, open Settings on the website.</Text>
              <KV label="Interest per month" value={`${text(d.loan.interest_rate_monthly)}% (${text(d.loan.interest_type)})`} />
              <KV label="Penalty per month" value={`${text(d.loan.penalty_rate_monthly)}%`} />
              <KV label="Minimum interest months" value={text(d.loan.min_interest_months)} />
              <KV label="Loan to value" value={`${text(d.loan.ltv_ratio)}%`} />
              <KV label="High value from" value={text(d.loan.high_value_threshold_formatted)} />
              <KV label="High value loan to value" value={`${text(d.loan.high_value_ltv_ratio)}%`} />
              <KV label="Smallest loan" value={text(d.loan.min_loan_amount_formatted)} />
              <KV label="Largest loan" value={text(d.loan.max_loan_amount_formatted)} />
              <KV label="Processing fee" value={text(d.loan.processing_fee_formatted)} />
              <KV label="Tenure (months)" value={text(d.loan.tenure_months)} />
              <KV label="Minimum lock (months)" value={text(d.loan.min_lock_months)} />
              <KV label="Grace period (days)" value={text(d.loan.grace_period_days)} />
              <KV label="Forfeiture notice (days)" value={text(d.loan.forfeiture_notice_days)} />
              <KV label="Loan number prefix" value={text(d.loan.loan_number_prefix)} />
              <KV label="Interest paid in advance" value={yn(d.loan.advance_interest_enabled)} />
              <KV label="SMS reminders" value={yn(d.loan.sms_reminders_enabled)} />
            </Card>
            <Card title="Receipts">
              <Text style={ui.hint}>To change these, open Settings on the website.</Text>
              <KV label="Customer photo on receipt" value={yn(d.receipt.customer_photo)} />
              <KV label="Item photos on receipt" value={yn(d.receipt.item_photos)} />
              <KV label="Header text" value={text(d.receipt.header_text)} />
              <KV label="Footer text" value={text(d.receipt.footer_text)} />
              <KV label="Fields hidden" value={d.receipt.hidden_fields} />
            </Card>
          </>
        )}</QueryBody>
      </ScrollView>
    </Screen>
  );
}

/** The one editable block: the daily notice card. Same rules as the website (each window longer than the one before); the server has the last word. */
function Notifications({ n, onSaved }: { n: NotificationSettings; onSaved: (n: NotificationSettings) => void }) {
  const [popup, setPopup] = useState(n.popup);
  const [days, setDays] = useState(n.days.map(String));
  const [forfeit, setForfeit] = useState(String(n.forfeit_days));
  const [on, setOn] = useState(() => new Set(n.toggles.filter((t) => t.on).map((t) => t.key)));
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);

  const m = useMutation({
    retry: 0,
    mutationFn: (body: object) => api<{ notifications: NotificationSettings }>('/settings/notifications', { method: 'PUT', body }),
    onSuccess: (r) => { onSaved(r.notifications); setMsg({ ok: true, text: 'Notification settings saved.' }); },
    onError: (e) => setMsg({ ok: false, text: e instanceof ApiError ? e.message : 'Something went wrong. Try again.' }),
  });

  const save = () => {
    setMsg(null);
    const d = days.map((x) => parseInt(x, 10));
    const f = parseInt(forfeit, 10);
    if (d.some((x) => !(x >= 1 && x <= 90)) || !(f >= 1 && f <= 90)) return setMsg({ ok: false, text: 'Day windows must be between 1 and 90.' });
    if (!(d[0] < d[1] && d[1] < d[2])) return setMsg({ ok: false, text: 'Each window must be longer than the one before (for example 3, 7, 30).' });
    m.mutate({ popup, days: d, forfeit_days: f, show: n.toggles.filter((t) => on.has(t.key)).map((t) => t.key) });
  };
  const flip = (key: string, v: boolean) => setOn((p) => { const x = new Set(p); if (v) x.add(key); else x.delete(key); return x; });

  return (
    <Card title="Notifications">
      <View style={s.switchRow}>
        <Text style={s.switchLabel}>Show the daily notice card</Text>
        <Switch value={popup} onValueChange={setPopup} trackColor={{ true: color.cloth }} accessibilityLabel="Show the daily notice card" />
      </View>
      <Text style={ui.label}>Windows in days (short, medium, long)</Text>
      <View style={ui.row}>
        {days.map((v, i) => (
          <TextInput key={i} style={[ui.input, { flex: 1 }]} value={v} onChangeText={(t) => setDays((p) => p.map((x, j) => (j === i ? t.replace(/\D/g, '').slice(0, 2) : x)))}
            keyboardType="number-pad" maxLength={2} accessibilityLabel={`Window ${i + 1} in days`} />
        ))}
      </View>
      <Text style={ui.label}>Forfeiture notice (days)</Text>
      <TextInput style={ui.input} value={forfeit} onChangeText={(t) => setForfeit(t.replace(/\D/g, '').slice(0, 2))} keyboardType="number-pad" maxLength={2} accessibilityLabel="Forfeiture notice days" />
      <Text style={ui.label}>Show these notices</Text>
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
  ok: { color: color.ok, fontSize: font.small, fontWeight: '600' },
});
