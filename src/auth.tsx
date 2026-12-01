import { createContext, ReactNode, useCallback, useContext, useEffect, useState } from 'react';
import { api, ApiError, loginRequest, Profile } from './api';
import { clearToken, getToken, saveToken } from './session';

type State = { ready: boolean; profile: Profile | null; signIn: (identity: string, password: string) => Promise<void>; signOut: () => Promise<void>; refresh: () => Promise<void> };
const Ctx = createContext<State>(null as unknown as State);
export const useAuth = () => useContext(Ctx);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [ready, setReady] = useState(false);
  const [profile, setProfile] = useState<Profile | null>(null);

  const refresh = useCallback(async () => {
    if (!(await getToken())) { setProfile(null); return; }
    try { setProfile(await api<Profile>('/me')); }
    catch (e) { if (e instanceof ApiError && (e.status === 401 || e.code === 'session_revoked')) { await clearToken(); setProfile(null); } else throw e; }
  }, []);

  useEffect(() => { refresh().catch(() => {}).finally(() => setReady(true)); }, [refresh]);

  const signIn = async (identity: string, password: string) => {
    const r = await loginRequest(identity, password);
    await saveToken(r.token);
    setProfile({ user: r.user, shop: r.shop, access: r.access, permissions: r.permissions });
  };
  const signOut = async () => { try { await api('/auth/logout', { method: 'POST' }); } catch { /* token is dropped either way */ } await clearToken(); setProfile(null); };

  return <Ctx.Provider value={{ ready, profile, signIn, signOut, refresh }}>{children}</Ctx.Provider>;
}
