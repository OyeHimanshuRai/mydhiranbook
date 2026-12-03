import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { api, ApiError } from '../../src/api';
import { IconBtn } from '../../src/BtnContent';
import { useT } from '../../src/i18n';
import { Btn, Card, day, ErrorBox, QueryBody, retryOnce, Screen, ui } from '../../src/more/common';
import { StaffList, StaffRow } from '../../src/more/staffTypes';
import { color, font, radius, space } from '../../src/theme';

export default function Staff() {
  const router = useRouter();
  const cache = useQueryClient();
  const t = useT();
  const q = useQuery({ queryKey: ['staff'], queryFn: () => api<StaffList>('/staff'), retry: retryOnce });
  const [pulling, setPulling] = useState(false);
  const [search, setSearch] = useState('');
  const needle = search.trim().toLowerCase();
  const onRefresh = async () => { setPulling(true); try { await q.refetch(); } finally { setPulling(false); } };
  const changed = () => { void cache.invalidateQueries({ queryKey: ['staff'] }); };
  return (
    <Screen title="Staff" search={{ value: search, onChange: setSearch, placeholder: t('Search by name') }}>
      <ScrollView contentContainerStyle={ui.body} refreshControl={<RefreshControl refreshing={pulling} onRefresh={onRefresh} tintColor={color.cloth} colors={[color.cloth]} />}>
        <QueryBody q={q}>{(d) => (
          <>
            <Card title="Staff accounts">
              <Text style={ui.hint}>{d.limit === null ? t('{n} in use. No limit on your plan.', { n: d.count }) : t('{n} of {max} in use.', { n: d.count, max: d.limit })}</Text>
              {d.can_manage ? (d.can_add
                ? <Btn label="Add staff" onPress={() => router.push('/staff/new')} />
                : <Text style={ui.hint}>{t('You are at your staff limit. Remove a person you no longer need to add another.')}</Text>) : null}
            </Card>
            {d.staff.filter((p) => !needle || (p.name ?? '').toLowerCase().includes(needle)).map((p) => <Person key={p.id} p={p} onChanged={changed} onEdit={() => router.push(`/staff/${p.id}`)} />)}
          </>
        )}</QueryBody>
      </ScrollView>
    </Screen>
  );
}

/** One person. Removing and recovering are two steps: the button, then a confirm line naming the person and what happens. */
function Person({ p, onChanged, onEdit }: { p: StaffRow; onChanged: () => void; onEdit: () => void }) {
  const t = useT();
  const [confirm, setConfirm] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const m = useMutation({
    retry: 0,
    mutationFn: () => (p.removed ? api(`/staff/${p.id}/reactivate`, { method: 'PATCH' }) : api(`/staff/${p.id}`, { method: 'DELETE' })),
    onSuccess: () => { setConfirm(false); onChanged(); },
    onError: (e) => {
      const ae = e instanceof ApiError ? e : null;
      if (ae?.code === 'not_found') { setConfirm(false); onChanged(); return; } // already gone
      setErr(ae?.message ?? t('Something went wrong. Try again.'));
    },
  });
  const seen = p.last_seen_at ? `${t('last used')} ${day(p.last_seen_at)}` : t('has not used the phone app yet');
  return (
    <View style={s.card}>
      <Text style={s.name}>{p.name ?? '-'}{p.is_self ? `  (${t('You')})` : ''}</Text>
      <Text style={ui.hint}>{[p.role?.display_name, p.mobile_masked, p.email_masked].filter(Boolean).join(' · ')}</Text>
      <Text style={[ui.hint, p.removed && { color: color.danger }]}>{p.removed ? `${t('Removed')} ${day(p.removed_on)}` : seen}</Text>
      {err ? <ErrorBox text={err} /> : null}
      {p.can_manage ? (confirm ? (
        <View style={{ gap: space.sm }}>
          <Text style={ui.hint}>{p.removed ? t('{name} will be able to sign in again and counts toward your staff limit.', { name: p.name ?? '' }) : t('{name} is signed out of every phone at once and cannot sign in until you recover them.', { name: p.name ?? '' })}</Text>
          <View style={ui.row}>
            <View style={{ flex: 1 }}><Btn label="Cancel" ghost onPress={() => setConfirm(false)} disabled={m.isPending} /></View>
            <View style={{ flex: 1 }}><Btn label={p.removed ? 'Yes, recover' : 'Yes, remove'} busy={m.isPending} onPress={() => { setErr(null); m.mutate(); }} /></View>
          </View>
        </View>
      ) : (
        <View style={[ui.row, { justifyContent: 'flex-end' }]}>
          {p.removed ? null : <IconBtn icon="create-outline" label={`${t('Edit')} ${p.name ?? ''}`} onPress={onEdit} />}
          <IconBtn icon={p.removed ? 'arrow-undo-outline' : 'trash-outline'} label={`${t(p.removed ? 'Recover' : 'Remove')} ${p.name ?? ''}`} onPress={() => { setErr(null); setConfirm(true); }} />
        </View>
      )) : null}
    </View>
  );
}

const s = StyleSheet.create({
  card: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md, gap: space.sm },
  name: { color: color.ink, fontSize: font.body, fontWeight: '600' },
});
