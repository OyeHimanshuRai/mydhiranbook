import { useEffect, useState, useSyncExternalStore } from 'react';
import { ActivityIndicator, Image, ImageStyle, StyleProp, StyleSheet, Text, View } from 'react-native';
import { API, APP_VERSION, REQUEST_TIMEOUT_MS } from '../api';
import { useT } from '../i18n';
import { getToken } from '../session';
import { color, font } from '../theme';

// Evidence is private: the file is fetched with the Authorization header (never a token in a URL) and kept as a data URI in memory only.
// Nothing is written to disk and the cache is emptied whenever the signed-in token changes.
const cache = new Map<string, string>();
let cacheToken: string | null = null;
const LIMIT = 80; // customer photos now sit on every list that names a customer

function toDataUri(blob: Blob): Promise<string> {
  return new Promise((resolve, reject) => {
    const r = new FileReader();
    r.onloadend = () => (typeof r.result === 'string' ? resolve(r.result) : reject(new Error('read')));
    r.onerror = () => reject(new Error('read'));
    r.readAsDataURL(blob);
  });
}

async function load(path: string): Promise<string> {
  const token = await getToken();
  if (!token) throw new Error('signed out');
  if (token !== cacheToken) { cache.clear(); cacheToken = token; }
  const hit = cache.get(path);
  if (hit) return hit;
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), REQUEST_TIMEOUT_MS);
  let res: Response;
  try {
    res = await fetch(`${API}/api/mobile/v1${path}`, {
      headers: { Authorization: `Bearer ${token}`, Accept: 'image/*', 'X-App-Version': APP_VERSION },
      signal: controller.signal,
    });
  } finally {
    clearTimeout(timer);
  }
  if (!res.ok) throw new Error(String(res.status));
  const uri = await toDataUri(await res.blob());
  if (cache.size >= LIMIT) cache.delete(cache.keys().next().value as string);
  cache.set(path, uri);
  return uri;
}

let version = 0;
const watchers = new Set<() => void>();
const watch = (f: () => void) => { watchers.add(f); return () => { watchers.delete(f); }; };

/** Drop cached images whose path starts with `prefix`, so a replaced photo is fetched again. */
export function forgetAuthImages(prefix: string) {
  for (const key of [...cache.keys()]) if (key.startsWith(prefix)) cache.delete(key);
  version++;
  watchers.forEach((f) => f());
}

/** Data URI of a private image, or null while loading, on failure, or when there is no path. */
export function useAuthImage(path: string | null) {
  const v = useSyncExternalStore(watch, () => version);
  const [got, setGot] = useState<{ path: string; uri: string } | null>(null);
  useEffect(() => {
    if (!path) return;
    let live = true;
    load(path).then((uri) => { if (live) setGot({ path, uri }); }, () => { /* the caller keeps its placeholder */ });
    return () => { live = false; };
  }, [path, v]);
  return got && got.path === path ? got.uri : null;
}

/** An image served by the API (path is relative to /api/mobile/v1). */
export function AuthImage({ path, style, fit = 'cover' }: { path: string; style: StyleProp<ImageStyle>; fit?: 'cover' | 'contain' }) {
  const t = useT();
  const [uri, setUri] = useState<string | null>(null);
  const [failed, setFailed] = useState(false);
  useEffect(() => {
    let live = true;
    setUri(null); setFailed(false);
    load(path).then((u) => { if (live) setUri(u); }).catch(() => { if (live) setFailed(true); });
    return () => { live = false; };
  }, [path]);
  if (uri) return <Image source={{ uri }} style={style} resizeMode={fit} accessibilityIgnoresInvertColors />;
  return (
    <View style={[style as object, s.box]}>
      {failed ? <Text style={s.fail}>{t('Not available')}</Text> : <ActivityIndicator color={color.cloth} />}
    </View>
  );
}

const s = StyleSheet.create({
  box: { alignItems: 'center', justifyContent: 'center', backgroundColor: '#ece7e1' },
  fail: { color: color.soft, fontSize: font.small },
});
