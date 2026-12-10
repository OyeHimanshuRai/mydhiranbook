import { Ionicons } from '@expo/vector-icons';
import { ReactNode, useState } from 'react';
import { BtnContent, IconBtn } from '../BtnContent';
import { CustomerAvatar } from '../CustomerCard';
import { Dropdown } from '../Dropdown';
import { ActivityIndicator, Image, KeyboardTypeOptions, Pressable, StyleSheet, Switch, Text, TextInput, View } from 'react-native';
import { useT } from '../i18n';
import { Card, Cell, Row } from '../loanDetail';
import { color, font, radius, space, touch } from '../theme';
import { useBorrowerSearch } from './hooks';
import { pickPhoto } from './photo';
import { applyGoldRate, Borrower, DocKey, Docs, emptyItem, InterestType, isAppraised, ItemForm, MAX_ITEMS, MAX_PHOTOS, Metal, metalDefaults, Options, Preview, rateError, TermsForm, ValueMode } from './types';

export function Field({ label: en, value, onChange, keyboard = 'default', placeholder, max = 60, locked, hint, error, icon, prefix, big, multi }: {
  label: string; value: string; onChange: (v: string) => void; keyboard?: KeyboardTypeOptions; placeholder?: string; max?: number; locked?: boolean; hint?: string; error?: string | null;
  icon?: keyof typeof Ionicons.glyphMap; prefix?: string; big?: boolean; multi?: boolean;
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
          maxLength={max} editable={!locked} multiline={multi} autoCorrect={false} accessibilityLabel={label}
        />
      </View>
      {hint ? <Text style={s.hint}>{t(hint)}</Text> : null}
      {error ? <Text style={s.err} accessibilityRole="alert">{t(error)}</Text> : null}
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
    <View style={s.stepper} accessibilityLabel={t('Step {n} of {total}: {name}', { n: step, total: names.length, name: t(names[step - 1]) })}>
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

export function BorrowerStep({ borrower, onPick, onAddNew, label = 'Search by name or mobile', searchPath }: { borrower: Borrower | null; onPick: (b: Borrower | null) => void; onAddNew?: () => void; label?: string; searchPath?: string }) {
  const t = useT();
  const [text, setText] = useState('');
  const { rows, busy, error } = useBorrowerSearch(borrower ? '' : text, searchPath);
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
      <Field label={label} icon="search" value={text} onChange={setText} placeholder="Type at least 2 letters" max={100} />
      {busy ? <ActivityIndicator color={color.cloth} /> : null}
      {error ? <Text style={s.err} accessibilityRole="alert">{t(error)}</Text> : null}
      {rows.map((b) => (
        <Pressable key={b.id} style={({ pressed }) => [s.person, pressed && s.dim]} onPress={() => onPick(b)} accessibilityRole="button" accessibilityLabel={t('Pick {name}', { name: b.name })}>
          <BorrowerLine borrower={b} />
          {b.code ? <Text style={s.code}>{b.code}</Text> : null}
        </Pressable>
      ))}
      {!busy && !error && text.trim().length >= 2 && rows.length === 0 ? <Text style={s.hint}>{t('No customer found.')}</Text> : null}
      {onAddNew ? <Btn label="Add new customer" kind="plain" onPress={onAddNew} /> : null}
    </>
  );
}

/* ---------- step 2: items ---------- */

const METAL_OPTIONS: { key: Metal; label: string }[] = [{ key: 'gold', label: 'Gold' }, { key: 'silver', label: 'Silver' }, { key: 'other', label: 'Other (diamond, platinum, watch…)' }];
const MODE_OPTIONS: { key: ValueMode; label: string }[] = [{ key: 'metal', label: 'Auto (metal value)' }, { key: 'appraised', label: 'Appraised (enter value)' }];

export function ItemsStep({ items, onChange, previewItems, options, goldRate }: { items: ItemForm[]; onChange: (items: ItemForm[]) => void; previewItems?: Preview['items']; options?: Options; goldRate: string }) {
  const set = (n: number, patch: Partial<ItemForm>) => onChange(items.map((it, i) => (i === n ? { ...it, ...patch } : it)));
  return (
    <>
      {items.map((it, n) => (
        <ItemCard key={it.key} n={n} item={it} note={previewItems?.[n]} options={options} goldRate={goldRate} onPatch={(p) => set(n, p)} onRemove={items.length > 1 ? () => onChange(items.filter((_, i) => i !== n)) : undefined} />
      ))}
      {items.length < MAX_ITEMS ? <Btn label="Add another item" kind="plain" onPress={() => onChange([...items, emptyItem(goldRate)])} /> : null}
    </>
  );
}

function ItemCard({ n, item, note, options, goldRate, onPatch, onRemove }: { n: number; item: ItemForm; note?: Preview['items'][number]; options?: Options; goldRate: string; onPatch: (p: Partial<ItemForm>) => void; onRemove?: () => void }) {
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
  const silver = item.metal === 'silver';
  const presets = item.metal === 'other' ? [] : options?.purity[item.metal] ?? [];
  const purities = [...presets.map((p) => ({ key: p.value, label: p.label })), { key: 'other', label: 'Other' }];
  // A rate belongs to one metal: changing metal drops it (gold takes today's rate again).
  const metal = <Chips label="Metal" value={item.metal} options={METAL_OPTIONS} onChange={(m) => { if (m !== item.metal) onPatch({ ...metalDefaults(m), rate: m === 'gold' ? goldRate : '' }); }} />;
  const weight = (g: number | undefined) => (g === undefined ? null : `${g.toFixed(3)} g`);
  return (
    <View style={s.card}>
      <View style={s.head}>
        <Text style={s.cardTitle} accessibilityRole="header">{t('Item {n}', { n: n + 1 })}</Text>
        {onRemove ? <Pressable style={s.link} onPress={onRemove} accessibilityRole="button" accessibilityLabel={t('Remove item')}><Text style={s.linkText}>{t('Remove item')}</Text></Pressable> : null}
      </View>
      <Field label="Description" value={item.description} onChange={(v) => onPatch({ description: v })} placeholder="e.g. Gold chain" max={255} />
      <Field label="HUID" value={item.huid} onChange={(v) => onPatch({ huid: v })} placeholder="6-character ID" max={12} />
      {other ? metal : (
        <>
          <Two>
            {metal}
            <Chips label="Purity" value={item.pick} options={purities} onChange={(pick) => { if (pick !== item.pick) onPatch({ pick, purity: pick === 'other' ? '' : pick }); }} />
          </Two>
          {item.pick === 'other' ? <Field label={silver ? 'Custom fineness' : 'Custom karat'} value={item.purity} onChange={(v) => onPatch({ purity: v })} placeholder={silver ? 'e.g. 925.5' : 'e.g. 22.5'} keyboard="decimal-pad" max={7} /> : null}
          <Chips label="Valuation" value={item.mode} options={MODE_OPTIONS} onChange={(mode) => onPatch({ mode })} />
        </>
      )}
      {isAppraised(item)
        ? <Field label="Appraised value" prefix="₹" value={item.value} onChange={(v) => onPatch({ value: v })} placeholder="0.00" keyboard="decimal-pad" max={14} />
        : <Field label={silver ? 'Silver rate per gram (999)' : 'Gold rate per gram (24K)'} prefix="₹" value={item.rate} onChange={(v) => onPatch({ rate: v })} placeholder="0.00" keyboard="decimal-pad" max={12} />}
      {note?.purity_note ? <Text style={s.hint}>{note.purity_note}</Text> : null}
      <Two>
        <Field label="Gross weight" value={item.gross} onChange={(v) => onPatch({ gross: v })} placeholder="0.000 g" keyboard="decimal-pad" max={12} />
        <Field label="Stone / other weight" value={item.stone} onChange={(v) => onPatch({ stone: v })} placeholder="0.000 g" keyboard="decimal-pad" max={12} />
      </Two>
      <View style={s.values}>
        <Cell cols={2} label="Net weight" value={weight(note?.net_metal_weight)} />
        {other ? null : <Cell cols={2} label="Fine (pure metal) weight" value={weight(note?.fine_weight)} />}
      </View>
      {note?.stone_too_heavy ? <Text style={s.err}>{t('Stone weight must be less than the gross weight.')}</Text> : null}
      <View style={s.values}>
        <Cell cols={2} label="Market value" value={note?.market_value_formatted ?? null} />
        <Cell cols={2} label="Loan value" value={note?.loan_value_formatted ?? null} bold tone={color.cloth} />
      </View>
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
    </View>
  );
}

/* ---------- step 3: terms ---------- */

const TYPE_OPTIONS: { key: InterestType; label: string }[] = [{ key: 'flat', label: 'Flat (Simple)' }, { key: 'daily', label: 'Daily' }, { key: 'compound', label: 'Compound' }];
const ADVANCE_OPTIONS = [{ key: '1', label: 'First month now' }, { key: '2', label: 'First 2 months now' }, { key: '3', label: 'First 3 months now' }];

export function TermsStep({ terms, onChange, items, onItems, options, preview, locked }: { terms: TermsForm; onChange: (t: TermsForm) => void; items: ItemForm[]; onItems: (items: ItemForm[]) => void; options?: Options; preview: Preview | null; locked?: boolean }) {
  const t = useT();
  const set = (patch: Partial<TermsForm>) => onChange({ ...terms, ...patch });
  const bad = !!preview && (preview.principalProblem || preview.overLimit);
  const on = terms.advance !== '' && terms.advance !== '0';
  return (
    <View style={s.card}>
      {options?.advance.enabled ? (
        <>
          <View style={s.photoRow}>
            <Text style={[s.name, { flex: 1 }]}>{t('Interest paid in advance')}</Text>
            <Switch value={on} disabled={locked} onValueChange={(v) => set({ advance: v ? String(options.advance.default_months) : '0' })} trackColor={{ true: color.cloth }} accessibilityLabel={t('Interest paid in advance')} />
          </View>
          {on ? <Chips label="Months taken now" value={terms.advance} options={ADVANCE_OPTIONS} onChange={(advance) => set({ advance })} locked={locked} /> : null}
        </>
      ) : null}
      <Field label="Principal amount" prefix="₹" big value={terms.principal} onChange={(v) => set({ principal: v })} keyboard="decimal-pad" max={15} locked={locked} />
      {preview ? (
        <View style={s.rows}>
          <Text style={bad ? s.err : s.hint}>{preview.principalHint}</Text>
          <Row label="Maximum principal" value={preview.formatted.maxPrincipal} bold />
          <Row label="Items' market value" value={preview.formatted.totalMarketValue} />
          <Row label={preview.overLimit ? 'Over the limit by' : 'Still available'} value={preview.formatted.limitDifference} />
          <View style={s.meter} accessible accessibilityLabel={preview.limitLabel}><View style={[s.meterOn, { width: `${Math.round(preview.limitRatio * 100)}%` }, preview.overLimit && s.meterBad]} /></View>
        </View>
      ) : null}
      <Two>
        <Field label="Interest rate (% / month)" value={terms.rate} error={rateError(terms.rate)} onChange={(v) => set({ rate: v })} keyboard="decimal-pad" max={6} locked={locked} />
        <Field label="Penalty rate (% / month)" value={terms.penalty} error={rateError(terms.penalty)} onChange={(v) => set({ penalty: v })} keyboard="decimal-pad" max={6} locked={locked} />
      </Two>
      <Two>
        <Chips label="Interest type" value={terms.interestType} options={TYPE_OPTIONS} onChange={(interestType) => set({ interestType })} locked={locked} />
        <Field label="Tenure (months)" value={terms.tenure} onChange={(v) => set({ tenure: v })} keyboard="number-pad" max={3} locked={locked} />
      </Two>
      {items.some((i) => i.metal === 'gold' && !isAppraised(i) && !i.rate.trim()) ? <Text style={s.err}>{t('Enter today\'s gold rate to value the gold items.')}</Text> : null}
      <Field label="Gold rate today (24K)" prefix="₹" value={terms.goldRate} placeholder="Reference rate" keyboard="decimal-pad" max={12} locked={locked}
        onChange={(goldRate) => { onItems(applyGoldRate(items, goldRate, terms.goldRate)); set({ goldRate }); }} />
      {items.some((i) => i.metal === 'silver' && !isAppraised(i))
        ? <Field label="Silver rate today (pure, per gram)" prefix="₹" value={terms.silverRate} onChange={(silverRate) => set({ silverRate })} placeholder="Reference rate" keyboard="decimal-pad" max={12} locked={locked} />
        : null}
    </View>
  );
}

/* ---------- step 4: KYC and notes ---------- */

export const DOCS: { key: DocKey; label: string }[] = [{ key: 'id_proof_front', label: 'ID proof, front' }, { key: 'id_proof_back', label: 'ID proof, back' }, { key: 'pan_card', label: 'PAN card' }];

export type BorrowerKyc = { pan_masked: string | null; aadhaar_masked: string | null; has_id_proof: boolean };

/** The borrower's saved numbers (masked by the server) and their papers; the loan itself takes the numbers server-side. */
export function KycStep({ kyc, docs, onDocs, notes, onNotes }: { kyc?: BorrowerKyc; docs: Docs; onDocs: (d: Docs) => void; notes: string; onNotes: (v: string) => void }) {
  const t = useT();
  const [error, setError] = useState<string | null>(null);
  const [working, setWorking] = useState(false);
  const take = async (key: DocKey, source: 'camera' | 'gallery') => {
    setWorking(true); setError(null);
    const r = await pickPhoto(source);
    setWorking(false);
    if (r.error) setError(r.error);
    else if (r.photo) onDocs({ ...docs, [key]: r.photo });
  };
  return (
    <View style={s.card}>
      <View style={s.grid}>
        <Cell cols={2} label="PAN" value={kyc ? kyc.pan_masked ?? t('Not added') : null} />
        <Cell cols={2} label="Aadhaar card" value={kyc ? kyc.aadhaar_masked ?? t('Not added') : null} />
      </View>
      {kyc?.has_id_proof ? <Text style={s.hint}>{t('This borrower already has an ID proof saved. Add one here only if it has changed.')}</Text> : null}
      {DOCS.map((d) => {
        const shot = docs[d.key];
        return (
          <View key={d.key} style={s.photoRow}>
            {shot ? <Image source={{ uri: shot.uri }} style={s.mini} accessibilityLabel={t(d.label)} /> : null}
            <Text style={[s.label, { flex: 1 }]}>{t(d.label)}</Text>
            <IconBtn icon="camera-outline" label={`${t('Take a photo')}: ${t(d.label)}`} busy={working} onPress={() => void take(d.key, 'camera')} />
            <IconBtn icon="images-outline" label={`${t('Choose a photo from the gallery')}: ${t(d.label)}`} busy={working} onPress={() => void take(d.key, 'gallery')} />
            {shot ? <IconBtn icon="trash-outline" label={`${t('Remove photo')}: ${t(d.label)}`} onPress={() => onDocs({ ...docs, [d.key]: undefined })} /> : null}
          </View>
        );
      })}
      {error ? <Text style={s.err} accessibilityRole="alert">{t(error)}</Text> : null}
      <Field label="Notes" value={notes} onChange={onNotes} placeholder="Anything else to remember about this loan" max={1000} multi />
    </View>
  );
}

/* ---------- step 5: review ---------- */

/** Everything typed, section by section; the pencil goes back to that step (hidden once the loan is being sent). */
export function ReviewStep({ borrower, items, terms, docs, options, preview, onEdit }: { borrower: Borrower | null; items: ItemForm[]; terms: TermsForm; docs: Docs; options?: Options; preview: Preview | null; onEdit?: (step: number) => void }) {
  const t = useT();
  const edit = (step: number, name: string) => (onEdit ? <IconBtn plain icon="create-outline" label={`${t('Edit')} ${t(name)}`} onPress={() => onEdit(step)} /> : null);
  const label = (list: { key: string; label: string }[], key: string) => t(list.find((o) => o.key === key)?.label ?? key);
  const purity = (i: ItemForm) => (i.metal === 'other' ? '' : options?.purity[i.metal].find((p) => p.value === i.pick)?.label ?? i.purity);
  const papers = DOCS.filter((d) => docs[d.key]).map((d) => t(d.label)).join(', ');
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
              <Text style={s.hint} numberOfLines={2}>{[label(METAL_OPTIONS, it.metal), purity(it), it.gross ? `${it.gross} g` : '', isAppraised(it) ? t('Appraised value') : '', it.huid ? `HUID ${it.huid}` : ''].filter(Boolean).join(' · ')}</Text>
            </View>
            {preview?.items[n] ? <Text style={s.amount} maxFontSizeMultiplier={1.3}>{preview.items[n].market_value_formatted}</Text> : null}
          </View>
        ))}
      </Card>
      <Card title="Terms" aside={edit(3, 'Terms')}>
        <View style={s.grid}>
          <Cell cols={2} label="Principal amount" value={preview?.formatted.principal ?? null} bold />
          <Cell cols={2} label="Interest rate (% / month)" value={terms.rate || null} />
          <Cell cols={2} label="Penalty rate (% / month)" value={terms.penalty || null} />
          <Cell cols={2} label="Interest type" value={terms.interestType ? label(TYPE_OPTIONS, terms.interestType) : null} />
          <Cell cols={2} label="Tenure (months)" value={terms.tenure || null} />
          {options?.advance.enabled ? <Cell cols={2} label="Interest paid in advance" value={terms.advance && terms.advance !== '0' ? label(ADVANCE_OPTIONS, terms.advance) : t('No')} /> : null}
        </View>
      </Card>
      <Card title="KYC & notes" aside={edit(4, 'KYC & notes')}>
        <Text style={s.hint}>{[papers, terms.notes].filter(Boolean).join('\n') || t('Not added')}</Text>
      </Card>
    </>
  );
}

