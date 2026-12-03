import { Ionicons } from '@expo/vector-icons';
import { ReactNode, useState } from 'react';
import { BtnContent, IconBtn } from '../BtnContent';
import { CustomerAvatar } from '../CustomerCard';
import { Dropdown } from '../Dropdown';
import { ActivityIndicator, Image, KeyboardTypeOptions, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useT } from '../i18n';
import { Card, Cell, Row } from '../loanDetail';
import { METHODS, PaymentMethod } from '../payments/types';
import { color, font, radius, space, touch } from '../theme';
import { useBorrowerSearch } from './hooks';
import { pickPhoto } from './photo';
import { Borrower, emptyItem, InterestType, ItemForm, MAX_ITEMS, MAX_PHOTOS, Metal, Preview, TermsForm } from './types';

export function Field({ label: en, value, onChange, keyboard = 'default', placeholder, max = 60, locked, hint, icon, prefix, big }: {
  label: string; value: string; onChange: (v: string) => void; keyboard?: KeyboardTypeOptions; placeholder?: string; max?: number; locked?: boolean; hint?: string;
  icon?: keyof typeof Ionicons.glyphMap; prefix?: string; big?: boolean;
}) {
  const t = useT();
  const label = t(en);
  return (
    <View style={s.field}>
      <Text style={s.label} numberOfLines={1} maxFontSizeMultiplier={1.3}>{label}</Text>
      <View style={[s.box, big && s.boxBig, !!icon && s.boxOnPage, locked && s.locked]}>
        {icon ? <Ionicons name={icon} size={20} color={color.soft} /> : null}
        {prefix ? <Text style={[s.prefix, big && s.bigText]}>{prefix}</Text> : null}
        <TextInput
          style={[s.input, big && s.bigText]} value={value} onChangeText={onChange} keyboardType={keyboard} placeholder={placeholder ? t(placeholder) : undefined} placeholderTextColor="#a8a29e"
          maxLength={max} editable={!locked} autoCorrect={false} accessibilityLabel={label}
        />
      </View>
      {hint ? <Text style={s.hint}>{t(hint)}</Text> : null}
    </View>
  );
}

export function Chips<T extends string>({ label: en, value, options, onChange, locked }: { label: string; value: T; options: { key: T; label: string }[]; onChange: (v: T) => void; locked?: boolean }) {
  return <View style={s.field}><Dropdown label={en} options={options.map((o) => ({ value: o.key, label: o.label }))} value={value} onChange={(v) => onChange(v as T)} disabled={locked} /></View>;
}

/** Two fields side by side. */
const Two = ({ children }: { children: [ReactNode, ReactNode] }) => (
  <View style={s.two}><View style={s.half}>{children[0]}</View><View style={s.half}>{children[1]}</View></View>
);

export function Btn({ label: en, onPress, kind = 'primary', disabled, busy, icon }: { label: string; onPress: () => void; kind?: 'primary' | 'plain'; disabled?: boolean; busy?: boolean; icon?: keyof typeof Ionicons.glyphMap }) {
  const label = useT()(en);
  return (
    <Pressable style={[s.btn, kind === 'plain' && s.btnPlain, (disabled || busy) && s.dim]} disabled={disabled || busy} onPress={onPress} accessibilityRole="button" accessibilityLabel={label} accessibilityState={{ disabled: !!disabled || !!busy, busy: !!busy }}>
      {busy ? <ActivityIndicator color={kind === 'plain' ? color.cloth : color.onCloth} /> : <BtnContent en={en} label={label} icon={icon} tint={kind === 'plain' ? color.cloth : color.onCloth} textStyle={s.btnText} />}
    </Pressable>
  );
}

/** Where the wizard is: one bar and name per step. A finished step can be tapped to go back to it (not once the loan is being sent). */
export function Stepper({ step, names, onGo }: { step: number; names: string[]; onGo?: (n: number) => void }) {
  const t = useT();
  return (
    <View style={s.stepper} accessibilityLabel={t('Step {n} of 4: {name}', { n: step, name: t(names[step - 1]) })}>
      {names.map((name, i) => {
        const n = i + 1;
        const done = n < step;
        return (
          <Pressable key={name} style={s.stepCell} disabled={!done || !onGo} onPress={() => onGo?.(n)} accessibilityRole="button" accessibilityLabel={t(name)} accessibilityState={{ selected: n === step, disabled: !done || !onGo }}>
            <View style={[s.stepBar, n <= step && s.stepBarOn]} />
            <Text style={[s.stepName, n === step && s.stepNameOn]} numberOfLines={1} maxFontSizeMultiplier={1.2}>{t(name)}</Text>
          </Pressable>
        );
      })}
    </View>
  );
}

