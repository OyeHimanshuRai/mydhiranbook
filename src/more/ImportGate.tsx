import { ReactNode } from 'react';
import { Text } from 'react-native';
import { useAuth } from '../auth';
import { useT } from '../i18n';
import { Screen, ui } from './common';

/** The old-loan screens need dhiran.import (the website's rule). Opening one by link without it shows this instead; the server refuses the calls anyway. */
export function ImportGate({ title, children }: { title: string; children: ReactNode }) {
  const { profile } = useAuth();
  const t = useT();
  if (profile && !profile.permissions.includes('dhiran.import')) {
    return <Screen title={title}><Text style={ui.hint}>{t('You do not have access to old loans. Ask the owner of your shop.')}</Text></Screen>;
  }
  return <>{children}</>;
}
