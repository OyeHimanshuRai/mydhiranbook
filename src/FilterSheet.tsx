import { Ionicons } from '@expo/vector-icons';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Btn, Sheet, ss } from './actions/SheetShell';
import { useT } from './i18n';
import { color, font, radius, space, touch } from './theme';

export type FilterOption = { value: string; label: string };
/** One choice group (a dropdown). `value` '' means "no filter"; give it an option like { value: '', label: 'All' }. */
export type FilterGroup = { key: string; label: string; options: FilterOption[]; value: string; onChange: (v: string) => void };

/**
 * The filter drawer: a bottom sheet with one dropdown per filter (label + a field showing the current choice; tapping it opens
 * its options right under it, one open at a time). Picking an option applies at once (the list behind updates) and closes the
 * dropdown. Reset puts every group back to '' and Done closes. Labels are passed in English or already translated; both go through t().
 */
export function FilterSheet({ title = 'Filters', groups, onClose }: { title?: string; groups: FilterGroup[]; onClose: () => void }) {
  const t = useT();
  const [openKey, setOpenKey] = useState<string | null>(null);
  const active = groups.filter((g) => g.value !== '').length;
  return (
    <Sheet title={title} pending={false} onClose={onClose}>
      <View style={{ gap: space.md }}>
        {groups.map((g) => {
          const open = openKey === g.key;
          const current = g.options.find((o) => o.value === g.value);
          return (
            <View key={g.key}>
              <Text style={ss.label}>{t(g.label)}</Text>
              <Pressable
                style={[s.field, open && s.fieldOpen]}
                onPress={() => setOpenKey(open ? null : g.key)}
                accessibilityRole="button"
                accessibilityLabel={`${t(g.label)}: ${current ? t(current.label) : ''}`}
                accessibilityState={{ expanded: open }}
              >
                <Text style={s.fieldText} numberOfLines={1} maxFontSizeMultiplier={1.3}>{current ? t(current.label) : ''}</Text>
                <Ionicons name={open ? 'chevron-up' : 'chevron-down'} size={20} color={color.soft} />
              </Pressable>
              {open ? (
                <View style={s.list} accessibilityRole="radiogroup">
                  {g.options.map((o) => {
                    const on = o.value === g.value;
                    return (
                      <Pressable
                        key={o.value || 'any'}
                        style={({ pressed }) => [s.opt, pressed && { backgroundColor: color.paper }]}
                        onPress={() => { g.onChange(o.value); setOpenKey(null); }}
                        accessibilityRole="radio"
                        accessibilityState={{ selected: on }}
                        accessibilityLabel={t(o.label)}
                      >
                        <Text style={[s.optText, on && s.optOn]} maxFontSizeMultiplier={1.3}>{t(o.label)}</Text>
                        {on ? <Ionicons name="checkmark" size={20} color={color.cloth} /> : null}
                      </Pressable>
                    );
                  })}
                </View>
              ) : null}
            </View>
          );
        })}
        <View style={ss.rowBtns}>
          <Btn label="Reset" kind="ghost" disabled={active === 0} onPress={() => groups.forEach((g) => g.value !== '' && g.onChange(''))} />
          <Btn label="Done" onPress={onClose} />
        </View>
      </View>
    </Sheet>
  );
}

const s = StyleSheet.create({
  field: { minHeight: touch + 4, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm, borderWidth: 1, borderColor: color.line, borderRadius: radius.md, paddingHorizontal: space.md, backgroundColor: color.paper },
  fieldOpen: { borderColor: color.cloth },
  fieldText: { flex: 1, color: color.ink, fontSize: font.body, fontWeight: '600' },
  list: { marginTop: space.xs, borderWidth: 1, borderColor: color.line, borderRadius: radius.md, backgroundColor: color.card, overflow: 'hidden' },
  opt: { minHeight: touch + 4, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm, paddingHorizontal: space.md, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: color.line },
  optText: { flex: 1, color: color.ink, fontSize: font.body },
  optOn: { color: color.cloth, fontWeight: '700' },
});