/* ---------- step 1: borrower ---------- */

function BorrowerLine({ borrower }: { borrower: Borrower }) {
  return (
    <>
      <CustomerAvatar id={borrower.id} name={borrower.name} hasPhoto={borrower.has_photo} />
      <View style={{ flex: 1 }}>
        <Text style={s.name} numberOfLines={1} maxFontSizeMultiplier={1.3}>{borrower.name}</Text>
        <Text style={s.hint} numberOfLines={1}>{borrower.mobile ?? ''}</Text>
      </View>
    </>
  );
}

export function BorrowerStep({ borrower, onPick, onAddNew }: { borrower: Borrower | null; onPick: (b: Borrower | null) => void; onAddNew: () => void }) {
  const t = useT();
  const [text, setText] = useState('');
  const { rows, busy, error } = useBorrowerSearch(borrower ? '' : text);
  if (borrower) {
    return (
      <View style={s.person}>
        <BorrowerLine borrower={borrower} />
        <IconBtn icon="create-outline" label={t('Change')} onPress={() => { setText(''); onPick(null); }} />
      </View>
    );
  }
  return (
    <>
      <Field label="Search by name or mobile" icon="search" value={text} onChange={setText} placeholder="Type at least 2 letters" max={100} />
      {busy ? <ActivityIndicator color={color.cloth} /> : null}
      {error ? <Text style={s.err} accessibilityRole="alert">{t(error)}</Text> : null}
      {rows.map((b) => (
        <Pressable key={b.id} style={({ pressed }) => [s.person, pressed && s.dim]} onPress={() => onPick(b)} accessibilityRole="button" accessibilityLabel={t('Pick {name}', { name: b.name })}>
          <BorrowerLine borrower={b} />
          {b.code ? <Text style={s.code}>{b.code}</Text> : null}
        </Pressable>
      ))}
      {!busy && !error && text.trim().length >= 2 && rows.length === 0 ? <Text style={s.hint}>{t('No customer found.')}</Text> : null}
      <Btn label="Add new customer" kind="plain" onPress={onAddNew} />
    </>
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
    else if (r.photo) onPatch({ photos: [...item.photos, r.photo].slice(0, MAX_PHOTOS) });
  };
  const other = item.metal === 'other';
  const metal = <Chips label="Metal" value={item.metal} options={METAL_OPTIONS} onChange={(m) => onPatch({ metal: m })} />;
  return (
    <View style={s.card}>
      <View style={s.head}>
        <Text style={s.cardTitle} accessibilityRole="header">{t('Item {n}', { n: n + 1 })}</Text>
        {onRemove ? <Pressable style={s.link} onPress={onRemove} accessibilityRole="button" accessibilityLabel={t('Remove item')}><Text style={s.linkText}>{t('Remove item')}</Text></Pressable> : null}
      </View>
      <Field label="Description" value={item.description} onChange={(v) => onPatch({ description: v })} placeholder="e.g. Gold chain" max={255} />
      {other ? (
        <>
          {metal}
          <Field label="Appraised value (Rs)" value={item.value} onChange={(v) => onPatch({ value: v })} keyboard="decimal-pad" max={14} />
          <Field label="Gross weight (g), optional" value={item.gross} onChange={(v) => onPatch({ gross: v })} keyboard="decimal-pad" max={12} />
        </>
      ) : (
        <>
          <Two>
            {metal}
            <Field label={item.metal === 'gold' ? 'Purity (karat)' : 'Purity (fineness)'} value={item.purity} onChange={(v) => onPatch({ purity: v })} placeholder={item.metal === 'gold' ? '22' : '925'} keyboard="decimal-pad" max={7} />
          </Two>
          <Two>
            <Field label="Gross (g)" value={item.gross} onChange={(v) => onPatch({ gross: v })} keyboard="decimal-pad" max={12} />
            <Field label="Stone (g)" value={item.stone} onChange={(v) => onPatch({ stone: v })} keyboard="decimal-pad" max={12} />
          </Two>
          <Field label="Rate per gram (Rs)" value={item.rate} onChange={(v) => onPatch({ rate: v })} keyboard="decimal-pad" max={12} />
        </>
      )}
      {note?.purity_note ? <Text style={s.hint}>{note.purity_note}</Text> : null}
      {note?.stone_too_heavy ? <Text style={s.err}>{t('Stone weight must be less than the gross weight.')}</Text> : null}
      <View style={s.photoRow}>
        <Text style={[s.label, { flex: 1 }]}>{`${t('Item photo')}  ${item.photos.length}/${MAX_PHOTOS}`}</Text>
        {item.photos.length < MAX_PHOTOS ? (
          <>
            <IconBtn icon="camera-outline" label={t('Take a photo')} busy={working} onPress={() => void take('camera')} />
            <IconBtn icon="images-outline" label={t('Choose a photo from the gallery')} busy={working} onPress={() => void take('gallery')} />
          </>
        ) : null}
      </View>
      {item.photos.length ? (
        <View style={s.thumbs}>
          {item.photos.map((p, i) => (
            <View key={p.uri}>
              <Image source={{ uri: p.uri }} style={s.thumb} accessibilityLabel={`${t('Photo of item {n}', { n: n + 1 })}, ${i + 1}`} />
              <Pressable style={s.drop} hitSlop={12} onPress={() => onPatch({ photos: item.photos.filter((_, j) => j !== i) })} accessibilityRole="button" accessibilityLabel={`${t('Remove photo')} ${i + 1}`}>
                <Ionicons name="close" size={14} color={color.onCloth} />
              </Pressable>
            </View>
          ))}
        </View>
      ) : null}
      {photoError ? <Text style={s.err} accessibilityRole="alert">{t(photoError)}</Text> : null}
      {note ? (
        <View style={s.values}>
          <Cell cols={2} label="Market value" value={note.market_value_formatted} />
          <Cell cols={2} label="Loan value" value={note.loan_value_formatted} bold tone={color.cloth} />
        </View>
      ) : null}
    </View>
  );
}

