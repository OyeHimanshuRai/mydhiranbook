import { useQuery, useQueryClient } from '@tanstack/react-query';
import { usePathname } from 'expo-router';
import { useEffect, useState } from 'react';
import { AppState, View } from 'react-native';
import { Sheet } from './actions/SheetShell';
import { api } from './api';
import { useAppLock } from './appLock';
import { useAuth } from './auth';
import { fetchNotices, NoticeGroups, NOTICES_KEY, useOpenNotice } from './NoticeRow';
import { space } from './theme';

/**
 * Today's notices, shown by themselves on the first open of the day, as the web does: only if the shop left the card on, something
 * needs attention and this person has not seen it today (on the web or the phone). Never over the app lock or a stale cached list.
 */
export function NoticePopup() {
  const { profile } = useAuth();
  const { locked } = useAppLock();
  const cache = useQueryClient();
  const path = usePathname();
  const openNotice = useOpenNotice();
  const [shown, setShown] = useState(false);
  const q = useQuery({ queryKey: NOTICES_KEY, queryFn: fetchNotices, enabled: profile?.access === 'ok' });
  const { data, refetch } = q;
  const due = q.isFetchedAfterMount && !q.isError && !!data?.popup && data.unseen && data.total > 0 && !locked && path !== '/notices';

  // Left running overnight: ask again when the app comes back, so the new day's card shows.
  useEffect(() => {
    if (profile?.access !== 'ok') return;
    const sub = AppState.addEventListener('change', (s) => { if (s === 'active') void refetch(); });
    return () => sub.remove();
  }, [profile?.access, refetch]);

  // Latched: telling the server it was seen turns `unseen` off, the card stays until it is closed.
  useEffect(() => {
    if (!due) return;
    setShown(true);
    api('/notices/seen', { method: 'POST' }).then(() => cache.invalidateQueries({ queryKey: NOTICES_KEY })).catch(() => {});
  }, [due, cache]);

  if (!shown || locked || !data) return null;
  return (
    <Sheet title="Needs your attention" pending={false} onClose={() => setShown(false)}>
      <View style={{ gap: space.md }}>
        <NoticeGroups lines={data.lines} onPress={(n) => { setShown(false); openNotice(n); }} />
      </View>
    </Sheet>
  );
}
