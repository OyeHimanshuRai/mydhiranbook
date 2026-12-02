import { useQuery } from '@tanstack/react-query';
import { useLocalSearchParams } from 'expo-router';
import { ScrollView } from 'react-native';
import { api } from '../../src/api';
import { ErrorBox, QueryBody, retryOnce, Screen, ui } from '../../src/more/common';
import { StaffForm } from '../../src/more/StaffForm';
import { StaffDetail, StaffList } from '../../src/more/staffTypes';

/** /staff/new adds a person; /staff/12 edits person 12. */
export default function StaffEdit() {
  const { id: raw } = useLocalSearchParams<{ id: string | string[] }>();
  const id = String(Array.isArray(raw) ? raw[0] : raw);
  const isNew = id === 'new';
  const valid = isNew || /^\d+$/.test(id);
  const one = useQuery({ queryKey: ['staff', 'one', id], queryFn: () => api<StaffDetail>(`/staff/${id}`), enabled: valid && !isNew, retry: retryOnce, gcTime: 0 });
  const all = useQuery({ queryKey: ['staff'], queryFn: () => api<StaffList>('/staff'), enabled: valid && isNew, retry: retryOnce });
  return (
    <Screen title={isNew ? 'Add staff' : 'Edit staff'}>
      <ScrollView contentContainerStyle={ui.body} keyboardShouldPersistTaps="handled">
        {!valid ? <ErrorBox text="Not found." /> : isNew
          ? <QueryBody q={all}>{(d) => <StaffForm roles={d.roles} />}</QueryBody>
          : <QueryBody q={one}>{(d) => <StaffForm roles={d.roles} person={d.staff} />}</QueryBody>}
      </ScrollView>
    </Screen>
  );
}
