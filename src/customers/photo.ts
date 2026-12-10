import { File, Paths } from 'expo-file-system';
import { manipulateAsync, SaveFormat } from 'expo-image-manipulator';
import * as ImagePicker from 'expo-image-picker';
import { useEffect, useState } from 'react';
import { Platform } from 'react-native';
import { API, apiForm, APP_VERSION, ApiError } from '../api';
import { forgetAuthImages } from '../newloan/AuthImage';
import { getToken } from '../session';

const MAX_SIDE = 1200;
const QUALITY = 0.7;
export const PHOTO_DENIED = 'Camera access is off. Turn it on in the phone settings, or choose a photo from the gallery.';

/** Take or choose a photo; returns a local JPEG (max 1200 px, quality 0.7) or null when the user backs out. Throws a plain Error with a sentence to show. */
export async function pickCustomerPhoto(source: 'camera' | 'library'): Promise<string | null> {
  if (source === 'camera') {
    const perm = await ImagePicker.requestCameraPermissionsAsync();
    if (!perm.granted) throw new Error(PHOTO_DENIED);
  }
  const options: ImagePicker.ImagePickerOptions = { mediaTypes: ['images'], allowsEditing: true, aspect: [1, 1], quality: 1 };
  const res = source === 'camera' ? await ImagePicker.launchCameraAsync(options) : await ImagePicker.launchImageLibraryAsync(options);
  const asset = res.canceled ? null : res.assets[0];
  if (!asset) return null;
  try {
    const wide = asset.width >= asset.height;
    const resize = asset.width > MAX_SIDE || asset.height > MAX_SIDE ? [{ resize: wide ? { width: MAX_SIDE } : { height: MAX_SIDE } }] : [];
    return (await manipulateAsync(asset.uri, resize, { compress: QUALITY, format: SaveFormat.JPEG })).uri;
  } catch {
    throw new Error('Could not prepare this photo. Choose another one.');
  }
}

/** Upload a prepared photo for a saved customer (multipart, same signed-in token). Throws ApiError. */
export async function uploadCustomerPhoto(customerId: number | string, uri: string): Promise<void> {
  const form = new FormData();
  if (Platform.OS === 'web') form.append('customer_photo', await (await fetch(uri)).blob(), 'customer.jpg');
  else form.append('customer_photo', { uri, name: 'customer.jpg', type: 'image/jpeg' } as unknown as Blob);
  await apiForm(`/customers/${customerId}/photo`, form);
  forgetAuthImages(`/customers/${customerId}/photo`);
}

/** The private photo as a data URI: fetched with the Authorization header into the cache folder, read, and deleted. Never a token in a URL. */
export async function fetchCustomerPhoto(customerId: number | string): Promise<string> {
  const token = await getToken();
  const file = new File(Paths.cache, `customer-photo-${customerId}-${Date.now()}.webp`);
  try {
    await File.downloadFileAsync(`${API}/api/mobile/v1/customers/${customerId}/photo`, file, {
      headers: { 'X-App-Version': APP_VERSION, ...(token ? { Authorization: `Bearer ${token}` } : {}) },
      idempotent: true,
    });
    const b64 = await file.base64();
    if (!b64.startsWith('UklGR')) throw new ApiError('request_failed', 'The photo could not be loaded.', 0); // not a WebP (RIFF): an error page
    return `data:image/webp;base64,${b64}`;
  } finally {
    try { if (file.exists) file.delete(); } catch { /* the system clears the cache folder anyway */ }
  }
}

/** The customer's photo for display; `stamp` (e.g. the customer query's dataUpdatedAt) re-fetches it when the profile reloads, so a replaced photo shows. Held in memory only, never in the query cache. */
export function useCustomerPhoto(customerId: number | string, hasPhoto: boolean, stamp = 0) {
  const [uri, setUri] = useState<string | null>(null);
  useEffect(() => {
    if (!hasPhoto) { setUri(null); return; }
    let live = true;
    fetchCustomerPhoto(customerId).then((u) => { if (live) setUri(u); }, () => { /* keep the last photo (or initials) */ });
    return () => { live = false; };
  }, [customerId, hasPhoto, stamp]);
  return { uri };
}
