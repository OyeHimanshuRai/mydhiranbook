import AsyncStorage from '@react-native-async-storage/async-storage';
import { Ionicons } from '@expo/vector-icons';
import { QueryClient, useIsRestoring, useQueryClient } from '@tanstack/react-query';
import { PersistedClient, Persister, PersistQueryClientProvider } from '@tanstack/react-query-persist-client';
import { Stack, useRouter, useSegments } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { ReactNode, useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';
import { SafeAreaInsetsContext, SafeAreaProvider, useSafeAreaInsets } from 'react-native-safe-area-context';
import { APP_VERSION } from '../src/api';
import { AppLockProvider } from '../src/appLock';
import { AuthProvider, useAuth } from '../src/auth';
import { encStore } from '../src/cacheStore';
import { dropPreviousShare } from '../src/documents/shareDocument';
dropPreviousShare(); // a crash or restart never leaves an old shared PDF or CSV behind
import { useT } from '../src/i18n';
import { useOnline, wireQueryOnline } from '../src/network';
import { usePushTap } from '../src/push';
import { getToken } from '../src/session';
import { color, font, radius, space, touch } from '../src/theme';

// A screen opened by a link (not by tapping through the app) still has the tabs under it, so back goes to Loans instead of closing the app.
export const unstable_settings = { anchor: '(tabs)' };

const WEEK = 7 * 24 * 60 * 60 * 1000;
const queryClient = new QueryClient({ defaultOptions: { queries: { retry: 1, staleTime: 30_000, gcTime: WEEK } } });
wireQueryOnline(); // queries pause while the phone has no internet and refetch when it is back

// Offline cache. AES-256-GCM encrypted at rest (src/cacheStore.ts: ciphertext in AsyncStorage, the random key in SecureStore, deleted on every wipe).
// Only lists and details of loans and customers and the notices; reports, KYC, attachments and documents are never written to disk.
const CACHE_KEY = 'mdb_query_cache';
const OWNER_KEY = 'mdb_query_cache_owner'; // user id the saved cache belongs to
const KEEP = new Set(['loans', 'loan', 'customers', 'customer', 'notices']);
const NEVER = /kyc|report|attachment|document/i;
let persistAllowed = false; // false while signed out or before the saved cache was checked against the signed-in person
let pending: PersistedClient | null = null;
let timer: ReturnType<typeof setTimeout> | null = null;

const persister: Persister = {
  persistClient: (client) => {
    if (!persistAllowed) return;
    pending = client;
    timer ??= setTimeout(() => {
      timer = null;
      if (persistAllowed && pending) encStore.set(CACHE_KEY, JSON.stringify(pending)).catch(() => {});
    }, 1000);
  },
  restoreClient: async () => {
    const text = await encStore.get(CACHE_KEY);
    return text ? (JSON.parse(text) as PersistedClient) : undefined;
  },
  removeClient: async () => { await wipeSaved(); },
};

async function wipeSaved() {
  persistAllowed = false;
  pending = null;
  if (timer) { clearTimeout(timer); timer = null; }
  dropPreviousShare(); // a shared PDF or CSV can hold customer data
  await encStore.wipe([CACHE_KEY, OWNER_KEY]);
}

const persistOptions = {
  persister, maxAge: WEEK, buster: APP_VERSION,
  dehydrateOptions: {
    shouldDehydrateQuery: (q: { queryKey: readonly unknown[]; state: { status: string } }) =>
      persistAllowed && q.state.status === 'success' && KEEP.has(String(q.queryKey[0])) && !NEVER.test(JSON.stringify(q.queryKey)),
    shouldDehydrateMutation: () => false, // a paused payment must never be written to disk
  },
};

/** Full-screen stop with one button: the app is too old (HTTP 426) or the profile could not be loaded and none is saved. Never a bounce to login. */
function Blocked({ title, text, button, onPress }: { title: string; text: string; button: string; onPress: () => Promise<void> }) {
  const t = useT();
  const [busy, setBusy] = useState(false);
  return (
    <View style={s.blocked} accessibilityRole="alert">
      <Text style={s.blockedTitle}>{t(title)}</Text>
      <Text style={s.blockedText}>{t(text)}</Text>
      <Pressable style={[s.blockedBtn, busy && { opacity: 0.5 }]} disabled={busy} accessibilityRole="button" accessibilityLabel={t(button)} onPress={() => { setBusy(true); onPress().catch(() => {}).finally(() => setBusy(false)); }}>
        <Text style={s.blockedBtnText}>{t(button)}</Text>
      </Pressable>
    </View>
  );
}

function Gate() {
  const { ready, profile, updateRequired, loadFailed, refresh } = useAuth();
  const restoring = useIsRestoring();
  const segments = useSegments();
  const router = useRouter();
  const cache = useQueryClient();
  const uid = profile?.user.id ?? null;
  const [verified, setVerified] = useState<number | null>(null); // the person whose saved cache was checked
  const ok = ready && !restoring && (uid === null || verified === uid);
  usePushTap(!!profile && ok);

  // Signed out (sign-out, revoked session, 401): drop everything cached, in memory and on disk. A different person signing in on this phone
  // never sees the previous person's saved cache either.
  useEffect(() => {
    if (!ready || restoring) return;
    let live = true;
    (async () => {
      if (uid === null) {
        persistAllowed = false;
        // A token still stored means we only failed to reach the server (offline start): keep the cache for the next sign-in check.
        if (!(await getToken().catch(() => null))) { cache.clear(); await wipeSaved(); }
        if (live) setVerified(null);
        return;
      }
      const owner = await AsyncStorage.getItem(OWNER_KEY).catch(() => null);
      if (owner !== String(uid)) {
        cache.clear();
        await wipeSaved();
        await AsyncStorage.setItem(OWNER_KEY, String(uid)).catch(() => {});
      }
      if (live) { persistAllowed = true; setVerified(uid); }
    })();
    return () => { live = false; };
  }, [ready, restoring, uid, cache]);

  useEffect(() => {
    if (!ok) return;
    const onLogin = segments[0] === 'login';
    if (!profile && !onLogin && !loadFailed) router.replace('/login');
    else if (profile && onLogin) router.replace('/loans');
  }, [ok, profile, segments, loadFailed]);

  if (!ok) return <View style={{ flex: 1, justifyContent: 'center', backgroundColor: color.paper }}><ActivityIndicator color={color.cloth} /></View>;
  if (updateRequired) return <Blocked title="Please update the app" text="This version of MyDhiranBook is too old to work with the server. Update the app from the store, then open it again." button="Check again" onPress={refresh} />;
  if (!profile && loadFailed) return <Blocked title="Could not reach the server" text="You are still signed in. Check your internet connection and try again." button="Try again" onPress={refresh} />;
  return <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: color.paper } }} />;
}

