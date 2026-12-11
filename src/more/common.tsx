import { UseQueryResult } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { ReactNode, useEffect } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';
import { AppBarFilter, AppBarSearch } from '../AppBar';
import { BtnContent, IconBtn } from '../BtnContent';
import { ApiError, cachedNote, isNetworkError } from '../api';
import { useAuth } from '../auth';
import { useT } from '../i18n';
import { color, font, radius, space, touch, readable } from '../theme';
import { GateCard, ScreenHeader, useGate } from '../ui';

export const asApiError = (e: unknown) => (e instanceof ApiError ? e : null);

/** A 4xx answer is final (retrying cannot change it); only network trouble and 5xx are retried once. */
export const retryOnce = (count: number, e: Error) => count < 1 && !(e instanceof ApiError && e.status >= 400 && e.status < 500);

/** The server said this phone's session is gone: sign out, as every other screen does. */
export function useSessionGuard(err: ApiError | null) {
  const { signOut } = useAuth();
  useEffect(() => {
    if (err && (err.status === 401 || err.code === 'session_revoked')) void signOut();
  }, [err, signOut]);
}

/** A More sub-screen: shop-coloured header with a back button; shows the access gate message instead of the content when the shop is not open. */
export function Screen({ title, sub, headerExtra, search, filter, actions, children }: { title: string; sub?: string; headerExtra?: ReactNode; search?: AppBarSearch; filter?: AppBarFilter; actions?: ReactNode; children: ReactNode }) {
  const t = useT();
  const gate = useGate();
  // No back button: the system back gesture / button leaves the screen.
  return (
    <View style={s.page}>
      <ScreenHeader title={t(title)} sub={sub} search={search} filter={filter} actions={actions}>
        {headerExtra}
      </ScreenHeader>
      {gate ? <View style={s.pad}><GateCard gate={gate} /></View> : children}
    </View>
  );
}

export function Card({ title, children }: { title?: string; children: ReactNode }) {
  const t = useT();
  return (
    <View style={s.card}>
      {title ? <Text style={s.cardTitle} accessibilityRole="header">{t(title)}</Text> : null}
      {children}
    </View>
  );
}

export function KV({ label, value }: { label: string; value: string | number | null | undefined }) {
  const t = useT();
  const text = value === null || value === undefined || value === '' ? '-' : String(value);
  return (
    <View style={s.kv} accessible accessibilityLabel={`${t(label)}: ${text}`}>
      <Text style={s.kvLabel}>{t(label)}</Text>
      <Text style={s.kvValue}>{text}</Text>
    </View>
  );
}

export function Btn({ label: en, onPress, busy, disabled, ghost }: { label: string; onPress: () => void; busy?: boolean; disabled?: boolean; ghost?: boolean }) {
  const label = useT()(en);
  const off = disabled || busy;
  return (
    <Pressable
      style={({ pressed }) => [s.btn, ghost ? s.btnGhost : s.btnSolid, off && { opacity: 0.5 }, pressed && !off && { opacity: 0.8 }]}
      onPress={onPress}
      disabled={off}
      accessibilityRole="button"
      accessibilityLabel={label}
      accessibilityState={{ disabled: !!off, busy: !!busy }}
    >
      {busy ? <ActivityIndicator color={ghost ? color.cloth : color.onCloth} /> : <BtnContent en={en} label={label} tint={ghost ? color.cloth : color.onCloth} textStyle={s.btnText} />}
    </Pressable>
  );
}

export function ErrorBox({ text }: { text: string }) {
  const t = useT();
  return <View style={s.errBox} accessibilityRole="alert" accessibilityLiveRegion="assertive"><Text style={s.errText}>{t(text)}</Text></View>;
}

export function Failure({ error, onRetry }: { error: ApiError | null; onRetry: () => void }) {
  const t = useT();
  return (
    <View style={s.center}>
      <Text style={s.errorText} accessibilityRole="alert">{error?.message ?? t('Something went wrong. Try again.')}</Text>
      <IconBtn icon="refresh" label={t('Retry')} onPress={onRetry} />
    </View>
  );
}

/** Same loading / error / offline pattern as the Loans tab: spinner first, retry on failure, a calm banner when offline with older data on screen. */
export function QueryBody<T>({ q, children }: { q: UseQueryResult<T, Error>; children: (data: T) => ReactNode }) {
  const err = asApiError(q.error);
  const t = useT();
  useSessionGuard(err);
  if (q.isPending) return <ActivityIndicator style={s.spinner} color={color.cloth} accessibilityLabel={t('Loading')} />;
  if (q.data === undefined) return <Failure error={err} onRetry={() => void q.refetch()} />;
  return (
    <>
      {q.isError ? <Banner err={err} updatedAt={q.dataUpdatedAt} onRetry={() => void q.refetch()} /> : null}
      {children(q.data)}
    </>
  );
}

