import { Ionicons } from '@expo/vector-icons';
import { useState } from 'react';
import { Modal, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useT } from './i18n';
import { color, font, radius, space, touch } from './theme';

export type DropdownOption = { value: string; label: string };

/**
 * A labelled field that shows the current choice; tapping it lists the options in a sheet over the page (nothing below moves),
 * a tap on one picks it and closes; so does a tap outside or the back button.
 * Labels are English or already translated; both go through t(). Uncontrolled unless `open` + `onOpenChange` are given
 * (the filter drawer uses that).
 */
export function Dropdown({ label, options, value, onChange, error, open, onOpenChange, disabled }: {
  label: string; options: DropdownOption[]; value: string; onChange: (v: string) => void; error?: string | null;
  open?: boolean; onOpenChange?: (open: boolean) => void; disabled?: boolean;
}) {
  const t = useT();
  const insets = useSafeAreaInsets();
  const [inner, setInner] = useState(false);
  const isOpen = !disabled && (open ?? inner);
  const setOpen = (o: boolean) => (onOpenChange ? onOpenChange(o) : setInner(o));
  const current = options.find((o) => o.value === value);
  return (
    <View>
      <Text style={s.label}>{t(label)}</Text>
      <Pressable
        style={[s.field, isOpen && s.fieldOpen, !!error && s.fieldBad, disabled && { opacity: 0.5 }]}
        onPress={() => setOpen(!isOpen)}
        disabled={disabled}
        accessibilityRole="button"
        accessibilityLabel={`${t(label)}: ${current ? t(current.label) : ''}`}
        accessibilityState={{ expanded: isOpen, disabled: !!disabled }}
      >
        <Text style={[s.fieldText, !current && s.placeholder]} numberOfLines={1} maxFontSizeMultiplier={1.3}>{current ? t(current.label) : t('Select')}</Text>
        <Ionicons name={isOpen ? 'chevron-up' : 'chevron-down'} size={20} color={color.soft} />
      </Pressable>
      {isOpen ? (
        <Modal transparent animationType="fade" statusBarTranslucent onRequestClose={() => setOpen(false)}>
          <Pressable style={s.shade} onPress={() => setOpen(false)} accessibilityRole="button" accessibilityLabel={t('Close')} />
          <View style={[s.list, { paddingBottom: insets.bottom + space.sm }]}>
            <Text style={s.listTitle} accessibilityRole="header">{t(label)}</Text>
            <ScrollView accessibilityRole="radiogroup" keyboardShouldPersistTaps="handled">
              {options.map((o) => {
                const on = o.value === value;
                return (
                  <Pressable
                    key={o.value || 'any'}
                    style={({ pressed }) => [s.opt, pressed && { backgroundColor: color.paper }]}
                    onPress={() => { onChange(o.value); setOpen(false); }}
                    accessibilityRole="radio"
                    accessibilityState={{ selected: on }}
                    accessibilityLabel={t(o.label)}
                  >
                    <Text style={[s.optText, on && s.optOn]} maxFontSizeMultiplier={1.3}>{t(o.label)}</Text>
                    {on ? <Ionicons name="checkmark" size={20} color={color.cloth} /> : null}
                  </Pressable>
                );
              })}
            </ScrollView>
          </View>
        </Modal>
      ) : null}
      {error ? <Text style={s.err} accessibilityRole="alert">{error}</Text> : null}
    </View>
  );
}

const s = StyleSheet.create({
  label: { color: color.soft, fontSize: font.small, fontWeight: '500', marginBottom: space.xs },
  field: { minHeight: touch + 4, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm, borderWidth: 1, borderColor: color.line, borderRadius: radius.md, paddingHorizontal: space.md, backgroundColor: color.paper },
  fieldOpen: { borderColor: color.cloth },
  fieldBad: { borderColor: color.danger },
  fieldText: { flex: 1, color: color.ink, fontSize: font.body, fontWeight: '500' },
  placeholder: { color: '#a8a29e', fontWeight: '400' },
  shade: { flex: 1, backgroundColor: 'rgba(0,0,0,0.4)' },
  list: { maxHeight: '70%', backgroundColor: color.card, borderTopLeftRadius: radius.md, borderTopRightRadius: radius.md },
  listTitle: { color: color.ink, fontSize: font.body, fontWeight: '600', padding: space.md },
  opt: { minHeight: touch + 4, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm, paddingHorizontal: space.md, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: color.line },
  optText: { flex: 1, color: color.ink, fontSize: font.body },
  optOn: { color: color.cloth, fontWeight: '600' },
  err: { color: color.danger, fontSize: font.small, marginTop: space.xs },
});
