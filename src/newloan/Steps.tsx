import { Ionicons } from '@expo/vector-icons';
import { useState } from 'react';
import { ActivityIndicator, Image, KeyboardTypeOptions, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useT } from '../i18n';
import { Card, Row } from '../loanDetail';
import { METHODS, PaymentMethod } from '../payments/types';
import { color, font, radius, space, touch } from '../theme';
import { useBorrowerSearch } from './hooks';
import { pickPhoto } from './photo';
import { Borrower, emptyItem, InterestType, ItemForm, MAX_ITEMS, Metal, Preview, TermsForm } from './types';

export function Field({ label: en, value, onChange, keyboard = 'default', placeholder, max = 60, locked, hint }: {
  label: string; value: string; onChange: (v: string) => void; keyboard?: KeyboardTypeOptions; placeholder?: string; max?: number; locked?: boolean; hint?: string;
}) {
  const t = useT();
  const label = t(en);
  return (
    <View style={s.field}>
      <Text style={s.label}>{label}</Text>
      <TextInput
        style={[s.input, locked && s.locked]} value={value} onChangeText={onChange} keyboardType={keyboard} placeholder={placeholder ? t(placeholder) : undefined} placeholderTextColor="#a8a29e"
        maxLength={max} editable={!locked} autoCorrect={false} accessibilityLabel={label}
      />
      {hint ? <Text style={s.hint}>{t(hint)}</Text> : null}
    </View>
  );
}

export function Chips<T extends string>({ label: en, value, options, onChange, locked }: { label: string; value: T; options: { key: T; label: string }[]; onChange: (v: T) => void; locked?: boolean }) {
  const t = useT();
  const label = t(en);
  return (
    <View style={s.field}>
      <Text style={s.label}>{label}</Text>
      <View style={s.chips}>
        {options.map((o) => (
          <Pressable key={o.key} disabled={locked} style={[s.chip, value === o.key && s.chipOn, locked && s.dim]} onPress={() => onChange(o.key)} accessibilityRole="button" accessibilityLabel={`${label}: ${t(o.label)}`} accessibilityState={{ selected: value === o.key }}>
            <Text style={[s.chipText, value === o.key && s.chipTextOn]}>{t(o.label)}</Text>
          </Pressable>
        ))}
      </View>
    </View>
  );
}

export function Btn({ label: en, onPress, kind = 'primary', disabled, busy, icon }: { label: string; onPress: () => void; kind?: 'primary' | 'plain'; disabled?: boolean; busy?: boolean; icon?: keyof typeof Ionicons.glyphMap }) {
  const label = useT()(en);
  return (
    <Pressable style={[s.btn, icon && s.btnIcon, kind === 'plain' && s.btnPlain, (disabled || busy) && s.dim]} disabled={disabled || busy} onPress={onPress} accessibilityRole="button" accessibilityLabel={label} accessibilityState={{ disabled: !!disabled || !!busy, busy: !!busy }}>
      {busy ? <ActivityIndicator color={kind === 'plain' ? color.cloth : color.onCloth} /> : (
        <>
          {icon ? <Ionicons name={icon} size={20} color={kind === 'plain' ? color.cloth : color.onCloth} /> : null}
          <Text style={[s.btnText, kind === 'plain' && s.btnTextPlain]}>{label}</Text>
        </>
      )}
    </Pressable>
  );
}

/* ---------- step 1: borrower ---------- */

export function BorrowerStep({ borrower, onPick, onAddNew }: { borrower: Borrower | null; onPick: (b: Borrower | null) => void; onAddNew: () => void }) {
  const t = useT();
  const [text, setText] = useState('');
  const { rows, busy, error } = useBorrowerSearch(borrower ? '' : text);
  return (
    <Card title="Borrower">
      {borrower ? (
        <View style={s.picked}>
          <View style={{ flex: 1 }}>
            <Text style={s.pickedName}>{borrower.name}</Text>
            <Text style={s.hint}>{[borrower.code, borrower.mobile].filter(Boolean).join(' · ')}</Text>
          </View>
          <Btn label="Change" kind="plain" onPress={() => { setText(''); onPick(null); }} />
        </View>
      ) : (
        <>
          <Field label="Search by name or mobile" value={text} onChange={setText} placeholder="Type at least 2 letters" max={100} />
          {busy ? <ActivityIndicator color={color.cloth} /> : null}
          {error ? <Text style={s.err} accessibilityRole="alert">{t(error)}</Text> : null}
          {rows.map((b) => (
            <Pressable key={b.id} style={s.option} onPress={() => onPick(b)} accessibilityRole="button" accessibilityLabel={t('Pick {name}', { name: b.name })}>
              <Text style={s.optionName}>{b.name}</Text>
              <Text style={s.hint}>{[b.code, b.mobile].filter(Boolean).join(' · ')}</Text>
            </Pressable>
          ))}
          {!busy && !error && text.trim().length >= 2 && rows.length === 0 ? <Text style={s.hint}>{t('No customer found.')}</Text> : null}
          <Btn label="Add new customer" kind="plain" onPress={onAddNew} />
        </>
      )}
    </Card>
  );
}