/* ---------- the server's numbers ---------- */

export function PreviewPanel({ data, loading, error, onRetry }: { data: Preview | null; loading: boolean; error: string | null; onRetry?: () => void }) {
  const t = useT();
  return (
    <Card title="Loan summary" aside={loading ? <ActivityIndicator color={color.cloth} /> : null}>
      {error ? <Text style={s.err} accessibilityRole="alert">{t(error)}</Text> : null}
      {error && onRetry ? <Btn label="Try again" kind="plain" onPress={onRetry} /> : null}
      {data ? (
        <View style={{ gap: space.xs }}>
          <Row label="Total market value" value={data.formatted.totalMarketValue} />
          <Row label="Total loan value (from items)" value={data.formatted.totalLoanValue} />
          <Row label="Principal amount" value={data.formatted.principal} bold />
          <Row label="Monthly interest (approx.)" value={data.formatted.monthlyInterest} />
          <Row label="Processing fee" value={data.formatted.processingFee} />
          {data.advanceInterest > 0 ? (
            <>
              <Row label="Interest taken now" value={data.formatted.advanceInterest} />
              <Row label="Cash to hand over" value={data.formatted.cashToHandOver} bold />
              <Row label="Next installment due" value={data.nextInstallmentLabel} />
            </>
          ) : null}
        </View>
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
  meter: { height: 6, borderRadius: 3, backgroundColor: color.line, overflow: 'hidden', marginTop: space.xs },
  meterOn: { height: 6, backgroundColor: color.cloth },
  meterBad: { backgroundColor: color.danger },
  rows: { borderTopWidth: 1, borderTopColor: color.line, paddingTop: space.sm, gap: space.xs },
});
