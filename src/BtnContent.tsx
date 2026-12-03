import { Ionicons } from '@expo/vector-icons';
import { ActivityIndicator, Pressable, StyleProp, StyleSheet, Text, TextStyle, View } from 'react-native';
import { color, radius } from './theme';

type IconName = keyof typeof Ionicons.glyphMap;

// First match wins, so the specific ones come first. Matched on the English label, before it is translated.
const ICONS: [RegExp, IconName][] = [
  [/^(sending|working|saving)/i, 'time-outline'],
  [/retry|try again|send again/i, 'refresh'],
  [/^cancel loan/i, 'close-circle-outline'],
  [/pay interest/i, 'cash-outline'],
  [/repay/i, 'return-down-back-outline'],
  [/collect installment/i, 'calendar-outline'],
  [/^release/i, 'lock-open-outline'],
  [/^renew|open the renewed/i, 'repeat'],
  [/pre-close/i, 'checkmark-done-outline'],
  [/^activate/i, 'flash-outline'],
  [/send notice/i, 'mail-outline'],
  [/forfeit/i, 'warning-outline'],
  [/sign out/i, 'log-out-outline'],
  [/delete my account/i, 'trash-outline'],
  [/unlock/i, 'lock-open-outline'],
  [/copy link/i, 'copy-outline'],
  [/^share/i, 'share-outline'],
  [/template/i, 'document-text-outline'],
  [/choose .*file|import|bring in old loan/i, 'cloud-upload-outline'],
  [/bring in/i, 'download-outline'],
  [/^back/i, 'arrow-back'],
  [/^(cancel|not now|discard)/i, 'close'],
  [/recover|restore/i, 'arrow-undo-outline'],
  [/remove|^(yes, )?delete/i, 'trash-outline'],
  [/^reset/i, 'reload-outline'],
  [/^(add|create)/i, 'add'],
  [/^(edit|change)/i, 'create-outline'],
  [/^(open|check)/i, 'open-outline'],
  [/load more/i, 'chevron-down'],
  [/^(next|continue|review)/i, 'arrow-forward'],
  [/confirm|^(yes, )?save|^done/i, 'checkmark'],
];

/** The icon for a button label (English), or undefined when none fits. */
export const iconFor = (en: string): IconName | undefined => ICONS.find(([re]) => re.test(en))?.[1];

/** Icon + text for a button: the same look everywhere. `label` is the translated text, `en` the English one used to pick the icon. */
export function BtnContent({ en, label, tint, textStyle, icon }: { en: string; label: string; tint: string; textStyle?: StyleProp<TextStyle>; icon?: IconName | false }) {
  const name = icon === false ? undefined : icon ?? iconFor(en);
  return (
    <View style={s.row}>
      {name ? <Ionicons name={name} size={20} color={tint} /> : null}
      {/* Wraps to a second line instead of shrinking or cutting: a button grows in height (minHeight, never a fixed height), the label stays one size. */}
      <Text style={[s.text, textStyle, { color: tint }]} numberOfLines={2} maxFontSizeMultiplier={1.3}>{label}</Text>
    </View>
  );
}

/** A square button for actions the icon alone explains (camera, edit, share, retry...). `label` is translated and read by screen readers; `plain` drops the box (inside banners and dark overlays). */
export function IconBtn({ icon, label, onPress, disabled, busy, plain, tint = color.cloth }: { icon: IconName; label: string; onPress: () => void; disabled?: boolean; busy?: boolean; plain?: boolean; tint?: string }) {
  return (
    <Pressable style={({ pressed }) => [s.iconBtn, plain && s.iconPlain, (pressed || disabled || busy) && s.dim]} disabled={disabled || busy} onPress={onPress} accessibilityRole="button" accessibilityLabel={label} accessibilityState={{ disabled: !!disabled || !!busy, busy: !!busy }}>
      {busy ? <ActivityIndicator color={tint} /> : <Ionicons name={icon} size={22} color={tint} />}
    </Pressable>
  );
}

const s = StyleSheet.create({
  iconBtn: { width: 48, height: 48, borderRadius: radius.md, borderWidth: 1, borderColor: color.cloth, backgroundColor: color.card, alignItems: 'center', justifyContent: 'center', alignSelf: 'center' },
  iconPlain: { borderWidth: 0, backgroundColor: 'transparent' },
  dim:{ opacity: 0.5 },
  row:{ flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, flexShrink: 1, paddingVertical: 4 },
  text: { flexShrink: 1, textAlign: 'center', lineHeight: 22 },
});
