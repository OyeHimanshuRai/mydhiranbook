import { keepPreviousData, useInfiniteQuery, useQueryClient } from '@tanstack/react-query';
import { useLocalSearchParams } from 'expo-router';
import { useMemo, useState } from 'react';
import { ActivityIndicator, Alert, FlatList, Pressable, RefreshControl, StyleSheet, Text, View } from 'react-native';
import { api } from '../../src/api';
import { IconButton } from '../../src/AppBar';
import { CustomerAvatar } from '../../src/CustomerCard';
import { FilterSheet } from '../../src/FilterSheet';
import { useT } from '../../src/i18n';
import { ReportFormat, shareReport } from '../../src/reports/shareReport';
import { LoanCard } from '../../src/LoanCard';
import { asApiError, Banner, Card, day, Failure, KV, retryOnce, Screen, ui, useSessionGuard } from '../../src/more/common';
import { CashRow, InterestRow, ReportKey, ReportPage } from '../../src/more/types';
import { UnlockCard } from '../../src/more/UnlockCard';
import { color, font, radius, space } from '../../src/theme';
import { Loan } from '../../src/LoanCard';

const LOAN_REPORTS: ReportKey[] = ['active', 'overdue', 'forfeiture', 'profitability'];
const DEFAULT_MONTH: ReportKey[] = ['interest', 'cashbook', 'profitability']; // the server defaults these to this month
const PERIODS: [string, string][] = [['today', 'Today'], ['this_month', 'This month'], ['last_month', 'Last month'], ['this_quarter', 'This quarter'], ['this_fy', 'This financial year']];
const ANY: [string, string] = ['', 'Any time'];
const isKey = (k: string | undefined): k is ReportKey => ['active', 'overdue', 'interest', 'forfeiture', 'cashbook', 'profitability'].includes(k ?? '');

export default function ReportScreen() {
  const raw = useLocalSearchParams<{ key: string }>().key;
  const key = Array.isArray(raw) ? raw[0] : raw;
  return isKey(key) ? <Report rkey={key} /> : <Screen title="Report"><Failure error={null} onRetry={() => undefined} /></Screen>;
}

function Report({ rkey }: { rkey: ReportKey }) {
  const tr = useT();
  const cache = useQueryClient();
  const defPeriod = DEFAULT_MONTH.includes(rkey) ? 'this_month' : '';
  const [period, setPeriod] = useState(defPeriod);
  const [pulling, setPulling] = useState(false);
  const [sharing, setSharing] = useState(false);
  const [filterOpen, setFilterOpen] = useState(false);
  // The sheet treats '' as "no filter", so the report's own default period is the '' option.
  const periods = (defPeriod ? PERIODS : [ANY, ...PERIODS]).map(([k, label]) => ({ value: k === defPeriod ? '' : k, label }));

  const q = useInfiniteQuery({
    queryKey: ['reports', rkey, period],
    queryFn: ({ pageParam }) => api<ReportPage>(`/reports/${rkey}?page=${pageParam}&per_page=${rkey === 'cashbook' ? 50 : 20}${period ? `&period=${period}` : ''}`),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.page.current < last.page.last ? last.page.current + 1 : undefined),
    placeholderData: keepPreviousData,
    retry: retryOnce,
  });
  const err = asApiError(q.error);
  useSessionGuard(err);
  const rows = useMemo(() => (q.data?.pages ?? []).flatMap((p) => p.rows), [q.data]);
  const first = q.data?.pages[0];

  if (err?.code === 'report_locked') return <Screen title="Report"><UnlockCard onUnlocked={() => void cache.invalidateQueries({ queryKey: ['reports'] })} /></Screen>;

  const onRefresh = async () => { setPulling(true); try { await q.refetch(); } finally { setPulling(false); } };
  // Export = the server's own PDF page / CSV for the period on screen, fetched on demand and never stored (not in the query cache); the temp file is deleted after sharing.
  const share = async (format: ReportFormat) => {
    if (!first) return;
    setSharing(true);
    try {
      await shareReport(rkey, period, format, first);
    } catch (e) {
      const a = asApiError(e);
      // The hour ran out (unlock card shows again) or the session ended (the guard above signs out): both come from refetching the report.
      if (a?.code === 'report_locked' || a?.status === 401 || a?.code === 'session_revoked') void cache.invalidateQueries({ queryKey: ['reports'] });
      else Alert.alert(tr('Share report'), e instanceof Error ? tr(e.message) : tr('Could not share the report. Try again.'));
    } finally {
      setSharing(false);
    }
  };
  const pickFormat = () => Alert.alert(tr('Share report'), tr('Choose a file type.'), [
    { text: 'PDF', onPress: () => void share('pdf') },
    { text: tr('CSV (spreadsheet)'), onPress: () => void share('csv') },
    { text: tr('Cancel'), style: 'cancel' },
  ]);
  const onEnd = () => { if (q.hasNextPage && !q.isFetchingNextPage && !q.isFetchNextPageError) void q.fetchNextPage(); };

  let body;
  if (q.isPending) body = <ActivityIndicator style={{ marginVertical: space.xl }} color={color.cloth} accessibilityLabel={tr('Loading report')} />;
  else if (q.isError && !q.data) body = <Failure error={err} onRetry={() => void q.refetch()} />;
  else body = (
    <FlatList
      data={rows}
      keyExtractor={(r, i) => `${(r as { id: number }).id}-${i}`}
      renderItem={({ item }) => <Row rkey={rkey} item={item} />}
      ListHeaderComponent={first ? <Totals rkey={rkey} totals={first.totals} /> : null}
      contentContainerStyle={ui.list}
      style={q.isPlaceholderData ? { opacity: 0.6 } : undefined}
      onEndReached={onEnd}
      onEndReachedThreshold={0.5}
      refreshControl={<RefreshControl refreshing={pulling} onRefresh={onRefresh} tintColor={color.cloth} colors={[color.cloth]} />}
      ListEmptyComponent={<Text style={ui.empty}>{tr('Nothing in this report')}</Text>}
      ListFooterComponent={
        q.isFetchingNextPage ? <ActivityIndicator style={{ paddingVertical: space.md }} color={color.cloth} />
          : q.isFetchNextPageError ? <Pressable style={s.retry} onPress={() => void q.fetchNextPage()} accessibilityRole="button" accessibilityLabel={tr('Retry loading more')}><Text style={s.retryText}>{tr('Could not load more. Tap to retry')}</Text></Pressable>
          : null
      }
    />
  );

  return (
    <Screen
      title="Report"
      filter={rkey === 'overdue' ? undefined : { count: period === defPeriod ? 0 : 1, onPress: () => setFilterOpen(true) }}
      actions={<IconButton name="share-outline" label={tr('Share')} onPress={() => { if (first && !sharing) pickFormat(); }} />}
    >
      {filterOpen ? <FilterSheet groups={[{ key: 'period', label: 'Period', options: periods, value: period === defPeriod ? '' : period, onChange: (v) => setPeriod(v || defPeriod) }]} onClose={() => setFilterOpen(false)} /> : null}
      <View style={s.head}>
        <Text style={s.title} accessibilityRole="header">{first?.label ?? ''}{first?.from && first.to && rkey !== 'overdue' ? `  ${day(first.from)} ${tr('to')} ${day(first.to)}` : ''}</Text>
      </View>
      {q.isError && q.data ? <Banner err={err} onRetry={() => void q.refetch()} /> : null}
      {body}
    </Screen>
  );
}

