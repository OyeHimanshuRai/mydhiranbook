import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { RefreshControl, ScrollView } from 'react-native';
import { color } from '../../src/theme';
import { AccessCard, DevicesCard, ReferralCard } from '../../src/more/AccountSections';
import { Screen, ui } from '../../src/more/common';
import { LoginCard } from '../../src/more/SecurityForms';
import { DeleteAccountCard } from '../../src/more/DeleteAccountCard';

export default function Account() {
  const cache = useQueryClient();
  const [pulling, setPulling] = useState(false);
  const onRefresh = async () => { setPulling(true); try { await cache.refetchQueries({ queryKey: ['account'] }); } finally { setPulling(false); } };
  return (
    <Screen title="Account">
      <ScrollView contentContainerStyle={ui.body} refreshControl={<RefreshControl refreshing={pulling} onRefresh={onRefresh} tintColor={color.cloth} colors={[color.cloth]} />}>
        <LoginCard />
        <AccessCard />
        <ReferralCard />
        <DevicesCard />
        <DeleteAccountCard />
      </ScrollView>
    </Screen>
  );
}
