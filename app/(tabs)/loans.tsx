import { keepPreviousData, useInfiniteQuery } from '@tanstack/react-query';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, FlatList, Pressable, RefreshControl, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { api, ApiError } from '../../src/api';
import { useAuth } from '../../src/auth';
import { useT } from '../../src/i18n';
import { Loan, LoanCard } from '../../src/LoanCard';
import { color, font, radius, space, touch } from '../../src/theme';
import { ScreenHeader, TabScreen } from '../../src/ui';

type LoansResponse = {
  loans: Loan[];
  page: { current: number; last: number; per_page: number; total: number };
  statuses: Record<string, string>;
};

const PER_PAGE = 20;
const MIN_SEARCH = 2;
const FALLBACK_STATUSES: Record<string, string> = {
  pending_evidence: 'Awaiting evidence', active: 'Active', closed: 'Closed', renewed: 'Renewed', forfeited: 'Forfeited', cancelled: 'Cancelled',
};

// Notice filters arrive as route params (e.g. from the Notices tab). Only these keys and values are accepted.
const NOTICE_FILTERS = {
  installment: { late: 'Installment late', w1: 'Installment due in 1 week', w2: 'Installment due in 2 weeks', w3: 'Installment due in 3 weeks' },
  forfeit: { soon: 'Forfeit soon', notice: 'Forfeit notice due', ready: 'Ready to forfeit' },
  maturity: { w1: 'Maturing in 1 week', w2: 'Maturing in 2 weeks', w3: 'Maturing in 3 weeks' },
} as const;
type NoticeKey = keyof typeof NOTICE_FILTERS;
const NOTICE_KEYS = Object.keys(NOTICE_FILTERS) as NoticeKey[];
type Filters = Partial<Record<NoticeKey, string>>;

const first = (v: string | string[] | undefined) => (Array.isArray(v) ? v[0] : v);

function loansPath(page: number, search: string, status: string, filters: Filters) {
  const q = [`page=${page}`, `per_page=${PER_PAGE}`];
  if (search) q.push(`search=${encodeURIComponent(search)}`);
  if (status) q.push(`status=${encodeURIComponent(status)}`);
  for (const k of NOTICE_KEYS) if (filters[k]) q.push(`${k}=${encodeURIComponent(filters[k])}`);
  return `/loans?${q.join('&')}`;
}

export default function Loans() {
  const { profile } = useAuth();
  const t = useT();
  // Gate message replaces the content (and no request is made) unless access is ok.
  return profile?.access === 'ok' ? <LoansList /> : <TabScreen title={t('Loans')}>{null}</TabScreen>;
}

