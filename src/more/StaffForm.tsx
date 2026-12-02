import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useRef, useState } from 'react';
import { StyleSheet, Text, TextInput, View } from 'react-native';
import { api, ApiError } from '../api';
import { useT } from '../i18n';
import { newKey } from '../payments/idempotency';
import { Dropdown } from '../Dropdown';
import { space } from '../theme';
import { Btn, Card, ErrorBox, ui } from './common';
import { StaffPerson, StaffRole } from './staffTypes';

function Field({ label, value, onChange, keyboard, max, secure, hint }: {
  label: string; value: string; onChange: (v: string) => void; keyboard?: 'default' | 'number-pad' | 'email-address'; max: number; secure?: boolean; hint?: string;
}) {
  const t = useT();
  return (
    <View style={{ gap: space.xs }}>
      <Text style={ui.label}>{t(label)}</Text>
      <TextInput
        style={ui.input} value={value} onChangeText={onChange} keyboardType={keyboard ?? 'default'} maxLength={max} autoCorrect={false} autoCapitalize="none"
        secureTextEntry={secure} autoComplete={secure ? 'new-password' : 'off'} textContentType={secure ? 'newPassword' : 'none'} accessibilityLabel={t(label)}
      />
      {hint ? <Text style={ui.hint}>{t(hint)}</Text> : null}
    </View>
  );
}

/**
 * Add a person (no `person`) or edit one. The owner sets the new person's password, exactly as on the website; it is sent once, never shown again,
 * never kept on the phone, and cannot be changed from here. The server enforces every rule again (roles you may give, limits, uniqueness).
 */
export function StaffForm({ roles, person }: { roles: StaffRole[]; person?: StaffPerson }) {
  const t = useT();
  const router = useRouter();
  const cache = useQueryClient();
  const [name, setName] = useState(person?.name ?? '');
  const [mobile, setMobile] = useState(person?.mobile_number ?? '');
  const [email, setEmail] = useState(person?.email ?? '');
  const [roleId, setRoleId] = useState<number | null>(person?.role?.id ?? null);
  const [pw, setPw] = useState('');
  const [pw2, setPw2] = useState('');
  const [err, setErr] = useState<string | null>(null);
  const key = useRef(newKey()); // one reference per form: a retry after a dropped connection adds the person once

  const m = useMutation({
    retry: 0,
    mutationFn: (body: Record<string, unknown>) => (person ? api(`/staff/${person.id}`, { method: 'PUT', body }) : api('/staff', { method: 'POST', body: { ...body, idempotency_key: key.current } })),
    onSuccess: () => {
      setPw(''); setPw2('');
      void cache.invalidateQueries({ queryKey: ['staff'] });
      router.canGoBack() ? router.back() : router.replace('/staff');
    },
    onError: (e) => {
      const ae = e instanceof ApiError ? e : null;
      if (ae && ae.status >= 400 && ae.status < 500) key.current = newKey(); // refused: the corrected request is a new one
      setErr(ae?.message ?? t('Something went wrong. Try again.'));
    },
  });

  const save = () => {
    setErr(null);
    if (!name.trim()) return setErr(t('Enter the name.'));
    if (!/^\d{10}$/.test(mobile)) return setErr(t('Enter a ten-digit mobile number.'));
    if (roleId === null) return setErr(t('Choose a role.'));
    if (!person) {
      if (pw.length < 12 || !/[a-z]/.test(pw) || !/[A-Z]/.test(pw) || !/\d/.test(pw)) return setErr(t('The password needs 12 or more characters with upper case, lower case and a number.'));
      if (pw !== pw2) return setErr(t('The two passwords do not match.'));
    }
    const body: Record<string, unknown> = { name: name.trim(), mobile_number: mobile, email: email.trim() === '' ? null : email.trim(), role_id: roleId };
    if (!person) { body.password = pw; body.password_confirmation = pw2; }
    m.mutate(body);
  };

  return (
    <Card title={person ? 'Edit details' : 'New staff member'}>
      <Field label="Name" value={name} onChange={setName} max={120} />
      <Field label="Mobile number (used to sign in)" value={mobile} onChange={(v) => setMobile(v.replace(/\D/g, '').slice(0, 10))} keyboard="number-pad" max={10} />
      <Field label="Email (optional)" value={email} onChange={setEmail} keyboard="email-address" max={190} />
      <View style={{ gap: space.xs }}>
        <Dropdown label="Role" options={roles.map((r) => ({ value: String(r.id), label: r.display_name }))} value={roleId === null || roleId === undefined ? '' : String(roleId)} onChange={(v) => setRoleId(Number(v))} />
        {roles.length === 0 ? <Text style={ui.hint}>{t('No role is available to you.')}</Text> : null}
      </View>
      {person ? null : (
        <>
          <Field label="Password" value={pw} onChange={setPw} max={100} secure hint="At least 12 characters with upper case, lower case and a number. Tell the person yourself: it is not shown again." />
          <Field label="Repeat the password" value={pw2} onChange={setPw2} max={100} secure />
        </>
      )}
      {err ? <ErrorBox text={err} /> : null}
      <Btn label={person ? 'Save changes' : 'Add staff'} onPress={save} busy={m.isPending} />
    </Card>
  );
}

const s = StyleSheet.create({
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
});
