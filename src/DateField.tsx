import DateTimePicker, { DateTimePickerEvent } from '@react-native-community/datetimepicker';
import { useState } from 'react';
import { Platform, Pressable, StyleProp, StyleSheet, Text, View, ViewStyle } from 'react-native';
import { fromDate, parseYmd, toDisplay } from './dateFormat';
import { useT } from './i18n';
import { ui } from './more/common';
import { color, font, placeholder, space } from './theme';

type Props = {
  label: string; // already translated
  value: string; // YYYY-MM-DD or ''
  onChange: (ymd: string) => void; // YYYY-MM-DD, or '' when cleared
  minimumDate?: string; // YYYY-MM-DD
  maximumDate?: string; // YYYY-MM-DD
  clearable?: boolean;
  error?: boolean;
  disabled?: boolean;
  style?: StyleProp<ViewStyle>;
};

/** Tap to pick a date: the native dialog on Android, an inline calendar on iOS. Shows DD-MM-YYYY, hands back YYYY-MM-DD. */
export function DateField({ label, value, onChange, minimumDate, maximumDate, clearable, error, disabled, style }: Props) {
  const t = useT();
  const [open, setOpen] = useState(false);
  const min = minimumDate ? parseYmd(minimumDate) ?? undefined : undefined;
  let max = maximumDate ? parseYmd(maximumDate) ?? undefined : undefined;
  if (min && max && min > max) max = min; // the native picker throws (an invariant, also in release) when min is after max
  // Empty field: start the calendar on today, kept inside the allowed range.
  let start = parseYmd(value) ?? new Date();
  if (max && start > max) start = max;
  if (min && start < min) start = min;
  const shown = toDisplay(value);

  const picked = (e: DateTimePickerEvent, d?: Date) => {
    if (Platform.OS !== 'ios') setOpen(false); // the Android dialog is already gone
    if (e.type === 'set' && d) onChange(fromDate(d));
  };

  return (
    <View style={style}>
      <Text style={ui.label}>{label}</Text>
      <View style={s.row}>
        <Pressable
          style={[ui.input, s.field, error && ui.inputBad, disabled && s.off]}
          onPress={() => setOpen((o) => !o)} disabled={disabled}
          accessibilityRole="button" accessibilityLabel={`${label}: ${shown || t('Pick a date')}`} accessibilityState={{ disabled: !!disabled, expanded: Platform.OS === 'ios' ? open : undefined }}
        >
          <Text style={[s.text, !shown && s.empty]}>{shown || t('Pick a date')}</Text>
        </Pressable>
        {clearable && shown && !disabled ? (
          <Pressable style={s.clear} onPress={() => { setOpen(false); onChange(''); }} accessibilityRole="button" accessibilityLabel={`${t('Clear date')}: ${label}`}>
            <Text style={s.clearText}>{'×'}</Text>
          </Pressable>
        ) : null}
      </View>
      {open && !disabled ? (
        <>
          <DateTimePicker value={start} mode="date" display={Platform.OS === 'ios' ? 'inline' : 'default'} minimumDate={min} maximumDate={max} onChange={picked} accentColor={color.cloth} />
          {Platform.OS === 'ios' ? (
            <Pressable style={s.done} onPress={() => setOpen(false)} accessibilityRole="button" accessibilityLabel={t('Done')}>
              <Text style={s.doneText}>{t('Done')}</Text>
            </Pressable>
          ) : null}
        </>
      ) : null}
    </View>
  );
}

const s = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: space.xs },
  field: { flex: 1, minHeight: 48, justifyContent: 'center' },
  text: { fontSize: font.body, color: color.ink },
  empty: { color: placeholder },
  off: { opacity: 0.6 },
  clear: { minWidth: 48, minHeight: 48, alignItems: 'center', justifyContent: 'center' },
  clearText: { fontSize: font.title, color: color.soft },
  done: { minHeight: 48, alignSelf: 'flex-end', justifyContent: 'center', paddingHorizontal: space.md },
  doneText: { fontSize: font.body, color: color.cloth, fontWeight: '600' },
});