function LoansList() {
  const { signOut, profile } = useAuth();
  const t = useT();
  const canCreate = !!profile?.permissions.includes('dhiran.create');
  const [input, setInput] = useState('');
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('');
  const [pulling, setPulling] = useState(false);
  const router = useRouter();
  const params = useLocalSearchParams<Record<string, string | string[]>>();

  const filters = useMemo(() => {
    const out: Filters = {};
    for (const k of NOTICE_KEYS) {
      const v = first(params[k]);
      if (v && Object.hasOwn(NOTICE_FILTERS[k], v)) out[k] = v;
    }
    return out;
  }, [params]);
  const filterKey = NOTICE_KEYS.map((k) => filters[k] ?? '').join('|');
  const clearFilter = (k: NoticeKey) => router.setParams({ [k]: undefined });

  // status / search route params pre-fill the existing controls, also when the screen is already mounted.
  const paramStatus = first(params.status);
  const paramSearch = first(params.search);
  useEffect(() => { if (paramStatus !== undefined && paramStatus in FALLBACK_STATUSES) setStatus(paramStatus); }, [paramStatus]);
  useEffect(() => { if (paramSearch !== undefined) setInput(paramSearch.slice(0, 100)); }, [paramSearch]);

  // Debounce 350 ms; under 2 characters means "no search", like the web.
  useEffect(() => {
    const t = setTimeout(() => { const v = input.trim(); setSearch(v.length >= MIN_SEARCH ? v : ''); }, 350);
    return () => clearTimeout(t);
  }, [input]);

  const q = useInfiniteQuery({
    queryKey: ['loans', search, status, filterKey],
    queryFn: ({ pageParam }) => api<LoansResponse>(loansPath(pageParam, search, status, filters)),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.page.current < last.page.last ? last.page.current + 1 : undefined),
    placeholderData: keepPreviousData,
  });

  const err = q.error instanceof ApiError ? q.error : null;
  const offline = err?.code === 'offline';
  useEffect(() => {
    if (err && (err.status === 401 || err.code === 'session_revoked')) void signOut();
  }, [err, signOut]);

  const loans = useMemo(() => {
    const seen = new Set<number>();
    const out: Loan[] = [];
    for (const p of q.data?.pages ?? []) for (const l of p.loans) if (!seen.has(l.id)) { seen.add(l.id); out.push(l); }
    return out;
  }, [q.data]);

  const pages = q.data?.pages;
  const total = pages ? pages[pages.length - 1].page.total : null;
  const statuses = pages?.[0].statuses ?? FALLBACK_STATUSES;

  const renderItem = useCallback(({ item }: { item: Loan }) => <LoanCard loan={item} />, []);
  const onRefresh = async () => { setPulling(true); try { await q.refetch(); } finally { setPulling(false); } };
  const onEnd = () => { if (q.hasNextPage && !q.isFetchingNextPage && !q.isFetchNextPageError) void q.fetchNextPage(); };

  let body;
  if (q.isPending) body = <Skeleton />;
  else if (q.isError && !q.data) body = <ErrorState message={err?.message ?? t('Something went wrong. Try again.')} onRetry={() => void q.refetch()} />;
  else body = (
    <FlatList
      data={loans}
      keyExtractor={(l) => String(l.id)}
      renderItem={renderItem}
      contentContainerStyle={s.list}
      style={q.isPlaceholderData ? s.dim : undefined}
      keyboardShouldPersistTaps="handled"
      keyboardDismissMode="on-drag"
      onEndReached={onEnd}
      onEndReachedThreshold={0.5}
      refreshControl={<RefreshControl refreshing={pulling} onRefresh={onRefresh} tintColor={color.cloth} colors={[color.cloth]} />}
      ListEmptyComponent={<Text style={s.empty}>{t('No loans match')}</Text>}
      ListFooterComponent={
        q.isFetchingNextPage ? <ActivityIndicator style={s.footer} color={color.cloth} />
          : q.isFetchNextPageError ? <Pressable style={s.retry} onPress={() => void q.fetchNextPage()} accessibilityRole="button" accessibilityLabel={t('Retry loading more loans')}><Text style={s.retryText}>{t('Could not load more. Tap to retry')}</Text></Pressable>
          : null
      }
    />
  );

  return (
    <View style={s.page}>
      <ScreenHeader title={t('Loans')} sub={total === null ? undefined : `${total} ${total === 1 ? t('loan') : t('loans')}`}>
        {canCreate ? (
          <Pressable style={s.newLoan} onPress={() => router.push('/loan/new')} accessibilityRole="button" accessibilityLabel={t('New loan')}>
            <Text style={s.newLoanText}>+ {t('New loan')}</Text>
          </Pressable>
        ) : null}
        <TextInput
          style={s.search}
          value={input}
          onChangeText={setInput}
          maxLength={100}
          placeholder={t('Search loans')}
          placeholderTextColor="#a8a29e"
          autoCapitalize="none"
          autoCorrect={false}
          returnKeyType="search"
          clearButtonMode="while-editing"
          accessibilityLabel={t('Search loans')}
        />
      </ScreenHeader>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} style={s.chipScroll} contentContainerStyle={s.chips} keyboardShouldPersistTaps="handled">
        <Chip label={t('All')} selected={status === ''} onPress={() => setStatus('')} />
        {Object.entries(statuses).map(([key, label]) => (
          <Chip key={key} label={t(label)} selected={status === key} onPress={() => setStatus(key)} />
        ))}
      </ScrollView>
      {NOTICE_KEYS.some((k) => filters[k]) ? (
        <View style={s.filterRow}>
          {NOTICE_KEYS.map((k) => {
            const v = filters[k];
            if (!v) return null;
            const label = t((NOTICE_FILTERS[k] as Record<string, string>)[v]);
            return (
              <Pressable key={k} style={s.filterChip} onPress={() => clearFilter(k)} accessibilityRole="button" accessibilityLabel={t('Filtered: {label}. Tap to clear', { label })}>
                <Text style={s.filterText}>{t('Filtered: {label}', { label })} ✕</Text>
              </Pressable>
            );
          })}
        </View>
      ) : null}
      {q.isError && q.data ? (
        <View style={[s.banner, offline ? s.bannerCalm : s.bannerError]} accessibilityRole="alert">
          <Text style={[s.bannerText, { color: offline ? color.warn : color.danger }]}>
            {offline ? t('You are offline. Showing the last loaded loans.') : err?.message ?? t('Something went wrong. Try again.')}
          </Text>
          {offline ? null : <Pressable onPress={() => void q.refetch()} style={s.bannerBtn} accessibilityRole="button" accessibilityLabel={t('Retry')}><Text style={s.retryText}>{t('Retry')}</Text></Pressable>}
        </View>
      ) : null}
      {body}
    </View>
  );
}