/* ---------- step 3: terms ---------- */

const TYPE_OPTIONS: { key: InterestType; label: string }[] = [{ key: '', label: 'Shop default' }, { key: 'flat', label: 'Flat' }, { key: 'daily', label: 'Daily' }, { key: 'compound', label: 'Compound' }];
const ADVANCE_OPTIONS = [{ key: '0', label: 'None' }, { key: '1', label: '1 month' }, { key: '2', label: '2 months' }, { key: '3', label: '3 months' }];

export function TermsStep({ terms, onChange, preview, locked }: { terms: TermsForm; onChange: (t: TermsForm) => void; preview: Preview | null; locked?: boolean }) {
  const t = useT();
  const set = (patch: Partial<TermsForm>) => onChange({ ...terms, ...patch });
  const bad = !!preview && (preview.principalProblem || preview.overLimit);
  return (
    <>
      <View style={s.card}>
        <Field label="Loan amount" prefix="₹" big value={terms.principal} onChange={(v) => set({ principal: v })} keyboard="decimal-pad" max={15} locked={locked} />
        {preview ? <Text style={bad ? s.err : s.hint}>{`${t('Maximum loan')} ${preview.formatted.maxPrincipal}`}</Text> : null}
      </View>
      <View style={s.card}>
        <Two>
          <Field label="Rate (% / month)" value={terms.rate} onChange={(v) => set({ rate: v })} keyboard="decimal-pad" max={6} placeholder="Shop default" locked={locked} />
          <Field label="Tenure (months)" value={terms.tenure} onChange={(v) => set({ tenure: v })} keyboard="number-pad" max={3} placeholder="Shop default" locked={locked} />
        </Two>
        <Two>
          <Chips label="Interest type" value={terms.interestType} options={TYPE_OPTIONS} onChange={(interestType) => set({ interestType })} locked={locked} />
          <Chips label="Advance interest" value={terms.advance} options={ADVANCE_OPTIONS} onChange={(advance) => set({ advance })} locked={locked} />
        </Two>
        <Chips<PaymentMethod> label="Paid out by" value={terms.method} options={METHODS} onChange={(method) => set({ method })} locked={locked} />
      </View>
    </>
  );
}

