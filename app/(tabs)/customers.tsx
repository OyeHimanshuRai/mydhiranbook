import { keepPreviousData, useInfiniteQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, FlatList, Pressable, RefreshControl, StyleSheet, Text, TextInput, View } from 'react-native';
import { api, ApiError } from '../../src/api';
import { useAuth } from '../../src/auth';
import { CustomerCard } from '../../src/CustomerCard';
import { useT } from '../../src/i18n';
import { color, font, radius, space, touch } from '../../src/theme';
import type { CustomerListItem, CustomersResponse } from '../../src/types/customer';
import { ScreenHeader, TabScreen } from '../../src/ui';

const PER_PAGE = 20;
const MIN_SEARCH = 2;

function customersPath(page: number, search: string) {
  const q = [`page=${page}`, `per_page=${PER_PAGE}`];
  if (search) q.push(`search=${encodeURIComponent(search)}`);
  return `/customers?${q.join('&')}`;
}

export default function Customers() {
  const { profile } = useAuth();
  const t = useT();
  // Gate message replaces the content (and no request is made) unless access is ok.
  return profile?.access === 'ok' ? <CustomersList /> : <TabScreen title={t('Customers')}>{null}</TabScreen>;
}

function CustomersList() {
  const { signOut, profile } = useAuth();
  const t = useT();
  const canAdd = !!profile?.permissions.includes('dhiran.create');
  const router = useRouter();
  const [input, setInput] = useState('');
  const [search, setSearch] = useState('');
  const [pulling, setPulling] = useState(false);

  // Debounce 350 ms; under 2 characters means "no search", like the web.
  useEffect(() => {
    const t = setTimeout(() => { const v = input.trim(); setSearch(v.length >= MIN_SEARCH ? v : ''); }, 350);
    return () => clearTimeout(t);
  }, [input]);

  const q = useInfiniteQuery({
    queryKey: ['customers', search],
    queryFn: ({ pageParam }) => api<CustomersResponse>(customersPath(pageParam, search)),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.page.current < last.page.last ? last.page.current + 1 : undefined),
    placeholderData: keepPreviousData,
  });

  const err = q.error instanceof ApiError ? q.error : null;
  const offline = err?.code === 'offline';
  useEffect(() => {
    if (err && (err.status === 401 || err.code === 'session_revoked')) void signOut();
  }, [err, signOut]);

  const customers = useMemo(() => {
    const seen = new Set<number>();
    const out: CustomerListItem[] = [];
    for (const p of q.data?.pages ?? []) for (const c of p.customers) if (!seen.has(c.id)) { seen.add(c.id); out.push(c); }
    return out;
  }, [q.data]);

  const pages = q.data?.pages;
  const total = pages ? pages[pages.length - 1].page.total : null;

  const openCustomer = useCallback((c: CustomerListItem) => router.push(`/customer/${c.id}`), [router]);
  const renderItem = useCallback(({ item }: { item: CustomerListItem }) => <CustomerCard customer={item} onPress={openCustomer} />, [openCustomer]);
  const onRefresh = async () => { setPulling(true); try { await q.refetch(); } finally { setPulling(false); } };
  const onEnd = () => { if (q.hasNextPage && !q.isFetchingNextPage && !q.isFetchNextPageError) void q.fetchNextPage(); };

  let body;
  if (q.isPending) body = <Skeleton />;
  else if (q.isError && !q.data) body = <ErrorState message={err?.message ?? t('Something went wrong. Try again.')} onRetry={() => void q.refetch()} />;
  else body = (
    <FlatList
      data={customers}
      keyExtractor={(c) => String(c.id)}
      renderItem={renderItem}
      contentContainerStyle={s.list}
      style={q.isPlaceholderData ? s.dim : undefined}
      keyboardShouldPersistTaps="handled"
      keyboardDismissMode="on-drag"
      onEndReached={onEnd}
      onEndReachedThreshold={0.5}
      refreshControl={<RefreshControl refreshing={pulling} onRefresh={onRefresh} tintColor={color.cloth} colors={[color.cloth]} />}
      ListEmptyComponent={<Text style={s.empty}>{search ? t('No customers match') : t('No customers yet')}</Text>}
      ListFooterComponent={
        q.isFetchingNextPage ? <ActivityIndicator style={s.footer} color={color.cloth} />
          : q.isFetchNextPageError ? <Pressable style={s.retry} onPress={() => void q.fetchNextPage()} accessibilityRole="button" accessibilityLabel={t('Retry loading more customers')}><Text style={s.retryText}>{t('Could not load more. Tap to retry')}</Text></Pressable>
          : null
      }
    />
  );

  return (
    <View style={s.page}>
      <ScreenHeader title={t('Customers')} sub={total === null ? undefined : `${total} ${total === 1 ? t('customer') : t('customers')}`}>
        <View style={s.searchRow}>
          <TextInput
            style={s.search}
            value={input}
            onChangeText={setInput}
            maxLength={100}
            placeholder={t('Search name, mobile or code')}
            placeholderTextColor="#a8a29e"
            autoCapitalize="none"
            autoCorrect={false}
            returnKeyType="search"
            clearButtonMode="while-editing"
            accessibilityLabel={t('Search customers by name, mobile or code')}
          />
          {canAdd ? (
            <Pressable style={s.addBtn} onPress={() => router.push('/customer/new')} accessibilityRole="button" accessibilityLabel={t('Add customer')}>
              <Text style={s.addText}>+ {t('Add')}</Text>
            </Pressable>
          ) : null}
        </View>
      </ScreenHeader>
      {q.isError && q.data ? (
        <View style={[s.banner, offline ? s.bannerCalm : s.bannerError]} accessibilityRole="alert">
          <Text style={[s.bannerText, { color: offline ? color.warn : color.danger }]}>
            {offline ? t('You are offline. Showing the last loaded customers.') : err?.message ?? t('Something went wrong. Try again.')}
          </Text>
          {offline ? null : <Pressable onPress={() => void q.refetch()} style={s.bannerBtn} accessibilityRole="button" accessibilityLabel={t('Retry')}><Text style={s.retryText}>{t('Retry')}</Text></Pressable>}
        </View>
      ) : null}
      {body}
    </View>
  );
}

