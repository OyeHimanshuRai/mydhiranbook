import { ReactNode, useState } from 'react';
import { View } from 'react-native';
import { Btn, Sheet, ss } from './actions/SheetShell';
import { Dropdown } from './Dropdown';
import { space } from './theme';

export type FilterOption = { value: string; label: string };
/** One choice group (a dropdown). `value` '' means "no filter"; give it an option like { value: '', label: 'All' }. `below` sits under it (typed dates or amounts). */
export type FilterGroup = { key: string; label: string; options: FilterOption[]; value: string; onChange: (v: string) => void; below?: ReactNode };

/**
 * The filter drawer: a bottom sheet with one dropdown per filter. Picking an option applies at once
 * (the list behind updates). Reset puts every group back to '' and Done closes.
 */
export function FilterSheet({ title = 'Filters', groups, onClose }: { title?: string; groups: FilterGroup[]; onClose: () => void }) {
  const [openKey, setOpenKey] = useState<string | null>(null);
  const active = groups.filter((g) => g.value !== '').length;
  return (
    <Sheet title={title} pending={false} onClose={onClose}>
      <View style={{ gap: space.md }}>
        {groups.map((g) => (
          <View key={g.key} style={{ gap: space.sm }}>
            <Dropdown label={g.label} options={g.options} value={g.value} onChange={g.onChange} open={openKey === g.key} onOpenChange={(o) => setOpenKey(o ? g.key : null)} />
            {g.below}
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
