import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useCallback, useEffect, useRef, useState } from 'react';
import { FlatList, Pressable, RefreshControl, StyleSheet, Text, View } from 'react-native';
import { api, ApiError } from '../../src/api';
import { useAuth } from '../../src/auth';
import { useT } from '../../src/i18n';
import { fetchNotices, NOTICES_KEY, NoticeRow } from '../../src/NoticeRow';
import { color, font, radius, space, touch } from '../../src/theme';
import { NoticeLine } from '../../src/types/notice';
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
  const router = useRouter();
  const cache = useQueryClient();
  const [pulling, setPulling] = useState(false);
  const q = useQuery({ queryKey: NOTICES_KEY, queryFn: fetchNotices });

  const err = q.error instanceof ApiError ? q.error : null;
  const offline = err?.code === 'offline';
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

  const open = useCallback((n: NoticeLine) => {
    if (!n.loans_query) return;
    const params: Record<string, string> = {};
    for (const [k, v] of Object.entries(n.loans_query)) params[k] = String(v);
    router.push({ pathname: '/loans', params });
  }, [router]);
  const renderItem = useCallback(({ item }: { item: NoticeLine }) => <NoticeRow notice={item} onPress={open} />, [open]);
  const onRefresh = async () => { setPulling(true); try { await q.refetch(); } finally { setPulling(false); } };

  const data = q.data;
  const sub = data ? `${dateLabel()} · ${data.total} ${data.total === 1 ? t('notice') : t('notices')}` : dateLabel();

  let body;
  if (q.isPending) body = <Skeleton />;
  else if (!data) body = <ErrorState message={err?.message ?? t('Something went wrong. Try again.')} onRetry={() => void q.refetch()} />;
  else body = (
    <FlatList
      data={data.lines}
      keyExtractor={(n) => n.key}
      renderItem={renderItem}
      contentContainerStyle={s.list}
      refreshControl={<RefreshControl refreshing={pulling} onRefresh={onRefresh} tintColor={color.cloth} colors={[color.cloth]} />}
      ListEmptyComponent={data.total === 0 ? (
        <View style={s.clear}>
          <Text style={s.clearTitle}>{t('All clear today')}</Text>
          <Text style={s.clearText}>{t('Nothing needs your attention right now.')}</Text>
        </View>
      ) : null}
    />
  );

  return (
    <View style={s.page}>
      <ScreenHeader title={t('Notices')} sub={sub} />
      {unseen ? <View style={s.badgeRow}><Text style={s.badge}>{t('New today')}</Text></View> : null}
      {q.isError && data ? (
        <View style={[s.banner, offline ? s.bannerCalm : s.bannerError]} accessibilityRole="alert">
          <Text style={[s.bannerText, { color: offline ? color.warn : color.danger }]}>
            {offline ? t('You are offline. Showing the last loaded notices.') : err?.message ?? t('Something went wrong. Try again.')}
          </Text>
          {offline ? null : <Pressable onPress={() => void q.refetch()} style={s.bannerBtn} accessibilityRole="button" accessibilityLabel={t('Retry')}><Text style={s.retryText}>{t('Retry')}</Text></Pressable>}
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
      <Pressable style={s.retryBtn} onPress={onRetry} accessibilityRole="button" accessibilityLabel={t('Retry')}><Text style={s.retryBtnText}>{t('Retry')}</Text></Pressable>
    </View>
  );
}

const s = StyleSheet.create({
  page: { flex: 1, backgroundColor: color.paper },
  list: { padding: space.md, gap: space.md },
  badgeRow: { paddingHorizontal: space.md, paddingTop: space.sm, alignItems: 'flex-start' },
  badge: { backgroundColor: color.cloth, color: color.onCloth, fontSize: font.small, fontWeight: '700', paddingHorizontal: space.md, paddingVertical: space.xs, borderRadius: radius.lg, overflow: 'hidden' },
  clear: { backgroundColor: color.okBg, borderRadius: radius.md, padding: space.lg, gap: space.sm, alignItems: 'center' },
  clearTitle: { color: color.ok, fontSize: font.title, fontWeight: '700' },
  clearText: { color: color.soft, fontSize: font.body, textAlign: 'center' },
  banner: { marginHorizontal: space.md, marginTop: space.sm, borderRadius: radius.md, paddingHorizontal: space.md, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm, minHeight: touch },
  bannerCalm: { backgroundColor: color.warnBg }, bannerError: { backgroundColor: color.dangerBg },
  bannerText: { flex: 1, fontSize: font.small, fontWeight: '600', paddingVertical: space.sm },
  bannerBtn: { minHeight: touch, justifyContent: 'center', paddingHorizontal: space.sm },
  retryText: { color: color.cloth, fontSize: font.small, fontWeight: '700' },
  skelCard: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md },
  skelBar: { height: 14, borderRadius: 7, backgroundColor: '#ece7e1' },
  center: { flex: 1, alignItems: 'center', justifyContent: 'center', padding: space.lg, gap: space.md },
  errorText: { color: color.danger, fontSize: font.body, textAlign: 'center' },
  retryBtn: { minHeight: touch, paddingHorizontal: space.lg, borderRadius: radius.md, backgroundColor: color.cloth, justifyContent: 'center' },
  retryBtnText: { color: color.onCloth, fontSize: font.body, fontWeight: '700' },
});
