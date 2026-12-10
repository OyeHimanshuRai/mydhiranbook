import { useInfiniteQuery } from '@tanstack/react-query';
import { useLocalSearchParams } from 'expo-router';
import { ActivityIndicator, FlatList, StyleSheet, Text, View } from 'react-native';
import { api } from '../../../src/api';
import { IconBtn } from '../../../src/BtnContent';
import { useT } from '../../../src/i18n';
import { Btn, Failure, asApiError, retryOnce, Screen, useSessionGuard } from '../../../src/more/common';
import { color, font, radius, space, readable } from '../../../src/theme';

type Line = { id: number; when: string | null; who: string | null; category: string | null; category_label: string | null; summary: string };
type Page = { events: Line[]; page: { current: number; last: number; per_page: number; total: number } };

const stamp = (iso: string | null) => {
  const d = iso ? new Date(iso) : null;
  return d && !Number.isNaN(d.getTime()) ? d.toLocaleString('en-IN', { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
};

/** The loan's whole activity log, newest first, 25 lines at a time. The server only answers people who hold the audit right (403 otherwise). */
export default function LoanActivity() {
  const t = useT();
  const { id: raw } = useLocalSearchParams<{ id: string }>();
  const id = Array.isArray(raw) ? raw[0] : raw;
  const ok = !!id && /^\d+$/.test(id);
  return <Screen title="Activity">{ok ? <Log id={id} /> : <Text style={s.message}>{t('This loan is no longer available.')}</Text>}</Screen>;
}

function Log({ id }: { id: string }) {
  const t = useT();
  const q = useInfiniteQuery({
    queryKey: ['loan-activity', id],
    queryFn: ({ pageParam }) => api<Page>(`/loans/${id}/activity?page=${pageParam}`),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.page.current < last.page.last ? last.page.current + 1 : undefined),
    retry: retryOnce,
    staleTime: 0, gcTime: 0,
  });
  const err = asApiError(q.error);
  useSessionGuard(err);

  if (q.isPending) return <ActivityIndicator style={s.spinner} color={color.cloth} accessibilityLabel={t('Loading')} />;
  if (!q.data) {
    if (err?.status === 403 || err?.code === 'forbidden') return <Text style={s.message}>{t('You do not have access to the activity log.')}</Text>;
    if (err?.code === 'not_found') return <Text style={s.message}>{t('This loan is no longer available.')}</Text>;
    return <Failure error={err} onRetry={() => void q.refetch()} />;
  }
  const lines = q.data.pages.flatMap((p) => p.events);
  return (
    <FlatList
      data={lines}
      keyExtractor={(l) => String(l.id)}
      contentContainerStyle={s.list}
      onEndReachedThreshold={0.4}
      onEndReached={() => { if (q.hasNextPage && !q.isFetchingNextPage && !q.isFetchNextPageError) void q.fetchNextPage(); }}
      ListEmptyComponent={<Text style={s.message}>{t('No activity yet.')}</Text>}
      renderItem={({ item }) => (
        <View style={s.line} accessible accessibilityLabel={`${item.summary}. ${stamp(item.when)}${item.who ? `, ${item.who}` : ''}`}>
          <Text style={s.summary}>{item.summary}</Text>
          <Text style={s.meta}>{[stamp(item.when), item.who, item.category === 'system' ? item.category_label : null].filter(Boolean).join(' · ')}</Text>
        </View>
      )}
      ListFooterComponent={
        q.isFetchingNextPage ? <ActivityIndicator style={s.spinner} color={color.cloth} accessibilityLabel={t('Loading more')} />
        : q.isFetchNextPageError ? <View style={s.foot}><Text style={s.error}>{asApiError(q.error)?.message ?? t('Could not load more.')}</Text><IconBtn icon="refresh" label={t('Try again')} onPress={() => void q.fetchNextPage()} /></View>
        : q.hasNextPage ? <View style={s.foot}><Btn label="Load more" ghost onPress={() => void q.fetchNextPage()} /></View>
        : lines.length ? <Text style={s.end}>{t('{n} lines in all.', { n: q.data.pages[0].page.total })}</Text> : undefined
      }
    />
  );
}

const s = StyleSheet.create({
  list: { ...readable, padding: space.md, gap: space.sm },
  line: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md, gap: space.xs },
  summary: { color: color.ink, fontSize: font.body, fontWeight: '500' },
  meta: { color: color.soft, fontSize: font.small },
  message: { color: color.soft, fontSize: font.body, textAlign: 'center', padding: space.lg },
  spinner: { marginVertical: space.xl },
  foot: { paddingVertical: space.md, gap: space.sm },
  error: { color: color.danger, fontSize: font.small, textAlign: 'center' },
  end: { color: color.soft, fontSize: font.small, textAlign: 'center', paddingVertical: space.md },
});
