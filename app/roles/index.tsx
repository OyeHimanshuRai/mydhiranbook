import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { RefreshControl, ScrollView, StyleSheet, Switch, Text, View } from 'react-native';
import { api, ApiError } from '../../src/api';
import { useT } from '../../src/i18n';
import { Dropdown } from '../../src/Dropdown';
import { Btn, Card, ErrorBox, QueryBody, retryOnce, Screen, ui } from '../../src/more/common';
import { RoleRow, RolesData } from '../../src/more/staffTypes';
import { color, font, space, touch } from '../../src/theme';

export default function Roles() {
  const q = useQuery({ queryKey: ['roles'], queryFn: () => api<RolesData>('/roles'), retry: retryOnce });
  const [pick, setPick] = useState<number | null>(null);
  const [pulling, setPulling] = useState(false);
  const onRefresh = async () => { setPulling(true); try { await q.refetch(); } finally { setPulling(false); } };
  return (
    <Screen title="Roles">
      <ScrollView contentContainerStyle={ui.body} refreshControl={<RefreshControl refreshing={pulling} onRefresh={onRefresh} tintColor={color.cloth} colors={[color.cloth]} />}>
        <QueryBody q={q}>{(d) => {
          const role = d.roles.find((r) => r.id === pick) ?? d.roles.find((r) => r.editable) ?? d.roles[0];
          return (
            <>
              <Dropdown label="Role" options={d.roles.map((r) => ({ value: String(r.id), label: r.display_name }))} value={role ? String(role.id) : ''} onChange={(v) => setPick(Number(v))} />
              {/* keyed by the saved permissions, so the switches start again from what the server holds after a save or refresh */}
              {role ? <Editor key={`${role.id}:${role.permission_ids.join(',')}`} role={role} data={d} /> : null}
            </>
          );
        }}</QueryBody>
      </ScrollView>
    </Screen>
  );
}

function Editor({ role, data }: { role: RoleRow; data: RolesData }) {
  const t = useT();
  const cache = useQueryClient();
  const [on, setOn] = useState(() => new Set(role.permission_ids));
  const [confirm, setConfirm] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);
  const saved = new Set(role.permission_ids);
  const added = [...on].filter((id) => !saved.has(id)).length;
  const removed = [...saved].filter((id) => !on.has(id)).length;

  const m = useMutation({
    retry: 0,
    mutationFn: () => api(`/roles/${role.id}`, { method: 'PATCH', body: { permissions: [...on] } }),
    onSuccess: () => { setConfirm(false); setMsg({ ok: true, text: t('Permissions saved.') }); void cache.invalidateQueries({ queryKey: ['roles'] }); void cache.invalidateQueries({ queryKey: ['staff'] }); },
    onError: (e) => { setConfirm(false); setMsg({ ok: false, text: e instanceof ApiError ? e.message : t('Something went wrong. Try again.') }); },
  });

  const why = role.is_owner ? 'The owner always has every permission, so the shop can never be left without an administrator.'
    : role.is_mine ? 'You hold this role, so its permissions are locked for you. Ask the owner to change them.'
    : !role.editable ? 'This role holds permissions you do not have, so only someone who holds them can change it.' : null;
  const flip = (id: number, v: boolean) => { setMsg(null); setConfirm(false); setOn((p) => { const x = new Set(p); if (v) x.add(id); else x.delete(id); return x; }); };

  return (
    <>
      {why ? <Text style={ui.hint}>{t(why)}</Text> : null}
      {data.permissions.map((g) => (
        <Card key={g.group} title={g.label}>
          {g.items.map((p) => {
            const locked = !role.editable || (!p.grantable && !on.has(p.id));
            return (
              <View key={p.id} style={s.row}>
                <Text style={s.label}>{t(p.label)}</Text>
                <Switch value={on.has(p.id)} onValueChange={(v) => flip(p.id, v)} disabled={locked} trackColor={{ true: color.cloth }} accessibilityLabel={p.label} />
              </View>
            );
          })}
        </Card>
      ))}
      {msg ? (msg.ok ? <Text style={s.ok} accessibilityLiveRegion="polite">{msg.text}</Text> : <ErrorBox text={msg.text} />) : null}
      {role.editable ? (confirm ? (
        <View style={{ gap: space.sm }}>
          <Text style={ui.hint}>{t('Change {role}? Everyone with this role gets the change at once. {added} added, {removed} removed.', { role: role.display_name, added, removed })}</Text>
          <View style={ui.row}>
            <View style={{ flex: 1 }}><Btn label="Cancel" ghost onPress={() => setConfirm(false)} disabled={m.isPending} /></View>
            <View style={{ flex: 1 }}><Btn label="Yes, save" busy={m.isPending} onPress={() => { setMsg(null); m.mutate(); }} /></View>
          </View>
        </View>
      ) : (
        <Btn label="Save permissions" disabled={added + removed === 0} onPress={() => { setMsg(null); setConfirm(true); }} />
      )) : null}
    </>
  );
}

const s = StyleSheet.create({
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
  row: { minHeight: touch, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.md },
  label: { color: color.ink, fontSize: font.small, flex: 1 },
  ok: { color: color.ok, fontSize: font.small, fontWeight: '500' },
});
