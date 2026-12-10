import { createContext, ReactNode, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { AppState } from 'react-native';
import { api, ApiError, loginRequest, onAccessDenied, Profile } from './api';
import { registerPush, unregisterPush } from './push';
import { clearToken, getPref, getToken, saveDeviceToken, saveToken, setPref } from './session';

type State = { ready: boolean; profile: Profile | null; signIn: (identity: string, password: string) => Promise<void>; signOut: () => Promise<void>; deleteAccount: (password: string) => Promise<void>; refresh: () => Promise<void> };
const Ctx = createContext<State>(null as unknown as State);
export const useAuth = () => useContext(Ctx);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [ready, setReady] = useState(false);
  const [profile, setProfile] = useState<Profile | null>(null);
  const inflight = useRef<Promise<void> | null>(null);

  const refresh = useCallback(() => {
    if (inflight.current) return inflight.current;
    const run = (async () => {
      if (!(await getToken())) { setProfile(null); return; }
      try {
        const p = await api<Profile>('/me');
        setProfile(p);
        void setPref('mdb_profile', JSON.stringify(p)).catch(() => {}); // kept so an offline cold start can still open the cached screens
      } catch (e) {
        if (e instanceof ApiError && (e.status === 401 || e.code === 'session_revoked')) { await clearToken(); setProfile(null); return; }
        if (e instanceof ApiError && e.code === 'offline') { // no network: reuse the last profile the server gave this phone (the server still checks every call)
          try { const c = await getPref('mdb_profile'); if (c) { setProfile(JSON.parse(c) as Profile); return; } } catch { /* fall through */ }
        }
        throw e;
      }
    })().finally(() => { inflight.current = null; });
    inflight.current = run;
    return run;
  }, []);

  useEffect(() => { refresh().catch(() => {}).finally(() => setReady(true)); }, [refresh]);
  useEffect(() => onAccessDenied(() => { refresh().catch(() => {}); }), [refresh]);
  useEffect(() => {
    const sub = AppState.addEventListener('change', (next) => {
      if (next === 'active') refresh().catch(() => {});
    });
    return () => sub.remove();
  }, [refresh]);
  // Once per person per app start / sign-in: ask for notification permission and give the server this phone's push token.
  const pushUser = profile?.access === 'ok' ? profile.user.id : null;
  useEffect(() => { if (pushUser !== null) void registerPush(); }, [pushUser]);

  const signIn = async (identity: string, password: string) => {
    const r = await loginRequest(identity, password);
    await Promise.all([
      saveToken(r.token),
      saveDeviceToken(identity, r.device_token),
      r.user.email ? saveDeviceToken(r.user.email, r.device_token) : Promise.resolve(),
      r.user.mobile ? saveDeviceToken(r.user.mobile, r.device_token) : Promise.resolve(),
    ]);
    const p: Profile = { user: r.user, shop: r.shop, access: r.access, access_detail: r.access_detail ?? null, permissions: r.permissions };
    setProfile(p);
    void setPref('mdb_profile', JSON.stringify(p)).catch(() => {});
  };
  const signOut = async () => { await unregisterPush(); try { await api('/auth/logout', { method: 'POST' }); } catch { /* token is dropped either way */ } await clearToken(); setProfile(null); };

  // The server ends every session and token of this person; this phone then drops its token and profile, and the Gate wipes the offline cache and its key.
  const deleteAccount = async (password: string) => { await api('/account/delete', { method: 'POST', body: { password } }); await clearToken(); setProfile(null); };

  return <Ctx.Provider value={{ ready, profile, signIn, signOut, deleteAccount, refresh }}>{children}</Ctx.Provider>;
}
