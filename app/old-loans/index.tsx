import { keepPreviousData, useInfiniteQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useMemo, useState } from 'react';
import { ActivityIndicator, FlatList, Pressable, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { api } from '../../src/api';
import { LoanCard } from '../../src/LoanCard';
import { Banner, Btn, Chip, Failure, Screen, asApiError, retryOnce, ui, useSessionGuard } from '../../src/more/common';
import { useT } from '../../src/i18n';
import { OldLoan, OldLoansResponse } from '../../src/more/types';
import { color, font, space } from '../../src/theme';

const FILTERS = [['', 'All'], ['missing', 'Evidence missing'], ['done', 'Evidence complete']] as const;

export default function OldLoans() {
  const router = useRouter();
  const t = useT();
  const [evidence, setEvidence] = useState<string>('');
  const [pulling, setPulling] = useState(false);

  const q = useInfiniteQuery({
    queryKey: ['old-loans', evidence],
    queryFn: ({ pageParam }) => api<OldLoansResponse>(`/old-loans?page=${pageParam}&per_page=20${evidence ? `&evidence=${evidence}` : ''}`),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.page.current < last.page.last ? last.page.current + 1 : undefined),
    placeholderData: keepPreviousData,
    retry: retryOnce,
  });
  const err = asApiError(q.error);
  useSessionGuard(err);

  const loans = useMemo(() => {
    const seen = new Set<number>();
    const out: OldLoan[] = [];
    for (const p of q.data?.pages ?? []) for (const l of p.loans) if (!seen.has(l.id)) { seen.add(l.id); out.push(l); }
    return out;
  }, [q.data]);
  const total = q.data?.pages[q.data.pages.length - 1].page.total;

  const onRefresh = async () => { setPulling(true); try { await q.refetch(); } finally { setPulling(false); } };
  const onEnd = () => { if (q.hasNextPage && !q.isFetchingNextPage && !q.isFetchNextPageError) void q.fetchNextPage(); };

  let body;
  if (q.isPending) body = <ActivityIndicator style={{ marginVertical: space.xl }} color={color.cloth} accessibilityLabel={t('Loading old loans')} />;
  else if (q.isError && !q.data) body = <Failure error={err} onRetry={() => void q.refetch()} />;
  else body = (
    <FlatList
      data={loans}
      keyExtractor={(l) => String(l.id)}
      renderItem={({ item }) => (
        <View>
          <LoanCard loan={item} />
          {item.evidence_ok ? null : <Text style={s.missing} accessibilityLabel={t('Photo or ID proof missing')}>{t('Photo or ID proof missing')}</Text>}
        </View>
      )}
      contentContainerStyle={ui.list}
      style={q.isPlaceholderData ? { opacity: 0.6 } : undefined}
      onEndReached={onEnd}
      onEndReachedThreshold={0.5}
      refreshControl={<RefreshControl refreshing={pulling} onRefresh={onRefresh} tintColor={color.cloth} colors={[color.cloth]} />}
      ListEmptyComponent={<Text style={ui.empty}>{t('No old loans yet')}</Text>}
      ListFooterComponent={
        q.isFetchingNextPage ? <ActivityIndicator style={{ paddingVertical: space.md }} color={color.cloth} />
          : q.isFetchNextPageError ? <Pressable style={s.retry} onPress={() => void q.fetchNextPage()} accessibilityRole="button" accessibilityLabel={t('Retry loading more')}><Text style={s.retryText}>{t('Could not load more. Tap to retry')}</Text></Pressable>
          : null
      }
    />
  );

  return (
    <Screen title="Old loans" sub={total === undefined ? undefined : `${total} ${total === 1 ? t('loan') : t('loans')}`}>
      <View style={s.add}>
        <Btn label="Add old loan" onPress={() => router.push('/old-loans/new')} />
        <Btn label="Import from CSV" ghost onPress={() => router.push('/old-loans/import')} />
      </View>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} style={ui.chipScroll} contentContainerStyle={ui.chips}>
        {FILTERS.map(([key, label]) => <Chip key={key} label={label} selected={evidence === key} onPress={() => setEvidence(key)} />)}
      </ScrollView>
      {q.isError && q.data ? <Banner err={err} onRetry={() => void q.refetch()} /> : null}
      {body}
    </Screen>
  );
}

const s = StyleSheet.create({
  add: { paddingHorizontal: space.md, paddingTop: space.md, gap: space.sm },
  missing: { color: color.warn, fontSize: font.small, fontWeight: '600', marginTop: space.xs, marginLeft: space.sm },
  retry: { minHeight: 44, alignItems: 'center', justifyContent: 'center' },
  retryText: { color: color.cloth, fontSize: font.small, fontWeight: '700' },
});
