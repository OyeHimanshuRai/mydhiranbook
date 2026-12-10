import { usePreventRemove } from 'expo-router/react-navigation';
import { Ionicons } from '@expo/vector-icons';
import { useQueryClient } from '@tanstack/react-query';
import { useNavigation, useRouter } from 'expo-router';
import { ReactNode, useRef, useState } from 'react';
import { ActivityIndicator, Alert, Image, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { KeyboardSpace } from '../KeyboardSpace';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { api, ApiError } from '../api';
import { BtnContent, IconBtn } from '../BtnContent';
import { AppBar } from '../AppBar';
import { useAuth } from '../auth';
import { useT } from '../i18n';
import { newKey } from '../payments/idempotency';
import { color, font, radius, space, touch, readable } from '../theme';
import { GateCard, useGate } from '../ui';
import { isAadhaar } from './aadhaar';
import { pickCustomerPhoto, uploadCustomerPhoto, useCustomerPhoto } from './photo';

type Mode = 'create' | 'edit';
type Key = 'first_name' | 'last_name' | 'mobile' | 'address' | 'state_code' | 'pan' | 'id_number' | 'notes';
type Body = Partial<Record<Key, string>>;

/** GET /customers/{id}/edit (data.customer): the stored fields; PAN and ID number arrive masked only. */
export type EditCustomer = {
  id: number; first_name: string; last_name: string | null; mobile: string | null; address: string | null; state_code: string | null; notes: string | null;
  kyc: { has_pan: boolean; pan_masked: string | null; has_id_number: boolean; aadhaar_masked: string | null };
  has_photo?: boolean;
};
type Saved = { replayed?: boolean; duplicate?: boolean; message?: string; warning?: string | null; customer: { id: number; name: string } };
type Phase = 'idle' | 'ambiguous' | 'conflict';

const PAN_RE = /^[A-Z]{5}[0-9]{4}[A-Z]$/;
const RECORDED = 'This save was already recorded. Check the customer before sending it again.';

/** Ten digits; a pasted +91 / 91 prefix is dropped (display only: the server compares the canonical number). */
export function tenDigits(text: string | null): string {
  let d = (text ?? '').replace(/\D/g, '');
  if (d.length > 10 && d.startsWith('91')) d = d.slice(2);
  return d.slice(0, 10);
}
const ends = (masked: string | null) => { const t = (masked ?? '').replace(/[^0-9A-Za-z]/g, ''); return t.length >= 4 ? t.slice(-4) : null; };
const isDefinite = (e: ApiError) =>
  e.code === 'validation_failed' || e.code === 'business_rule' || (e.code !== 'request_failed' && e.status >= 400 && e.status < 500 && ![401, 408, 409, 429].includes(e.status));

/** Add or edit a customer. One idempotency key per attempt: kept (with the typed values locked) after offline / 5xx, renewed after a definite 4xx, never retried after a 409. */
export function CustomerForm({ mode, customer, returnTo }: { mode: Mode; customer?: EditCustomer; returnTo?: string }) {
  const router = useRouter();
  const t = useT();
  const cache = useQueryClient();
  const { signOut } = useAuth();
  const [v, setV] = useState({
    first_name: customer?.first_name ?? '', last_name: customer?.last_name ?? '', mobile: tenDigits(customer?.mobile ?? null), address: customer?.address ?? '',
    state_code: customer?.state_code ?? '', pan: '', id_number: '', notes: customer?.notes ?? '',
  });
  const [photo, setPhoto] = useState<string | null>(null);
  const [photoGone, setPhotoGone] = useState(false); // the saved photo was removed from this screen
  const [removing, setRemoving] = useState(false);
  const [errors, setErrors] = useState<Partial<Record<string, string>>>({});
  const [top, setTop] = useState('');
  const [saving, setSaving] = useState(false);
  const [phase, setPhaseState] = useState<Phase>('idle');
  const phaseRef = useRef<Phase>('idle');
  const key = useRef('');
  if (!key.current) key.current = newKey();
  const busy = useRef(false);
  const insets = useSafeAreaInsets();
  const { uri: savedPhoto } = useCustomerPhoto(customer?.id ?? 0, !!customer?.has_photo, 0); // the photo already on the server, fetched with the token
  const sent = useRef<Body | null>(null); // the exact body of the last unresolved attempt
  const locked = saving || phase !== 'idle';

  const setPhase = (p: Phase) => { phaseRef.current = p; setPhaseState(p); };
  const set = (k: Key) => (text: string) => { setV((o) => ({ ...o, [k]: text })); setErrors((o) => ({ ...o, [k]: undefined })); };

  /** Client-side checks that mirror the server's; the server still decides. Returns the body or null. */
  const check = (): Body | null => {
    const e: Partial<Record<string, string>> = {};
    const first = v.first_name.trim();
    if (!first) e.first_name = t('Enter the first name.');
    if (v.mobile.length !== 10) e.mobile = t('Enter a 10 digit mobile number.');
    const pan = v.pan.trim().toUpperCase();
    if (pan && !PAN_RE.test(pan)) e.pan = t('PAN looks like ABCDE1234F.');
    if (v.id_number.trim() && !isAadhaar(v.id_number)) e.id_number = t('Aadhaar number must be 12 digits.');
    setErrors(e);
    if (Object.keys(e).length) return null;
    const body: Body = { first_name: first, last_name: v.last_name.trim(), mobile: v.mobile, address: v.address.trim(), state_code: v.state_code.trim(), notes: v.notes.trim() };
    if (pan) body.pan = pan; // blank = keep what is saved (edit) or none (add)
    if (v.id_number.trim()) body.id_number = v.id_number.trim();
    return body;
  };

  // Back never throws typed details away without asking.
  const navigation = useNavigation();
  const leaving = useRef(false); // a saved form leaves without a question
  const initial = useRef(JSON.stringify(v));
  const dirty = !!photo || JSON.stringify(v) !== initial.current;
  usePreventRemove(phase !== 'conflict' && (saving || phase === 'ambiguous' || dirty), ({ data }) => {
    const leave = () => navigation.dispatch(data.action);
    if (leaving.current || (data.action.type !== 'GO_BACK' && data.action.type !== 'POP')) return leave();
    if (busy.current) return Alert.alert(t('Please wait'), t('The customer is still being saved.'));
    const [title, text] = phaseRef.current === 'ambiguous'
      ? [t('Leave this form?'), t('The details may already be saved. Check the customer list before adding them again.')]
      : [t('Discard changes?'), t('What you typed will be lost.')];
    Alert.alert(title, text, [{ text: t('Stay'), style: 'cancel' }, { text: t('Leave'), style: 'destructive', onPress: leave }]);
  });

  const go = (id: number) => {
    leaving.current = true;
    if (mode === 'edit') { if (router.canGoBack()) router.back(); else router.replace(`/customer/${id}`); return; }
    if (returnTo === 'newloan') router.replace({ pathname: '/loan/new', params: { customer_id: String(id) } });
    else router.replace(`/customer/${id}`);
  };

  const submit = async () => {
    if (busy.current || phaseRef.current === 'conflict') return;
    const body = phaseRef.current === 'ambiguous' && sent.current ? sent.current : check(); // unresolved attempt: re-send exactly what was sent
    if (!body) return;
    busy.current = true; sent.current = body; setSaving(true); setTop('');
    try {
      const data = await api<Saved>(mode === 'edit' ? `/customers/${customer?.id}` : '/customers', {
        method: mode === 'edit' ? 'PUT' : 'POST', body: { ...body, idempotency_key: key.current },
      });
      sent.current = null; setPhase('idle');
      const id = data.customer.id;
      void cache.invalidateQueries({ queryKey: ['customers'] });
      void cache.invalidateQueries({ queryKey: ['customer', String(id)] });
      // A photo never replaces an existing customer's (duplicate mobile); a failed photo never loses the saved customer.
      let note = data.duplicate ? (data.warning ?? t('{name} already has this mobile number, so that customer was opened.', { name: data.customer.name })) : '';
      if (photo && !data.duplicate) {
        try { await uploadCustomerPhoto(id, photo); void cache.invalidateQueries({ queryKey: ['customer', String(id)] }); }
        catch (pe) { note = `${t('Customer saved, but the photo was not:')} ${pe instanceof ApiError ? pe.message : t('try again from the customer page.')}`; }
      }
      if (note) Alert.alert(mode === 'edit' ? t('Saved') : t('Customer'), note, [{ text: t('OK'), onPress: () => go(id) }]); else go(id);
    } catch (err) {
      const e = err instanceof ApiError ? err : new ApiError('server_error', t('Something went wrong. Try again.'), 0);
      if (e.status === 401 || e.code === 'session_revoked') void signOut();
      if (e.status === 409 || e.code === 'idempotency_conflict') {
        setTop(t(RECORDED)); setPhase('conflict');
        void cache.invalidateQueries({ queryKey: ['customers'] }); if (customer) void cache.invalidateQueries({ queryKey: ['customer', String(customer.id)] });
      } else if (isDefinite(e)) {
        key.current = newKey(); sent.current = null; setPhase('idle');
        if (e.field && e.field in v) setErrors((o) => ({ ...o, [e.field as string]: e.message })); else setTop(e.message);
      } else {
        setPhase('ambiguous');
        setTop(e.code === 'offline' ? t('No connection. Your details are kept: tap Retry when you are back online.') : `${e.message} ${t('Tap Retry to send the same details again.')}`);
      }
    } finally {
      busy.current = false; setSaving(false);
    }
  };

  const choose = async (source: 'camera' | 'library') => {
    try { const uri = await pickCustomerPhoto(source); if (uri) setPhoto(uri); } catch (e) { Alert.alert(t('Photo'), e instanceof Error ? t(e.message) : t('Could not use this photo.')); }
  };

  /** Deletes the customer's saved photo on the server at once (after a confirmation); a new one can still be chosen and saved with the form. */
  const removeSaved = () => {
    if (!customer) return;
    Alert.alert(t('Remove photo'), t("Remove this customer's saved photo? Their initials are shown instead."), [
      { text: t('Cancel'), style: 'cancel' },
      { text: t('Remove'), style: 'destructive', onPress: async () => {
        setRemoving(true);
        try {
          await api(`/customers/${customer.id}/photo`, { method: 'DELETE' });
          setPhotoGone(true);
          void cache.invalidateQueries({ queryKey: ['customer', String(customer.id)] }); void cache.invalidateQueries({ queryKey: ['customers'] });
        } catch (e) {
          if (e instanceof ApiError && (e.status === 401 || e.code === 'session_revoked')) void signOut();
          else Alert.alert(t('Photo'), e instanceof ApiError ? e.message : t('Could not remove the photo. Try again.'));
        } finally { setRemoving(false); }
      } },
    ]);
  };

  const panHint = customer?.kyc.has_pan ? t('Saved (ends {last4})', { last4: ends(customer.kyc.pan_masked) ?? '****' }) : 'ABCDE1234F';
  const idHint = customer?.kyc.has_id_number ? t('Saved (ends {last4})', { last4: ends(customer.kyc.aadhaar_masked) ?? '****' }) : t('Optional');

  return (
    <KeyboardSpace style={{ flex: 1 }}>
      <ScrollView contentContainerStyle={s.scroll} keyboardShouldPersistTaps="handled" keyboardDismissMode="on-drag">
        <View style={s.photoBlock}>
          {photo ? <Image source={{ uri: photo }} style={s.photo} accessibilityLabel={t('Selected customer photo')} />
            : savedPhoto && !photoGone ? <Image source={{ uri: savedPhoto }} style={s.photo} accessibilityLabel={t('Photo of {name}', { name: v.first_name })} />
            : <View style={[s.photo, s.photoEmpty]} accessibilityLabel={t('Photo')}><Ionicons name="person" size={44} color={color.cloth} /></View>}
          <View style={s.photoBtns}>
            <IconBtn icon="camera-outline" label={t('Take a photo')} disabled={locked} onPress={() => void choose('camera')} />
            <IconBtn icon="images-outline" label={t('Choose a photo from the gallery')} disabled={locked} onPress={() => void choose('library')} />
            {/* A new unsaved pick is dropped with the cross; the trash deletes the photo on the server (it asks first). */}
            {photo ? <IconBtn icon="close" label={t('Remove the selected photo')} disabled={locked} onPress={() => setPhoto(null)} />
              : mode === 'edit' && customer?.has_photo && !photoGone ? <IconBtn icon="trash-outline" label={t('Remove the saved photo')} disabled={locked} busy={removing} onPress={removeSaved} /> : null}
          </View>
        </View>

        <Section title="Customer details">
          <Field label="First name" required value={v.first_name} error={errors.first_name} locked={locked} onChangeText={set('first_name')} maxLength={255} autoCapitalize="words" />
          <Field label="Last name" value={v.last_name} error={errors.last_name} locked={locked} onChangeText={set('last_name')} maxLength={255} autoCapitalize="words" />
          <Field label="Mobile" required value={v.mobile} error={errors.mobile} locked={locked} onChangeText={(t) => set('mobile')(tenDigits(t))} maxLength={16} keyboardType="number-pad" placeholder={t('10 digit number')} />
        </Section>

        <Section title="Details">
          <Field label="Address" value={v.address} error={errors.address} locked={locked} onChangeText={set('address')} maxLength={500} multiline />
          <Field label="State code" value={v.state_code} error={errors.state_code} locked={locked} onChangeText={set('state_code')} maxLength={5} placeholder={t('e.g. 24')} />
          <Field label="Notes" value={v.notes} error={errors.notes} locked={locked} onChangeText={set('notes')} maxLength={1000} multiline />
        </Section>

        <Section title="KYC">
          <Field label="PAN" value={v.pan} error={errors.pan} locked={locked} onChangeText={(t) => set('pan')(t.toUpperCase().replace(/[^A-Z0-9]/g, ''))} maxLength={10} autoCapitalize="characters" autoCorrect={false} placeholder={panHint} hint={mode === 'edit' && customer?.kyc.has_pan ? t('Leave blank to keep the saved PAN.') : undefined} />
          <Field label="Aadhaar card number" value={v.id_number} error={errors.id_number} locked={locked} onChangeText={set('id_number')} maxLength={14} keyboardType="number-pad" autoCorrect={false} placeholder={idHint} hint={mode === 'edit' && customer?.kyc.has_id_number ? t('Leave blank to keep the saved number.') : undefined} />
        </Section>
      </ScrollView>

      {/* Save stays in reach at the bottom, whatever the scroll position. */}
      <View style={[s.footer, { paddingBottom: Math.max(insets.bottom, space.md) }]}>
        {/* Errors show next to Save, so a failed attempt is seen from anywhere in the form (the field itself is marked too). */}
        {top || Object.values(errors).some(Boolean) ? (
          <Text style={[s.banner, phase === 'ambiguous' ? s.bannerWarn : s.bannerError]} accessibilityRole="alert">{top || Object.values(errors).find(Boolean)}</Text>
        ) : null}
        {phase === 'conflict' ? (
          <Pressable style={s.save} onPress={() => (customer ? go(customer.id) : router.replace('/customers'))} accessibilityRole="button" accessibilityLabel={t('Close')}><BtnContent en="Close" label={t('Close')} icon="close" tint={color.onCloth} textStyle={s.saveText} /></Pressable>
        ) : (
          <Pressable style={[s.save, saving && s.off]} disabled={saving} onPress={() => void submit()} accessibilityRole="button" accessibilityLabel={phase === 'ambiguous' ? t('Retry saving') : mode === 'edit' ? t('Save changes') : t('Save customer')}>
            {saving ? <ActivityIndicator color={color.onCloth} /> : <BtnContent en={phase === 'ambiguous' ? 'Retry' : 'Save'} label={phase === 'ambiguous' ? t('Retry') : mode === 'edit' ? t('Save changes') : t('Save customer')} tint={color.onCloth} textStyle={s.saveText} />}
          </Pressable>
        )}
      </View>
    </KeyboardSpace>
  );
}

/** A titled group of fields on one white card. */
function Section({ title, children }: { title: string; children: ReactNode }) {
  const t = useT();
  return (
    <View style={s.section}>
      <Text style={s.sectionTitle} accessibilityRole="header">{t(title)}</Text>
      <View style={s.card}>{children}</View>
    </View>
  );
}

function Field({ label: en, required, error, hint, locked, ...input }: { label: string; required?: boolean; error?: string; hint?: string; locked: boolean } & React.ComponentProps<typeof TextInput>) {
  const t = useT();
  const label = t(en);
  return (
    <View style={s.field}>
      <Text style={s.label}>{required ? `${label} *` : label}</Text>
      <TextInput
        {...input}
        editable={!locked}
        placeholderTextColor="#a8a29e"
        style={[s.input, input.multiline && s.multi, error ? s.inputError : null, locked && s.inputLocked]}
        accessibilityLabel={required ? `${label}, ${t('required')}` : label}
      />
      {error ? <Text style={s.error} accessibilityRole="alert">{error}</Text> : hint ? <Text style={s.hint}>{hint}</Text> : null}
    </View>
  );
}

/** App bar plus the access / permission gate shared by the add and edit screens. */
export function FormShell({ title, children }: { title: string; children: ReactNode }) {
  const t = useT();
  const gate = useGate();
  const { profile } = useAuth();
  const allowed = profile?.permissions.includes('dhiran.create');
  return (
    <View style={s.page}>
      <AppBar title={t(title)} />
      {gate ? <View style={s.pad}><GateCard gate={gate} /></View>
        : profile?.access !== 'ok' ? null
        : !allowed ? <Text style={s.message}>{t('You do not have access to add or edit customers.')}</Text>
        : children}
    </View>
  );
}

const s = StyleSheet.create({
  page: { flex: 1, backgroundColor: color.paper },
  pad: { padding: space.md },
  message: { color: color.soft, fontSize: font.body, textAlign: 'center', padding: space.lg },
  scroll: { ...readable, padding: space.md, gap: space.md, paddingBottom: space.xl },
  banner: { borderRadius: radius.md, padding: space.md, fontSize: font.small, fontWeight: '500' },
  bannerError: { backgroundColor: color.dangerBg, color: color.danger }, bannerWarn: { backgroundColor: color.warnBg, color: color.warn },
  photoBlock: { alignItems: 'center', gap: space.md, paddingVertical: space.sm },
  photo: { width: 96, height: 96, borderRadius: 48 },
  photoEmpty: { backgroundColor: 'rgba(122,26,29,0.12)', alignItems: 'center', justifyContent: 'center' },
  photoBtns: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'center', gap: space.sm },
  section: { gap: space.xs },
  sectionTitle: { color: color.soft, fontSize: 12, lineHeight: 16, fontWeight: '600', textTransform: 'uppercase', letterSpacing: 0.6, marginLeft: 4 },
  card: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md, gap: space.md },  footer: { backgroundColor: color.card, borderTopWidth: 1, borderTopColor: color.line, paddingHorizontal: space.md, paddingTop: space.sm, gap: space.xs },
  field: { gap: 4 },
  label: { color: color.soft, fontSize: 12, fontWeight: '500' },
  input: { backgroundColor: color.paper, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, paddingHorizontal: space.md, minHeight: touch, fontSize: font.body, color: color.ink },
  multi: { minHeight: 88, paddingTop: space.sm, textAlignVertical: 'top' },
  inputError: { borderColor: color.danger }, inputLocked: { opacity: 0.6 },
  error: { color: color.danger, fontSize: font.small }, hint: { color: color.soft, fontSize: font.small },
  save: { minHeight: 48, borderRadius: radius.md, backgroundColor: color.cloth, alignItems: 'center', justifyContent: 'center' },
  saveText: { color: color.onCloth, fontSize: font.body, fontWeight: '600' },
  off: { opacity: 0.5 },
});