function Chip({ label, selected, onPress }: { label: string; selected: boolean; onPress: () => void }) {
  const t = useT();
  return (
    <Pressable
      style={[s.chip, selected && s.chipOn]}
      onPress={onPress}
      accessibilityRole="button"
      accessibilityLabel={t('Show {label} loans', { label })}
      accessibilityState={{ selected }}
    >
      <Text style={[s.chipText, selected && s.chipTextOn]}>{label}</Text>
    </Pressable>
  );
}

function Skeleton() {
  const t = useT();
  return (
    <View style={s.list} accessibilityLabel={t('Loading loans')}>
      {[0, 1, 2, 3, 4, 5].map((i) => (
        <View key={i} style={s.skelCard}>
          <View style={[s.bar, { width: '45%' }]} />
          <View style={[s.bar, { width: '65%', marginTop: space.sm }]} />
          <View style={[s.bar, { width: '85%', marginTop: space.sm }]} />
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
  newLoan: { marginTop: space.sm, alignSelf: 'flex-start', minHeight: touch, paddingHorizontal: space.md, borderRadius: radius.md, backgroundColor: color.card, justifyContent: 'center' },
  newLoanText: { color: color.cloth, fontSize: font.body, fontWeight: '700' },
  search: { marginTop: space.md, backgroundColor: color.card, borderRadius: radius.md, paddingHorizontal: space.md, minHeight: touch, fontSize: font.body, color: color.ink },
  chipScroll: { flexGrow: 0, flexShrink: 0, height: touch + space.md }, // fixed height: a horizontal ScrollView beside a list otherwise gets squeezed and clips its chips on Android
  chips: { paddingHorizontal: space.md, alignItems: 'center', gap: space.sm },
  chip: { minHeight: touch, paddingHorizontal: space.md, borderRadius: touch / 2, borderWidth: 1, borderColor: color.line, backgroundColor: color.card, justifyContent: 'center' },
  chipOn: { backgroundColor: color.cloth, borderColor: color.cloth },
  chipText: { color: color.ink, fontSize: font.small, fontWeight: '600' },
  chipTextOn: { color: color.onCloth },
  filterRow: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm, paddingHorizontal: space.md, paddingBottom: space.sm },
  filterChip: { minHeight: touch, paddingHorizontal: space.md, borderRadius: touch / 2, backgroundColor: color.warnBg, justifyContent: 'center' },
  filterText: { color: color.warn, fontSize: font.small, fontWeight: '700' },
  list: { padding: space.md, paddingTop: space.sm, gap: space.md },
  dim: { opacity: 0.6 },
  empty: { color: color.soft, fontSize: font.body, textAlign: 'center', paddingVertical: space.xl },
  footer: { paddingVertical: space.md },
  banner: { marginHorizontal: space.md, marginBottom: space.sm, borderRadius: radius.md, paddingHorizontal: space.md, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm, minHeight: touch },
  bannerCalm: { backgroundColor: color.warnBg }, bannerError: { backgroundColor: color.dangerBg },
  bannerText: { flex: 1, fontSize: font.small, fontWeight: '600', paddingVertical: space.sm },
  bannerBtn: { minHeight: touch, justifyContent: 'center', paddingHorizontal: space.sm },
  retry: { minHeight: touch, alignItems: 'center', justifyContent: 'center' },
  retryText: { color: color.cloth, fontSize: font.small, fontWeight: '700' },
  skelCard: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md },
  bar: { height: 14, borderRadius: 7, backgroundColor: '#ece7e1' },
  center: { flex: 1, alignItems: 'center', justifyContent: 'center', padding: space.lg, gap: space.md },
  errorText: { color: color.danger, fontSize: font.body, textAlign: 'center' },
  retryBtn: { minHeight: touch, paddingHorizontal: space.lg, borderRadius: radius.md, backgroundColor: color.cloth, justifyContent: 'center' },
  retryBtnText: { color: color.onCloth, fontSize: font.body, fontWeight: '700' },
});
