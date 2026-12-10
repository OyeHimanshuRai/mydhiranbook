import * as ImageManipulator from 'expo-image-manipulator';
import * as ImagePicker from 'expo-image-picker';
import { Platform } from 'react-native';
import { ApiError, apiForm, retryWaitMs } from '../api';
import { Photo } from './types';

export const MAX_SIDE = 1600;
export const QUALITY = 0.7;

/**
 * Camera or gallery, then shrunk to at most 1600 px on the long side and re-encoded as JPEG q0.7 BEFORE it is ever uploaded
 * (phone photos are 5-10 MB; the server accepts 8 MB). Resolves to {} when the person cancels.
 */
export async function pickPhoto(source: 'camera' | 'gallery'): Promise<{ photo?: Photo; error?: string }> {
  try {
    if (source === 'camera') {
      const p = await ImagePicker.requestCameraPermissionsAsync();
      if (!p.granted) return { error: 'Camera access is off. Allow it in the phone settings, or choose from the gallery.' };
    }
    const opts: ImagePicker.ImagePickerOptions = { mediaTypes: ['images'], quality: 1 };
    const r = source === 'camera' ? await ImagePicker.launchCameraAsync(opts) : await ImagePicker.launchImageLibraryAsync(opts);
    const a = r.canceled ? null : r.assets[0];
    if (!a) return {};
    const resize = Math.max(a.width, a.height) > MAX_SIDE ? [{ resize: a.width >= a.height ? { width: MAX_SIDE } : { height: MAX_SIDE } }] : [];
    const out = await ImageManipulator.manipulateAsync(a.uri, resize, { compress: QUALITY, format: ImageManipulator.SaveFormat.JPEG });
    return { photo: { uri: out.uri, name: 'photo.jpg', type: 'image/jpeg' } }; // a .jpg name: the server checks the extension
  } catch {
    return { error: 'Could not use this photo. Try again or pick another.' };
  }
}

/** Uploads one photo to a loan. `itemId` ties an item photo to its pledged item; ID papers are kept on the borrower by the server. */
export async function uploadPhoto(loanId: number | string, photo: Photo, documentType: string, itemId?: number): Promise<void> {
  // A 429 is turned away by the throttle before anything is saved: wait as the server says and send again, up to 3 times.
  for (let attempt = 0; ; attempt++) {
    const form = new FormData();
    form.append('document_type', documentType);
    if (itemId !== undefined) form.append('item_id', String(itemId));
    if (Platform.OS === 'web') form.append('file', await (await fetch(photo.uri)).blob(), photo.name);
    else form.append('file', { uri: photo.uri, name: photo.name, type: photo.type } as unknown as Blob);
    try {
      return await apiForm(`/loans/${encodeURIComponent(String(loanId))}/attachments`, form);
    } catch (e) {
      if (!(e instanceof ApiError) || e.status !== 429 || attempt >= 3) throw e;
      await new Promise((r) => setTimeout(r, retryWaitMs(e.retryAfter)));
    }
  }
}
