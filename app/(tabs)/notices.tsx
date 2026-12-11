import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useRef, useState } from 'react';
import { RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { api, ApiError, cachedNote, isNetworkError } from '../../src/api';
import { useAuth } from '../../src/auth';
import { IconBtn } from '../../src/BtnContent';
import { useT } from '../../src/i18n';
import { fetchNotices, NOTICES_KEY, NoticeGroups, useOpenNotice } from '../../src/NoticeRow';
import { color, font, radius, space, touch, readable } from '../../src/theme';
import { ScreenHeader, TabScreen } from '../../src/ui';

export default function Notices() {
  const { profile } = useAuth();
  const t = useT();
  // Gate message replaces the content (and no request is made) unless access is ok.
  return profile?.access === 'ok' ? <NoticeList /> : <TabScreen title={t('Notices')}>{null}</TabScreen>;
}

function NoticeList() {
  const { signOut } = useAuth();
  const t = useT();
  const cache = useQueryClient();
  const [pulling, setPulling] = useState(false);
  const q = useQuery({ queryKey: NOTICES_KEY, queryFn: fetchNotices });

  const err = q.error instanceof ApiError ? q.error : null;
  const offline = isNetworkError(err);
  const noNet = err?.code === 'no_network' || err?.code === 'offline'; // a retry only helps once the phone is back online
  useEffect(() => {
    if (err && (err.status === 401 || err.code === 'session_revoked')) void signOut();
  }, [err, signOut]);

  // Today's card counts as seen once the list has rendered: fire once per mount, ignore failures.
  const markSeen = useMutation({
    mutationFn: () => api<{ seen: boolean }>('/notices/seen', { method: 'POST' }),
    onSuccess: () => void cache.invalidateQueries({ queryKey: NOTICES_KEY }),
    onError: () => {},
  });
  const fired = useRef(false);
  const unseen = q.data?.unseen === true;
  useEffect(() => {
    if (unseen && !fired.current) { fired.current = true; markSeen.mutate(); }
  }, [unseen, markSeen]);

  const open = useOpenNotice();
  const onRefresh = async () => { setPulling(true); try { await q.refetch(); } finally { setPulling(false); } };

  const data = q.data;
  const sub = data ? `${dateLabel()} · ${data.total} ${data.total === 1 ? t('notice') : t('notices')}` : dateLabel();

  let body;
  if (q.isPending) body = <Skeleton />;
  else if (!data) body = <ErrorState message={err?.message ?? t('Something went wrong. Try again.')} onRetry={() => void q.refetch()} />;
  else body = (
    // At most a dozen rows exist, so no virtual list.
    <ScrollView contentContainerStyle={s.list} refreshControl={<RefreshControl refreshing={pulling} onRefresh={onRefresh} tintColor={color.cloth} colors={[color.cloth]} />}>
      <NoticeGroups lines={data.lines} onPress={open} />
      {data.total === 0 ? (
        <View style={s.clear}>
          <Text style={s.clearTitle}>{t('All clear today')}</Text>
          <Text style={s.clearText}>{t('Nothing needs your attention right now.')}</Text>
        </View>
      ) : null}
    </ScrollView>
  );

  return (
    <View style={s.page}>
      <ScreenHeader title={t('Notices')} sub={sub} />
      {unseen ? <View style={s.badgeRow}><Text style={s.badge}>{t('New today')}</Text></View> : null}
      {q.isError && data ? (
        <View style={[s.banner, offline ? s.bannerCalm : s.bannerError]} accessibilityRole="alert">
          <Text style={[s.bannerText, { color: offline ? color.warn : color.danger }]}>
            {cachedNote(err, t('You are offline. Showing the last loaded notices.'), t('Showing the last loaded notices.'), q.dataUpdatedAt)}
          </Text>
          {noNet ? null : <IconBtn icon="refresh" label={t('Retry')} plain onPress={() => void q.refetch()} />}
        </View>
      ) : null}
      {body}
    </View>
  );
}

const dateLabel = () => new Date().toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });

function Skeleton() {
  const t = useT();
  return (
    <View style={s.list} accessibilityLabel={t('Loading notices')}>
      {[0, 1, 2, 3].map((i) => (
        <View key={i} style={s.skelCard}>
          <View style={[s.skelBar, { width: '70%' }]} />
          <View style={[s.skelBar, { width: '45%', marginTop: space.sm }]} />
        </View>
      ))}
    </View>
  );
}

function ErrorState({ message, onRetry }: { message: string; onRetry: () => void }) {
  const t = useT();
  return (
    <View style={s.center}>
      <Text style={s.errorText} accessibilityRole="alert">{message}</Text>
      <IconBtn icon="refresh" label={t('Retry')} onPress={onRetry} />
    </View>
  );
}

const s = StyleSheet.create({
  page: { flex: 1, backgroundColor: color.paper },
  list: { ...readable, padding: space.md, gap: space.md },
  badgeRow: { paddingHorizontal: space.md, paddingTop: space.sm, alignItems: 'flex-start' },
  badge: { backgroundColor: color.cloth, color: color.onCloth, fontSize: font.small, fontWeight: '600', paddingHorizontal: space.md, paddingVertical: space.xs, borderRadius: radius.lg, overflow: 'hidden' },
  clear: { backgroundColor: color.okBg, borderRadius: radius.md, padding: space.lg, gap: space.sm, alignItems: 'center' },
  clearTitle: { color: color.ok, fontSize: font.title, fontWeight: '600' },
  clearText: { color: color.soft, fontSize: font.body, textAlign: 'center' },
  banner: { marginHorizontal: space.md, marginTop: space.sm, borderRadius: radius.md, paddingHorizontal: space.md, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm, minHeight: touch },
  bannerCalm: { backgroundColor: color.warnBg }, bannerError: { backgroundColor: color.dangerBg },
  bannerText: { flex: 1, fontSize: font.small, fontWeight: '500', paddingVertical: space.sm },
  skelCard: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md },
  skelBar: { height: 14, borderRadius: 7, backgroundColor: '#ece7e1' },
  center: { flex: 1, alignItems: 'center', justifyContent: 'center', padding: space.lg, gap: space.md },
  errorText: { color: color.danger, fontSize: font.body, textAlign: 'center' },
});