/* ---------- step 2: items ---------- */

const METAL_OPTIONS: { key: Metal; label: string }[] = [{ key: 'gold', label: 'Gold' }, { key: 'silver', label: 'Silver' }, { key: 'other', label: 'Other' }];

export function ItemsStep({ items, onChange, previewItems }: { items: ItemForm[]; onChange: (items: ItemForm[]) => void; previewItems?: Preview['items'] }) {
  const set = (n: number, patch: Partial<ItemForm>) => onChange(items.map((it, i) => (i === n ? { ...it, ...patch } : it)));
  return (
    <>
      {items.map((it, n) => (
        <ItemCard key={it.key} n={n} item={it} note={previewItems?.[n]} onPatch={(p) => set(n, p)} onRemove={items.length > 1 ? () => onChange(items.filter((_, i) => i !== n)) : undefined} />
      ))}
      {items.length < MAX_ITEMS ? <Btn label="Add another item" kind="plain" onPress={() => onChange([...items, emptyItem()])} /> : null}
    </>
  );
}

function ItemCard({ n, item, note, onPatch, onRemove }: { n: number; item: ItemForm; note?: Preview['items'][number]; onPatch: (p: Partial<ItemForm>) => void; onRemove?: () => void }) {
  const t = useT();
  const [photoError, setPhotoError] = useState<string | null>(null);
  const [working, setWorking] = useState(false);
  const take = async (source: 'camera' | 'gallery') => {
    setWorking(true); setPhotoError(null);
    const r = await pickPhoto(source);
    setWorking(false);
    if (r.error) setPhotoError(r.error);
    else if (r.photo) onPatch({ photo: r.photo });
  };
  const other = item.metal === 'other';
  return (
    <Card title={t('Item {n}', { n: n + 1 })}>
      <Field label="Description" value={item.description} onChange={(v) => onPatch({ description: v })} placeholder="e.g. Gold chain" max={255} />
      <Chips label="Metal" value={item.metal} options={METAL_OPTIONS} onChange={(metal) => onPatch({ metal })} />
      {other ? (
        <>
          <Field label="Appraised value (Rs)" value={item.value} onChange={(v) => onPatch({ value: v })} keyboard="decimal-pad" max={14} />
          <Field label="Gross weight (g), optional" value={item.gross} onChange={(v) => onPatch({ gross: v })} keyboard="decimal-pad" max={12} />
        </>
      ) : (
        <>
          <Field label={item.metal === 'gold' ? 'Purity (karat, e.g. 22)' : 'Purity (fineness, e.g. 925)'} value={item.purity} onChange={(v) => onPatch({ purity: v })} keyboard="decimal-pad" max={7} />
          <Field label="Gross weight (g)" value={item.gross} onChange={(v) => onPatch({ gross: v })} keyboard="decimal-pad" max={12} />
          <Field label="Stone weight (g), optional" value={item.stone} onChange={(v) => onPatch({ stone: v })} keyboard="decimal-pad" max={12} />
          <Field label="Rate per gram (Rs)" value={item.rate} onChange={(v) => onPatch({ rate: v })} keyboard="decimal-pad" max={12} />
        </>
      )}
      {note?.purity_note ? <Text style={s.hint}>{note.purity_note}</Text> : null}
      {note?.stone_too_heavy ? <Text style={s.err}>{t('Stone weight must be less than the gross weight.')}</Text> : null}
      {note ? <Text style={s.value}>{`${t('Value')} ${note.market_value_formatted} · ${t('Loan value')} ${note.loan_value_formatted}`}</Text> : null}
      <View style={s.photoRow}>
        {item.photo ? (
          <>
            <Image source={{ uri: item.photo.uri }} style={s.thumb} accessibilityLabel={t('Photo of item {n}', { n: n + 1 })} />
            <Btn label="Remove photo" icon="trash-outline" kind="plain" onPress={() => onPatch({ photo: null })} />
          </>
        ) : (
          <>
            <Btn label="Camera" icon="camera-outline" kind="plain" busy={working} onPress={() => void take('camera')} />
            <Btn label="Gallery" icon="images-outline" kind="plain" busy={working} onPress={() => void take('gallery')} />
          </>
        )}
      </View>
      {photoError ? <Text style={s.err} accessibilityRole="alert">{t(photoError)}</Text> : null}
      {onRemove ? <Btn label="Remove item" kind="plain" onPress={onRemove} /> : null}
    </Card>
  );
}

/* ---------- step 3: terms ---------- */

const TYPE_OPTIONS: { key: InterestType; label: string }[] = [{ key: '', label: 'Shop default' }, { key: 'flat', label: 'Flat' }, { key: 'daily', label: 'Daily' }, { key: 'compound', label: 'Compound' }];
const ADVANCE_OPTIONS = [{ key: '0', label: 'None' }, { key: '1', label: '1 month' }, { key: '2', label: '2 months' }, { key: '3', label: '3 months' }];

