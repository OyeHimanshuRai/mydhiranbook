import { QueryClient, QueryClientProvider, useQueryClient } from '@tanstack/react-query';
import { Stack, useRouter, useSegments } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { useEffect } from 'react';
import { ActivityIndicator, View } from 'react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { AuthProvider, useAuth } from '../src/auth';
import { color } from '../src/theme';

const queryClient = new QueryClient({ defaultOptions: { queries: { retry: 1, staleTime: 30_000 } } });

function Gate() {
  const { ready, profile } = useAuth();
  const segments = useSegments();
  const router = useRouter();
  const cache = useQueryClient();
  useEffect(() => {
    if (!ready) return;
    const onLogin = segments[0] === 'login';
    if (!profile && !onLogin) router.replace('/login');
    else if (profile && onLogin) router.replace('/loans');
  }, [ready, profile, segments]);
  // Signed out: drop cached shop data so the next sign-in never sees it.
  useEffect(() => { if (ready && !profile) cache.clear(); }, [ready, profile, cache]);
  if (!ready) return <View style={{ flex: 1, justifyContent: 'center', backgroundColor: color.paper }}><ActivityIndicator color={color.cloth} /></View>;
  return <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: color.paper } }} />;
}

export default function Root() {
  return (
    <SafeAreaProvider>
      <QueryClientProvider client={queryClient}>
        <AuthProvider><StatusBar style="light" /><Gate /></AuthProvider>
      </QueryClientProvider>
    </SafeAreaProvider>
  );
}