export function Banner({ err, onRetry, updatedAt = 0 }: { err: ApiError | null; onRetry: () => void; updatedAt?: number }) {
  const t = useT();
  const offline = isNetworkError(err);
  const noNet = err?.code === 'no_network' || err?.code === 'offline'; // a retry only helps once the phone is back online
  return (
    <View style={[s.banner, offline ? s.bannerCalm : s.bannerError]} accessibilityRole="alert">
      <Text style={[s.bannerText, { color: offline ? color.warn : color.danger }]}>{cachedNote(err, t('You are offline. Showing what was loaded last.'), t('Showing what was loaded last.'), updatedAt)}</Text>
      {noNet ? null : <IconBtn icon="refresh" label={t('Retry')} plain onPress={onRetry} />}
    </View>
  );
}

export function Chip({ label: en, selected, onPress }: { label: string; selected: boolean; onPress: () => void }) {
  const label = useT()(en);
  return (
    <Pressable style={[s.chip, selected && s.chipOn]} onPress={onPress} accessibilityRole="button" accessibilityLabel={label} accessibilityState={{ selected }}>
      <Text style={[s.chipText, selected && s.chipTextOn]}>{label}</Text>
    </Pressable>
  );
}

/** "2027-03-12" -> "12 Mar 2027" (by hand, so the day never shifts with the phone's timezone). */
export function day(iso: string | null | undefined): string {
  if (!iso) return '-';
  const [y, m, d] = iso.slice(0, 10).split('-').map(Number);
  return y && m && d ? new Date(y, m - 1, d).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' }) : '-';
}

export const ui = StyleSheet.create({
  body: { ...readable, padding: space.md, gap: space.md },
  list: { ...readable, padding: space.md, paddingTop: space.sm, gap: space.md },
  chips: { paddingHorizontal: space.md, alignItems: 'center', gap: space.sm },
  chipScroll: { flexGrow: 0, flexShrink: 0, height: touch + space.md },
  empty: { color: color.soft, fontSize: font.body, textAlign: 'center', paddingVertical: space.xl },
  input: { minHeight: touch, borderWidth: 1, borderColor: color.line, borderRadius: radius.md, paddingHorizontal: space.md, fontSize: font.body, color: color.ink, backgroundColor: color.paper },
  inputBad: { borderColor: color.danger },
  label: { color: color.soft, fontSize: font.small, fontWeight: '500', marginBottom: space.xs },
  hint: { color: color.soft, fontSize: font.small, lineHeight: 18 },
  row: { flexDirection: 'row', gap: space.sm },
});

const s = StyleSheet.create({
  page: { flex: 1, backgroundColor: color.paper },
  pad: { padding: space.md },
  back: { minHeight: touch, justifyContent: 'center', alignSelf: 'flex-start' },
  backText: { color: color.onClothSoft, fontSize: font.body, fontWeight: '500' },
  card: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md, gap: space.sm },
  cardTitle: { color: color.ink, fontSize: font.body + 1, fontWeight: '600' },
  kv: { flexDirection: 'row', justifyContent: 'space-between', gap: space.md },
  kvLabel: { color: color.soft, fontSize: font.small, flexShrink: 1 },
  kvValue: { color: color.ink, fontSize: font.small, fontWeight: '600', textAlign: 'right', flexShrink: 1 },
  btn: { minHeight: touch, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center', paddingHorizontal: space.lg },
  btnSolid: { backgroundColor: color.cloth },
  btnGhost: { backgroundColor: color.card, borderWidth: 1, borderColor: color.cloth },
  btnText: { color: color.onCloth, fontSize: font.body, fontWeight: '600' },
  errBox: { backgroundColor: color.dangerBg, borderRadius: radius.md, padding: space.md },
  errText: { color: color.danger, fontSize: font.body, fontWeight: '500' },
  center: { alignItems: 'center', justifyContent: 'center', padding: space.lg, gap: space.md },
  errorText: { color: color.danger, fontSize: font.body, textAlign: 'center' },
  spinner: { marginVertical: space.xl },
  banner: { marginHorizontal: space.md, marginTop: space.sm, borderRadius: radius.md, paddingHorizontal: space.md, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm, minHeight: touch },
  bannerCalm: { backgroundColor: color.warnBg }, bannerError: { backgroundColor: color.dangerBg },
  bannerText: { flex: 1, fontSize: font.small, fontWeight: '500', paddingVertical: space.sm },
  chip: { minHeight: touch, paddingHorizontal: space.md, borderRadius: touch / 2, borderWidth: 1, borderColor: color.line, backgroundColor: color.card, justifyContent: 'center' },
  chipOn: { backgroundColor: color.cloth, borderColor: color.cloth },
  chipText: { color: color.ink, fontSize: font.small, fontWeight: '500' },
  chipTextOn: { color: color.onCloth },
});
