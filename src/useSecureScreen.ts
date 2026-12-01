import { enableAppSwitcherProtectionAsync, usePreventScreenCapture } from 'expo-screen-capture';
import { useEffect } from 'react';
import { Platform } from 'react-native';

const on = !__DEV__ && Platform.OS !== 'web';

/** Release builds: no screenshots or screen recording of the signed-in app (Android FLAG_SECURE / iOS), and a blurred app-switcher preview on iOS. Off in development. */
export function useSecureScreen(): void {
  if (on) usePreventScreenCapture('signed-in'); // `on` never changes while the app runs, so the hook order is stable
  useEffect(() => { if (on && Platform.OS === 'ios') void enableAppSwitcherProtectionAsync(0.6).catch(() => {}); }, []);
}
