import { onlineManager } from '@tanstack/react-query';
import { addNetworkStateListener, getNetworkStateAsync, NetworkState } from 'expo-network';
import { useSyncExternalStore } from 'react';

// Offline only when the phone says so: unknown (undefined / null) counts as online, so a slow state check never blocks a save.
export const offlineState = (s: Partial<NetworkState> | null | undefined) => s?.isConnected === false || s?.isInternetReachable === false;
// Blocking sends, pausing queries and the banner use only "no network at all": Android reports isInternetReachable=false whenever its
// connectivity probe fails, which also happens on networks where the internet works. A failed request still says "No internet" via offlineState.
export const noNetwork = (s: Partial<NetworkState> | null | undefined) => s?.isConnected === false;

let isOnline = true;
const subs = new Set<() => void>();
const setOnline = (online: boolean) => { if (online !== isOnline) { isOnline = online; subs.forEach((f) => f()); } };

addNetworkStateListener((s) => setOnline(!noNetwork(s)));
getNetworkStateAsync().then((s) => setOnline(!noNetwork(s))).catch(() => {});

export const isOnlineNow = () => isOnline;

/** Re-renders when the phone goes offline / back online. */
export const useOnline = () => useSyncExternalStore((f) => { subs.add(f); return () => { subs.delete(f); }; }, isOnlineNow, isOnlineNow);

let wired = false;
/** Queries pause while offline and refetch by themselves when the phone is back online. Call once at start. */
export function wireQueryOnline() {
  if (wired) return;
  wired = true;
  onlineManager.setEventListener((set) => {
    set(isOnline);
    const sub = addNetworkStateListener((s) => set(!noNetwork(s)));
    return () => sub.remove();
  });
}