/* ---------- step 4: review ---------- */

/** Everything typed, section by section; the pencil goes back to that step (hidden once the loan is being sent). */
export function ReviewStep({ borrower, items, terms, preview, onEdit }: { borrower: Borrower | null; items: ItemForm[]; terms: TermsForm; preview: Preview | null; onEdit?: (step: number) => void }) {
  const t = useT();
  const edit = (step: number, name: string) => (onEdit ? <IconBtn plain icon="create-outline" label={`${t('Edit')} ${t(name)}`} onPress={() => onEdit(step)} /> : null);
  const label = (options: { key: string; label: string }[], key: string) => t(options.find((o) => o.key === key)?.label ?? key);
  return (
    <>
      <Card title="Borrower" aside={edit(1, 'Borrower')}>
        {borrower ? <View style={s.line}><BorrowerLine borrower={borrower} /></View> : null}
      </Card>
      <Card title="Items" aside={edit(2, 'Items')}>
        {items.map((it, n) => (
          <View key={it.key} style={s.line}>
            {it.photos[0] ? <Image source={{ uri: it.photos[0].uri }} style={s.mini} /> : <View style={s.num}><Text style={s.numText}>{n + 1}</Text></View>}
            <View style={{ flex: 1 }}>
              <Text style={s.name} numberOfLines={2} maxFontSizeMultiplier={1.3}>{it.description}</Text>
              <Text style={s.hint} numberOfLines={1}>{[label(METAL_OPTIONS, it.metal), it.metal === 'other' ? '' : it.purity, it.gross ? `${it.gross} g` : ''].filter(Boolean).join(' · ')}</Text>
            </View>
            {preview?.items[n] ? <Text style={s.amount} maxFontSizeMultiplier={1.3}>{preview.items[n].market_value_formatted}</Text> : null}
          </View>
        ))}
      </Card>
      <Card title="Terms" aside={edit(3, 'Terms')}>
        <View style={s.grid}>
          <Cell cols={2} label="Loan amount" value={terms.principal ? `₹${terms.principal}` : null} bold />
          <Cell cols={2} label="Paid out by" value={label(METHODS, terms.method)} />
          <Cell cols={2} label="Interest rate" value={terms.rate ? `${terms.rate}% ${t('per month')}` : t('Shop default')} />
          <Cell cols={2} label="Tenure" value={terms.tenure ? `${terms.tenure} ${t('months')}` : t('Shop default')} />
          <Cell cols={2} label="Interest type" value={label(TYPE_OPTIONS, terms.interestType)} />
          <Cell cols={2} label="Advance interest" value={label(ADVANCE_OPTIONS, terms.advance)} />
        </View>
      </Card>
    </>
  );
}

/* ---------- the server's numbers ---------- */

export function PreviewPanel({ data, loading, error }: { data: Preview | null; loading: boolean; error: string | null }) {
  const t = useT();
  return (
    <Card title="Loan summary" aside={loading ? <ActivityIndicator color={color.cloth} /> : null}>
      {error ? <Text style={s.err} accessibilityRole="alert">{t(error)}</Text> : null}
      {data ? (
        <>
          <View style={s.cash} accessible accessibilityLabel={`${t('Cash to hand over')}: ${data.formatted.cashToHandOver}`}>
            <Text style={s.label}>{t('Cash to hand over')}</Text>
            <Text style={s.cashValue} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.6} maxFontSizeMultiplier={1.3}>{data.formatted.cashToHandOver}</Text>
          </View>
          <Text style={data.principalProblem || data.overLimit ? s.err : s.hint}>{[data.principalHint, data.limitLabel].filter(Boolean).join(' · ')}</Text>
          <View style={s.grid}>
            <Cell cols={2} label="Interest per month" value={data.formatted.monthlyInterest} />
            <Cell cols={2} label="Processing fee" value={data.formatted.processingFee} />
            <Cell cols={2} label="Interest in advance" value={data.formatted.advanceInterest} />
            <Cell cols={2} label="Next installment" value={data.nextInstallmentLabel} />
          </View>
          <View style={s.rows}>
            <Row label="Market value" value={data.formatted.totalMarketValue} />
            <Row label="Loan value of the items" value={data.formatted.totalLoanValue} />
            <Row label="Maximum loan" value={data.formatted.maxPrincipal} bold />
          </View>
        </>
      ) : !loading && !error ? <Text style={s.hint}>{t('Fill in the items to see the numbers.')}</Text> : null}
    </Card>
  );
}