function Skeleton() {
  const t = useT();
  return (
    <View style={s.list} accessibilityLabel={t('Loading customers')}>
      {[0, 1, 2, 3, 4, 5, 6].map((i) => (
        <View key={i} style={[s.skelCard, s.skelRow]}>
          <View style={s.skelAvatar} />
          <View style={{ flex: 1 }}>
            <View style={[s.bar, { width: '55%' }]} />
            <View style={[s.bar, { width: '35%', marginTop: space.sm }]} />
          </View>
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
  searchRow: { marginTop: space.md, flexDirection: 'row', alignItems: 'center', gap: space.sm },
  addBtn: { minHeight: touch, paddingHorizontal: space.md, borderRadius: radius.md, backgroundColor: color.card, justifyContent: 'center' },
  addText: { color: color.cloth, fontSize: font.body, fontWeight: '700' },
  search: { flex: 1, backgroundColor: color.card, borderRadius: radius.md, paddingHorizontal: space.md, minHeight: touch, fontSize: font.body, color: color.ink },
  list: { padding: space.md, paddingTop: space.md, gap: space.md },
  dim: { opacity: 0.6 },
  empty: { color: color.soft, fontSize: font.body, textAlign: 'center', paddingVertical: space.xl },
  footer: { paddingVertical: space.md },
  banner: { margin: space.md, marginBottom: 0, borderRadius: radius.md, paddingHorizontal: space.md, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm, minHeight: touch },
  bannerCalm: { backgroundColor: color.warnBg }, bannerError: { backgroundColor: color.dangerBg },
  bannerText: { flex: 1, fontSize: font.small, fontWeight: '600', paddingVertical: space.sm },
  bannerBtn: { minHeight: touch, justifyContent: 'center', paddingHorizontal: space.sm },
  retry: { minHeight: touch, alignItems: 'center', justifyContent: 'center' },
  retryText: { color: color.cloth, fontSize: font.small, fontWeight: '700' },
  skelCard: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md },
  skelRow: { flexDirection: 'row', alignItems: 'center', gap: space.md },
  skelAvatar: { width: 44, height: 44, borderRadius: 22, backgroundColor: '#ece7e1' },
  bar: { height: 14, borderRadius: 7, backgroundColor: '#ece7e1' },
  center: { flex: 1, alignItems: 'center', justifyContent: 'center', padding: space.lg, gap: space.md },
  errorText: { color: color.danger, fontSize: font.body, textAlign: 'center' },
  retryBtn: { minHeight: touch, paddingHorizontal: space.lg, borderRadius: radius.md, backgroundColor: color.cloth, justifyContent: 'center' },
  retryBtnText: { color: color.onCloth, fontSize: font.body, fontWeight: '700' },
});
