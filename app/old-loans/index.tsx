import { keepPreviousData, useInfiniteQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, FlatList, Pressable, RefreshControl, StyleSheet, Text, View } from 'react-native';
import { api } from '../../src/api';
import { IconButton } from '../../src/AppBar';
import { FilterSheet } from '../../src/FilterSheet';
import { LoanCard } from '../../src/LoanCard';
import { Banner, Failure, Screen, asApiError, retryOnce, ui, useSessionGuard } from '../../src/more/common';
import { useT } from '../../src/i18n';
import { ImportGate } from '../../src/more/ImportGate';
import { OldLoan, OldLoansResponse } from '../../src/more/types';
import { color, font, space } from '../../src/theme';

const EVIDENCE = [{ value: '', label: 'All' }, { value: 'missing', label: 'Evidence missing' }, { value: 'done', label: 'Evidence complete' }];

export default function OldLoans() {
  return <ImportGate title="Old loans"><OldLoansScreen /></ImportGate>;
}

function OldLoansScreen() {
  const router = useRouter();
  const t = useT();
  const [evidence, setEvidence] = useState<string>('');
  const [filterOpen, setFilterOpen] = useState(false);
  const [search, setSearch] = useState('');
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
  // The server has no search for old loans: narrow the rows already loaded by ticket or customer name.
  const needle = search.trim().toLowerCase();
  const shown = useMemo(() => (needle ? loans.filter((l) => l.number.toLowerCase().includes(needle) || (l.customer?.name ?? '').toLowerCase().includes(needle)) : loans), [loans, needle]);
  const total = q.data?.pages[q.data.pages.length - 1].page.total;
  // ponytail: search runs on the phone, so it loads the remaining pages first; a server search if a shop ever has thousands.
  useEffect(() => {
    if (needle && q.hasNextPage && !q.isFetchingNextPage && !q.isFetchNextPageError) void q.fetchNextPage();
  }, [needle, q]);

  const onRefresh = async () => { setPulling(true); try { await q.refetch(); } finally { setPulling(false); } };
  const onEnd = () => { if (q.hasNextPage && !q.isFetchingNextPage && !q.isFetchNextPageError) void q.fetchNextPage(); };

  let body;
  if (q.isPending) body = <ActivityIndicator style={{ marginVertical: space.xl }} color={color.cloth} accessibilityLabel={t('Loading old loans')} />;
  else if (q.isError && !q.data) body = <Failure error={err} onRetry={() => void q.refetch()} />;
  else body = (
    <FlatList
      data={shown}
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
      ListEmptyComponent={needle && q.hasNextPage ? undefined : <Text style={ui.empty}>{t(needle || evidence ? 'Nothing matches these filters' : 'No old loans yet')}</Text>}
      ListFooterComponent={
        q.isFetchingNextPage ? <ActivityIndicator style={{ paddingVertical: space.md }} color={color.cloth} />
          : q.isFetchNextPageError ? <Pressable style={s.retry} onPress={() => void q.fetchNextPage()} accessibilityRole="button" accessibilityLabel={t('Retry loading more')}><Text style={s.retryText}>{t('Could not load more. Tap to retry')}</Text></Pressable>
          : undefined
      }
    />
  );

  return (
    <Screen
      title="Old loans"
      sub={total === undefined ? undefined : `${total} ${total === 1 ? t('loan') : t('loans')}`}
      search={{ value: search, onChange: setSearch, placeholder: t('Search by ticket or customer') }}
      filter={{ count: evidence ? 1 : 0, onPress: () => setFilterOpen(true) }}
      actions={<>
        <IconButton name="cloud-upload-outline" label={t('Import from CSV')} onPress={() => router.push('/old-loans/import')} />
        <IconButton name="add" label={t('Add old loan')} onPress={() => router.push('/old-loans/new')} />
      </>}
    >
      {filterOpen ? <FilterSheet groups={[{ key: 'evidence', label: 'Evidence', options: EVIDENCE, value: evidence, onChange: setEvidence }]} onClose={() => setFilterOpen(false)} /> : null}
      {q.isError && q.data ? <Banner err={err} updatedAt={q.dataUpdatedAt} onRetry={() => void q.refetch()} /> : null}
      {body}
    </Screen>
  );
}

const s = StyleSheet.create({
  missing: { color: color.warn, fontSize: font.small, fontWeight: '500', marginTop: space.xs, marginLeft: space.sm },
  retry: { minHeight: 44, alignItems: 'center', justifyContent: 'center' },
  retryText: { color: color.cloth, fontSize: font.small, fontWeight: '600' },
});