const s = StyleSheet.create({
  field: { gap: space.xs },
  label: { color: color.soft, fontSize: font.small, fontWeight: '500' },
  box: { minHeight: touch + 4, flexDirection: 'row', alignItems: 'center', gap: space.sm, borderWidth: 1, borderColor: color.line, borderRadius: radius.md, paddingHorizontal: space.md, backgroundColor: color.paper },
  boxOnPage: { backgroundColor: color.card }, // the search box sits on the page, not in a card
  input: { flex: 1,alignSelf: 'stretch', padding: 0, fontSize: font.body, color: color.ink },
  prefix: { color: color.soft, fontSize: font.body },
  bigText: { fontSize: font.big, fontWeight: '600', color: color.ink },
  boxBig: { minHeight: 64 },
  locked: { opacity: 0.6 },
  two: { flexDirection: 'row', alignItems: 'flex-start', gap: space.sm },
  half: { flex: 1 },
  hint: { color: color.soft, fontSize: font.small, lineHeight: 18 },
  err: { color: color.danger, fontSize: font.small, fontWeight: '500' },
  dim: { opacity: 0.5 },
  btn: { minHeight: touch, paddingHorizontal: space.lg, borderRadius: radius.md, backgroundColor: color.cloth, alignItems: 'center', justifyContent: 'center' },
  btnPlain: { backgroundColor: 'transparent', borderWidth: 1, borderColor: color.cloth },
  btnText: { color: color.onCloth, fontSize: font.body, fontWeight: '600' },
  stepper: { flexDirection: 'row', gap: space.xs + 2 },
  stepCell: { flex: 1, gap: 6, minHeight: touch, justifyContent: 'center' },
  stepBar: { height: 4, borderRadius: 2, backgroundColor: color.line },
  stepBarOn: { backgroundColor: color.cloth },
  stepName: { color: color.soft, fontSize: 11, textAlign: 'center' },
  stepNameOn: { color: color.cloth, fontWeight: '600' },
  card: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md, gap: space.md },
  head: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm },
  cardTitle: { color: color.ink, fontSize: font.body, fontWeight: '600' },
  link: { minHeight: touch, justifyContent: 'center', paddingLeft: space.md, marginVertical: -space.sm },
  linkText: { color: color.danger, fontSize: font.small, fontWeight: '600' },
  person: { flexDirection: 'row', alignItems: 'center', gap: space.md, backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md },
  line: { flexDirection: 'row', alignItems: 'center', gap: space.md },
  name: { color: color.ink, fontSize: font.body, fontWeight: '600' },
  code: { color: color.soft, fontSize: 11, fontWeight: '600', alignSelf: 'flex-start' },
  amount: { color: color.ink, fontSize: font.body, fontWeight: '600' },
  num: { width: 32, height: 32, borderRadius: radius.sm, backgroundColor: color.clothTint, alignItems: 'center', justifyContent: 'center' },
  numText: { color: color.cloth, fontSize: font.small, fontWeight: '600' },
  mini: { width: 32, height: 32, borderRadius: radius.sm },
  photoRow: { flexDirection: 'row', alignItems: 'center', gap: space.sm },
  thumbs: { flexDirection: 'row', gap: space.md },
  thumb: { width: 72, height: 72, borderRadius: radius.sm, backgroundColor: '#ece7e1' },
  drop: { position: 'absolute', top: -6, right: -6, width: 22, height: 22, borderRadius: 11, backgroundColor: color.cloth, alignItems: 'center', justifyContent: 'center' },
  values: { flexDirection: 'row', backgroundColor: color.paper, borderRadius: radius.md, padding: space.sm },
  grid: { flexDirection: 'row', flexWrap: 'wrap', rowGap: space.sm },
  cash: { backgroundColor: color.paper, borderRadius: radius.md, padding: space.md, gap: 2 },
  cashValue: { color: color.cloth, fontSize: font.big, fontWeight: '700' },
  rows: { borderTopWidth: 1, borderTopColor: color.line, paddingTop: space.sm, gap: space.xs },
});