export function TermsStep({ terms, onChange, locked }: { terms: TermsForm; onChange: (t: TermsForm) => void; locked?: boolean }) {
  const set = (patch: Partial<TermsForm>) => onChange({ ...terms, ...patch });
  return (
    <Card title="Loan terms">
      <Field label="Loan amount (Rs)" value={terms.principal} onChange={(v) => set({ principal: v })} keyboard="decimal-pad" max={15} locked={locked} />
      <Field label="Interest rate (% per month)" value={terms.rate} onChange={(v) => set({ rate: v })} keyboard="decimal-pad" max={6} placeholder="Shop default" locked={locked} />
      <Field label="Tenure (months)" value={terms.tenure} onChange={(v) => set({ tenure: v })} keyboard="number-pad" max={3} placeholder="Shop default" locked={locked} />
      <Chips label="Interest type" value={terms.interestType} options={TYPE_OPTIONS} onChange={(interestType) => set({ interestType })} locked={locked} />
      <Chips label="Interest taken in advance" value={terms.advance} options={ADVANCE_OPTIONS} onChange={(advance) => set({ advance })} locked={locked} />
      <Chips<PaymentMethod> label="Paid out by" value={terms.method} options={METHODS} onChange={(method) => set({ method })} locked={locked} />
    </Card>
  );
}

/* ---------- the server's numbers ---------- */

export function PreviewPanel({ data, loading, error }: { data: Preview | null; loading: boolean; error: string | null }) {
  const t = useT();
  return (
    <Card title="What the server works out">
      {loading ? <ActivityIndicator color={color.cloth} /> : null}
      {error ? <Text style={s.err} accessibilityRole="alert">{t(error)}</Text> : null}
      {data ? (
        <>
          <Row label="Market value" value={data.formatted.totalMarketValue} />
          <Row label="Loan value of the items" value={data.formatted.totalLoanValue} />
          <Row label="Maximum loan" value={data.formatted.maxPrincipal} bold />
          <Text style={[s.hint, (data.principalProblem || data.overLimit) && s.err]}>{data.principalHint}</Text>
          <Text style={s.hint}>{data.limitLabel}</Text>
          <Row label="Interest per month" value={data.formatted.monthlyInterest} />
          <Row label="Processing fee" value={data.formatted.processingFee} />
          <Row label="Interest in advance" value={data.formatted.advanceInterest} />
          <Row label="Cash to hand over" value={data.formatted.cashToHandOver} bold />
          {data.nextInstallmentLabel ? <Row label="Next installment" value={data.nextInstallmentLabel} /> : null}
        </>
      ) : !loading && !error ? <Text style={s.hint}>{t('Fill in the items to see the numbers.')}</Text> : null}
    </Card>
  );
}

const s = StyleSheet.create({
  field: { gap: space.xs },
  label: { color: color.soft, fontSize: font.small, fontWeight: '600' },
  input: { minHeight: touch, borderWidth: 1, borderColor: color.line, borderRadius: radius.md, paddingHorizontal: space.md, fontSize: font.body, color: color.ink, backgroundColor: color.card },
  locked: { backgroundColor: '#ece7e1', color: color.soft },
  hint: { color: color.soft, fontSize: font.small, lineHeight: 18 },
  err: { color: color.danger, fontSize: font.small, fontWeight: '600' },
  value: { color: color.ink, fontSize: font.small, fontWeight: '600' },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
  chip: { minHeight: touch, paddingHorizontal: space.md, borderRadius: touch / 2, borderWidth: 1, borderColor: color.line, backgroundColor: color.card, justifyContent: 'center' },
  chipOn: { backgroundColor: color.cloth, borderColor: color.cloth },
  chipText: { color: color.ink, fontSize: font.small, fontWeight: '600' },
  chipTextOn: { color: color.onCloth },
  dim: { opacity: 0.5 },
  btn: { minHeight: touch, paddingHorizontal: space.lg, borderRadius: radius.md, backgroundColor: color.cloth, alignItems: 'center', justifyContent: 'center' },
  btnIcon: { flexDirection: 'row', gap: space.xs + 2 },
  btnPlain: { backgroundColor: 'transparent', borderWidth: 1, borderColor: color.cloth },
  btnText: { color: color.onCloth, fontSize: font.body, fontWeight: '700' },
  btnTextPlain: { color: color.cloth },
  picked: { flexDirection: 'row', alignItems: 'center', gap: space.md },
  pickedName: { color: color.ink, fontSize: font.body, fontWeight: '700' },
  option: { minHeight: touch, paddingVertical: space.sm, borderBottomWidth: 1, borderBottomColor: color.line, justifyContent: 'center' },
  optionName: { color: color.ink, fontSize: font.body, fontWeight: '600' },
  photoRow: { flexDirection: 'row', alignItems: 'center', gap: space.sm, flexWrap: 'wrap' },
  thumb: { width: 72, height: 72, borderRadius: radius.sm, backgroundColor: '#ece7e1' },
});
