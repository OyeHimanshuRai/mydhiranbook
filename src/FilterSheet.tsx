import { Pressable, Text, View } from 'react-native';
import { Btn, Sheet, ss } from './actions/SheetShell';
import { useT } from './i18n';
import { space } from './theme';

export type FilterOption = { value: string; label: string };
/** One choice group (radio chips). `value` '' means "no filter"; give it an option like { value: '', label: 'All' }. */
export type FilterGroup = { key: string; label: string; options: FilterOption[]; value: string; onChange: (v: string) => void };

/**
 * The filter drawer: a bottom sheet with one chip group per filter. Picking a chip applies at once (the list behind updates),
 * Reset puts every group back to '' and Done closes. Labels are passed in English or already translated; both are run through t().
 */
export function FilterSheet({ title = 'Filters', groups, onClose }: { title?: string; groups: FilterGroup[]; onClose: () => void }) {
  const t = useT();
  const active = groups.filter((g) => g.value !== '').length;
  return (
    <Sheet title={title} pending={false} onClose={onClose}>
      <View style={{ gap: space.md }}>
        {groups.map((g) => (
          <View key={g.key}>
            <Text style={ss.label}>{t(g.label)}</Text>
            <View style={ss.chips} accessibilityRole="radiogroup">
              {g.options.map((o) => {
                const on = o.value === g.value;
                return (
                  <Pressable key={o.value || 'any'} style={[ss.chip, on && ss.chipOn]} onPress={() => g.onChange(o.value)} accessibilityRole="radio" accessibilityState={{ selected: on }} accessibilityLabel={t(o.label)}>
                    <Text style={[ss.chipText, on && ss.chipTextOn]}>{t(o.label)}</Text>
                  </Pressable>
                );
              })}
            </View>
          </View>
        ))}
        <View style={ss.rowBtns}>
          <Btn label="Reset" kind="ghost" disabled={active === 0} onPress={() => groups.forEach((g) => g.value !== '' && g.onChange(''))} />
          <Btn label="Done" onPress={onClose} />
        </View>
      </View>
    </Sheet>
  );
}
