import Constants from 'expo-constants';
import * as Device from 'expo-device';
import type * as NotificationsApi from 'expo-notifications';
import { useRouter } from 'expo-router';
import { useEffect, useRef } from 'react';
import { Platform } from 'react-native';
import { api } from './api';
import { t } from './i18n';

// Expo Go (Android) dropped push and logs an error just for loading expo-notifications, so there it is never loaded.
const native = Platform.OS !== 'web' && Constants.appOwnership !== 'expo';
const Notifications: typeof NotificationsApi = native ? require('expo-notifications') : (null as never);

// A push that arrives while the app is open still shows as a banner.
if (native) {
  Notifications.setNotificationHandler({
    handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: false, shouldSetBadge: false }),
  });
}

/** Ask permission and give the server this phone's Expo push token. Quietly does nothing where push is unavailable (simulator, Expo Go, denied). */
export async function registerPush(): Promise<void> {
  try {
    if (!native || !Device.isDevice) return;
    // The Android channel must exist before the permission prompt (Android 13+).
    if (Platform.OS === 'android') await Notifications.setNotificationChannelAsync('default', { name: t('Daily notices'), importance: Notifications.AndroidImportance.DEFAULT });
    let { status } = await Notifications.getPermissionsAsync();
    if (status !== 'granted') status = (await Notifications.requestPermissionsAsync()).status;
    if (status !== 'granted') return;
    const projectId = Constants.expoConfig?.extra?.eas?.projectId ?? Constants.easConfig?.projectId;
    const { data } = await Notifications.getExpoPushTokenAsync(projectId ? { projectId } : undefined);
    await api('/devices/push-token', { method: 'POST', body: { token: data } });
  } catch { /* push is a convenience: never block the app */ }
}

/** Tell the server to stop pushing to this phone (call while the token is still valid). */
export async function unregisterPush(): Promise<void> {
  try { await api('/devices/push-token', { method: 'DELETE' }); } catch { /* sign-out also clears it server-side */ }
}

/** Tapping the daily notices push opens the Notices tab (also when the tap is what started the app). */
export function usePushTap(signedIn: boolean): void {
  const router = useRouter();
  const handled = useRef<string | null>(null);
  useEffect(() => {
    if (!native || !signedIn) return;
    const open = (r: NotificationsApi.NotificationResponse | null) => {
      if (!r || r.actionIdentifier !== Notifications.DEFAULT_ACTION_IDENTIFIER) return;
      if (r.notification.request.content.data?.screen !== 'notices') return;
      const id = r.notification.request.identifier;
      if (handled.current === id) return;
      handled.current = id;
      router.push('/notices');
    };
    open(Notifications.getLastNotificationResponse());
    const sub = Notifications.addNotificationResponseReceivedListener(open);
    return () => sub.remove();
  }, [signedIn, router]);
}