const t = (totals: Record<string, string | number>, k: string) => String(totals[k] ?? '');

function Totals({ rkey, totals }: { rkey: ReportKey; totals: Record<string, string | number> }) {
  if (LOAN_REPORTS.includes(rkey)) {
    return (
      <Card title="Totals">
        <KV label="Loans" value={t(totals, 'count')} />
        <KV label="Principal" value={t(totals, 'principal_formatted')} />
        <KV label="Outstanding" value={t(totals, 'outstanding_formatted')} />
        <KV label="Interest collected" value={t(totals, 'interest_formatted')} />
        <KV label="Penalty collected" value={t(totals, 'penalty_formatted')} />
        <KV label="Fees" value={t(totals, 'fees_formatted')} />
        {rkey === 'forfeiture' ? <KV label="Items forfeited" value={t(totals, 'items')} /> : null}
      </Card>
    );
  }
  if (rkey === 'interest') {
    return (
      <Card title="Totals">
        <KV label="Received" value={t(totals, 'amount_formatted')} />
        <KV label="Interest" value={t(totals, 'interest_formatted')} />
        <KV label="Penalty" value={t(totals, 'penalty_formatted')} />
        <KV label="Principal" value={t(totals, 'principal_formatted')} />
      </Card>
    );
  }
  return (
    <Card title="Totals">
      <KV label="Opening balance" value={t(totals, 'opening_formatted')} />
      <KV label="Money in" value={t(totals, 'in_formatted')} />
      <KV label="Money out" value={t(totals, 'out_formatted')} />
      <KV label="Closing balance" value={t(totals, 'closing_formatted')} />
    </Card>
  );
}

function Row({ rkey, item }: { rkey: ReportKey; item: ReportPage['rows'][number] }) {
  if (LOAN_REPORTS.includes(rkey)) return <LoanCard loan={item as Loan} />;
  if (rkey === 'interest') {
    const r = item as InterestRow;
    return (
      <View style={s.row}>
        <View style={s.top}><Text style={s.strong}>{r.loan_number ?? '-'}</Text><Text style={s.soft}>{day(r.date)}</Text></View>
        <View style={s.who}>
          {r.customer_id && r.customer ? <CustomerAvatar id={r.customer_id} name={r.customer} hasPhoto={r.has_photo} size={32} /> : null}
          <Text style={[s.text, { flex: 1 }]}>{r.customer ?? '-'}</Text>
        </View>
        <KV label="Received" value={r.amount_formatted} />
        <KV label="Interest" value={r.interest_formatted} />
        <KV label="Penalty" value={r.penalty_formatted} />
        <KV label="Principal" value={r.principal_formatted} />
      </View>
    );
  }
  const r = item as CashRow;
  return (
    <View style={s.row}>
      <View style={s.top}><Text style={s.strong}>{r.type === 'in' ? '+' : '-'} {r.amount_formatted}</Text><Text style={s.soft}>{day(r.date)}</Text></View>
      <Text style={s.text}>{[r.loan_number, r.source, r.method_label].filter((x) => x && x !== '-').join(', ')}</Text>
      {r.description ? <Text style={s.soft}>{r.description}</Text> : null}
      <KV label="Balance" value={r.balance_formatted} />
    </View>
  );
}

const s = StyleSheet.create({
  head: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm, paddingHorizontal: space.md, paddingTop: space.md },
  title: { color: color.ink, fontSize: font.body, fontWeight: '600', flexShrink: 1 },
  row: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md, gap: space.xs },
  top: { flexDirection: 'row', justifyContent: 'space-between', gap: space.sm },
  who: { flexDirection: 'row', alignItems: 'center', gap: space.sm },
  strong: { color: color.ink, fontSize: font.body, fontWeight: '600', flexShrink: 1 },
  soft: { color: color.soft, fontSize: font.small },
  text: { color: color.ink, fontSize: font.small },
  retry: { minHeight: 44, alignItems: 'center', justifyContent: 'center' },
  retryText: { color: color.cloth, fontSize: font.small, fontWeight: '600' },
});
