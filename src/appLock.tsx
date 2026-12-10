import * as LocalAuthentication from 'expo-local-authentication';
import { createContext, ReactNode, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { AppState, Modal, Pressable, StyleSheet, Text, View } from 'react-native';
import { useAuth } from './auth';
import { t, useT } from './i18n';
import { getPref, setPref } from './session';
import { color, font, radius, space, touch } from './theme';

const PREF = 'mdb_applock';
const LOCK_AFTER_MS = 60_000;

type Lock = { enabled: boolean; locked: boolean; setEnabled: (on: boolean) => Promise<string | null> };
const Ctx = createContext<Lock>({ enabled: false, locked: false, setEnabled: async () => t('App lock is not available.') });
export const useAppLock = () => useContext(Ctx);

const unlock = async () => (await LocalAuthentication.authenticateAsync({ promptMessage: t('Unlock MyDhiranBook'), cancelLabel: t('Cancel') })).success;

/**
 * Optional fingerprint / face / device-PIN lock. When on: locked at app start and after 60 s in the background. While locked the app tree is
 * not drawn (display none, so it keeps its state) and the lock itself is a Modal, which also covers any sheet that was open.
 */
export function AppLockProvider({ children }: { children: ReactNode }) {
  const { profile } = useAuth();
  useT();
  const [loaded, setLoaded] = useState(false);
  const [enabled, setOn] = useState(false);
  const [locked, setLocked] = useState(false);
  const leftAt = useRef<number | null>(null);
  const asking = useRef(false);
  const signedIn = !!profile;
  const shown = signedIn && enabled && locked;

  useEffect(() => {
    getPref(PREF).then((v) => { setOn(v === '1'); setLocked(v === '1'); }).catch(() => {}).finally(() => setLoaded(true));
  }, []);

  useEffect(() => {
    if (!enabled) return;
    const sub = AppState.addEventListener('change', (s) => {
      if (s === 'background') leftAt.current = Date.now();
      else if (s === 'active') {
        if (leftAt.current !== null && Date.now() - leftAt.current >= LOCK_AFTER_MS) setLocked(true);
        leftAt.current = null;
      }
    });
    return () => sub.remove();
  }, [enabled]);

  // Signed out: nothing to protect; the next sign-in (password) starts unlocked.
  useEffect(() => { if (!signedIn) setLocked(false); }, [signedIn]);

  const ask = useCallback(async () => {
    if (asking.current) return;
    asking.current = true;
    try { if (await unlock()) setLocked(false); } catch { /* stays locked; the button tries again */ } finally { asking.current = false; }
  }, []);
  useEffect(() => { if (shown) void ask(); }, [shown, ask]);

  /** Turns the lock on (after one successful unlock, so a phone without a screen lock can never lock the owner out) or off. Returns a message when it cannot. */
  const setEnabled = useCallback(async (on: boolean): Promise<string | null> => {
    if (on) {
      try {
        const level = (await LocalAuthentication.hasHardwareAsync()) ? await LocalAuthentication.getEnrolledLevelAsync() : LocalAuthentication.SecurityLevel.NONE;
        if (level === LocalAuthentication.SecurityLevel.NONE) return t('Set up a fingerprint, face or screen lock (PIN, pattern) in your phone settings first.');
        if (!(await unlock())) return t('Not unlocked, so the lock stays off.');
      } catch { return t('App lock is not available on this device.'); }
    }
    await setPref(PREF, on ? '1' : '0');
    setOn(on);
    setLocked(false);
    return null;
  }, []);

  if (!loaded) return <View style={s.fill} />;
  return (
    <Ctx.Provider value={{ enabled, locked: shown, setEnabled }}>
      <View style={[s.fill, shown && s.hidden]}>{children}</View>
      <Modal visible={shown} animationType="none" statusBarTranslucent onRequestClose={() => {}}>
        <View style={s.lock} accessibilityViewIsModal>
          <Text style={s.title} accessibilityRole="header">{t('MyDhiranBook is locked')}</Text>
          <Text style={s.sub}>{t('Unlock with your fingerprint, face or phone PIN.')}</Text>
          <Pressable style={s.btn} onPress={() => void ask()} accessibilityRole="button" accessibilityLabel={t('Unlock')}><Text style={s.btnText}>{t('Unlock')}</Text></Pressable>
        </View>
      </Modal>
    </Ctx.Provider>
  );
}

const s = StyleSheet.create({
  fill: { flex: 1, backgroundColor: color.paper },
  hidden: { display: 'none' },
  lock: { flex: 1, backgroundColor: color.paper, alignItems: 'center', justifyContent: 'center', padding: space.lg, gap: space.md },
  title: { color: color.ink, fontSize: font.title, fontWeight: '700', textAlign: 'center' },
  sub: { color: color.soft, fontSize: font.body, textAlign: 'center' },
  btn: { minHeight: touch, minWidth: 160, borderRadius: radius.md, backgroundColor: color.cloth, alignItems: 'center', justifyContent: 'center', paddingHorizontal: space.lg },
  btnText: { color: color.onCloth, fontSize: font.body, fontWeight: '600' },
});
