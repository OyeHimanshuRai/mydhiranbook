import { ReactNode, useEffect, useState } from 'react';
import { Keyboard, KeyboardAvoidingView, Platform, StyleProp, ViewStyle } from 'react-native';

/** Keeps a full-screen form above the keyboard. Android (edge-to-edge) leaves the padding behind after the keyboard closes, so it pads only while the keyboard is open. */
export function KeyboardSpace({ style, children }: { style?: StyleProp<ViewStyle>; children: ReactNode }) {
  const [open, setOpen] = useState(false);
  useEffect(() => {
    const shown = Keyboard.addListener('keyboardDidShow', () => setOpen(true));
    const hidden = Keyboard.addListener('keyboardDidHide', () => setOpen(false));
    return () => { shown.remove(); hidden.remove(); };
  }, []);
  return <KeyboardAvoidingView style={style} behavior={Platform.OS === 'ios' || open ? 'padding' : undefined}>{children}</KeyboardAvoidingView>;
}
