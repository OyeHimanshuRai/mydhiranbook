import AsyncStorage from '@react-native-async-storage/async-storage';
import { QueryClient, useIsRestoring, useQueryClient } from '@tanstack/react-query';
import { PersistedClient, Persister, PersistQueryClientProvider } from '@tanstack/react-query-persist-client';
import { Stack, useRouter, useSegments } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { useEffect, useState } from 'react';
import { ActivityIndicator, View } from 'react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { APP_VERSION } from '../src/api';
import { AppLockProvider } from '../src/appLock';
import { AuthProvider, useAuth } from '../src/auth';
import { encStore } from '../src/cacheStore';
import { usePushTap } from '../src/push';
import { getToken } from '../src/session';
import { color } from '../src/theme';

// A screen opened by a link (not by tapping through the app) still has the tabs under it, so back goes to Loans instead of closing the app.
export const unstable_settings = { anchor: '(tabs)' };

const DAY = 24 * 60 * 60 * 1000;
const queryClient = new QueryClient({ defaultOptions: { queries: { retry: 1, staleTime: 30_000, gcTime: DAY } } });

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
  await encStore.wipe([CACHE_KEY, OWNER_KEY]);
}

const persistOptions = {
  persister, maxAge: DAY, buster: APP_VERSION,
  dehydrateOptions: {
    shouldDehydrateQuery: (q: { queryKey: readonly unknown[]; state: { status: string } }) =>
      persistAllowed && q.state.status === 'success' && KEEP.has(String(q.queryKey[0])) && !NEVER.test(JSON.stringify(q.queryKey)),
    shouldDehydrateMutation: () => false, // a paused payment must never be written to disk
  },
};

function Gate() {
  const { ready, profile } = useAuth();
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
    if (!profile && !onLogin) router.replace('/login');
    else if (profile && onLogin) router.replace('/loans');
  }, [ok, profile, segments]);

  if (!ok) return <View style={{ flex: 1, justifyContent: 'center', backgroundColor: color.paper }}><ActivityIndicator color={color.cloth} /></View>;
  return <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: color.paper } }} />;
}

export default function Root() {
  return (
    <SafeAreaProvider>
      <PersistQueryClientProvider client={queryClient} persistOptions={persistOptions}>
        <AuthProvider><AppLockProvider><StatusBar style="light" /><Gate /></AppLockProvider></AuthProvider>
      </PersistQueryClientProvider>
    </SafeAreaProvider>
  );
}