/** App-wide offline notice, part of the layout (never over a screen), under the status bar. Screens below it drop their own top inset while it shows. */
function OfflineFrame({ children }: { children: ReactNode }) {
  const t = useT();
  const online = useOnline();
  const { profile } = useAuth();
  const insets = useSafeAreaInsets();
  return (
    <View style={{ flex: 1 }}>
      <StatusBar style={online ? 'light' : 'dark'} />
      {online ? null : (
        <View style={[s.offline, { paddingTop: insets.top + space.sm }]} accessibilityRole="alert" accessibilityLiveRegion="polite">
          <Ionicons name="cloud-offline-outline" size={22} color={color.warn} />
          <View style={{ flex: 1 }}>
            <Text style={s.offlineTitle}>{t('You are offline')}</Text>
            <Text style={s.offlineText}>{profile ? t('No internet connection. Showing saved data; changes cannot be saved until you are back online.') : t('No internet connection.')}</Text>
          </View>
        </View>
      )}
      <SafeAreaInsetsContext.Provider value={online ? insets : { ...insets, top: 0 }}>{children}</SafeAreaInsetsContext.Provider>
    </View>
  );
}

const s = StyleSheet.create({
  offline: { flexDirection: 'row', alignItems: 'center', gap: space.sm, paddingHorizontal: space.md, paddingBottom: space.sm, backgroundColor: color.warnBg },
  offlineTitle: { color: color.warn, fontSize: font.body, fontWeight: '700' },
  offlineText: { color: color.warn, fontSize: font.small },
  blocked: { flex: 1, justifyContent: 'center', gap: space.md, padding: space.lg, backgroundColor: color.paper },
  blockedTitle: { color: color.ink, fontSize: font.title, fontWeight: '600' },
  blockedText: { color: color.ink, fontSize: font.body },
  blockedBtn: { minHeight: touch, alignItems: 'center', justifyContent: 'center', borderRadius: radius.md, backgroundColor: color.cloth },
  blockedBtnText: { color: color.onCloth, fontSize: font.body, fontWeight: '600' },
});

export default function Root() {
  return (
    <SafeAreaProvider>
      <PersistQueryClientProvider client={queryClient} persistOptions={persistOptions}>
        <AuthProvider><AppLockProvider><OfflineFrame><Gate /></OfflineFrame></AppLockProvider></AuthProvider>
      </PersistQueryClientProvider>
    </SafeAreaProvider>
  );
}
