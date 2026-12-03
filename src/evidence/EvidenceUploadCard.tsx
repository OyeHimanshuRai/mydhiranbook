import { Ionicons } from '@expo/vector-icons';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { ActivityIndicator, Modal, Pressable, StyleSheet, Text, View } from 'react-native';
import { api, ApiError } from '../api';
import { useAuth } from '../auth';
import { IconBtn } from '../BtnContent';
import { useT } from '../i18n';
import { Card } from '../loanDetail';
import { AuthImage } from '../newloan/AuthImage';
import { pickPhoto, uploadPhoto } from '../newloan/photo';
import { Photo } from '../newloan/types';
import { color, font, radius, space, touch } from '../theme';
import { LoanDetail } from '../types/loan';

type Attachment = { id: number; document_type: string; type_label: string; owner: string | null; item_id: number | null; is_image: boolean; mime: string | null };
type Slot = { key: string; label: string; type: string; itemId?: number };

/**
 * Item photos and ID proof for a loan awaiting evidence. Photos are shrunk to 1600 px JPEG q0.7 before they leave the phone; files
 * are shown as thumbnails fetched with the Authorization header (never a link with a token). The web has no delete for evidence, so
 * neither does the app. Shown only while the loan still needs evidence, and only to people who may create loans.
 */
export function useEvidenceUploadVisible(detail: LoanDetail): boolean {
  const { profile } = useAuth();
  const { loan, evidence, actions } = detail;
  const canCreate = !!profile?.permissions.includes('dhiran.create') || actions.includes('activate') || actions.includes('cancel');
  return canCreate && (loan.status === 'pending_evidence' || (loan.status === 'active' && !evidence.ok));
}

export function EvidenceUploadCard({ detail }: { detail: LoanDetail }) {
  return useEvidenceUploadVisible(detail) ? <Uploader detail={detail} /> : null;
}

function Uploader({ detail }: { detail: LoanDetail }) {
  const loanId = String(detail.loan.id);
  const t = useT();
  const cache = useQueryClient();
  const [busy, setBusy] = useState<string | null>(null);
  const [failed, setFailed] = useState<Record<string, { photo: Photo; message: string }>>({});
  const [notice, setNotice] = useState<Record<string, string>>({});
  const [viewing, setViewing] = useState<Attachment | null>(null);

  const q = useQuery({ queryKey: ['attachments', loanId], queryFn: () => api<{ attachments: Attachment[] }>(`/loans/${encodeURIComponent(loanId)}/attachments`) });
  const files = q.data?.attachments ?? [];

  const slots: Slot[] = [
    ...detail.items.map((i) => ({ key: `item-${i.id}`, label: t('Photo: {name}', { name: i.description }), type: 'item_photo', itemId: i.id })),
    { key: 'id_proof_front', label: t('ID proof (front)'), type: 'id_proof_front' },
    { key: 'id_proof_back', label: t('ID proof (back)'), type: 'id_proof_back' },
  ];
  const forSlot = (sl: Slot) => files.filter((a) => (sl.itemId !== undefined ? a.item_id === sl.itemId && a.document_type === 'item_photo' : a.document_type === sl.type));
  const inSlots = new Set(slots.flatMap((sl) => forSlot(sl).map((a) => a.id)));
  const others = files.filter((a) => !inSlots.has(a.id));

  const send = async (sl: Slot, photo: Photo) => {
    setBusy(sl.key);
    setNotice((n) => ({ ...n, [sl.key]: '' }));
    try {
      await uploadPhoto(loanId, photo, sl.type, sl.itemId);
      setFailed((f) => { const { [sl.key]: _gone, ...rest } = f; return rest; });
      await Promise.all([cache.invalidateQueries({ queryKey: ['attachments', loanId] }), cache.invalidateQueries({ queryKey: ['loan', loanId] })]);
    } catch (e) {
      const message = e instanceof ApiError ? e.message : t('Upload failed. Try again.');
      setFailed((f) => ({ ...f, [sl.key]: { photo, message } }));
    } finally {
      setBusy(null);
    }
  };

  const add = async (sl: Slot, source: 'camera' | 'gallery') => {
    setBusy(sl.key);
    const r = await pickPhoto(source);
    setBusy(null);
    if (r.error) setNotice((n) => ({ ...n, [sl.key]: r.error ?? '' }));
    else if (r.photo) await send(sl, r.photo);
  };

  return (
    <Card title="Evidence">
      <Text style={s.status} accessibilityLabel={`${t('Item photo')} ${detail.evidence.item_photo ? t('added') : t('missing')}. ${t('ID proof')} ${detail.evidence.id_proof ? t('added') : t('missing')}.`}>
        {`${t('Item photo')}: ${detail.evidence.item_photo ? t('added') : t('missing')}  ·  ${t('ID proof')}: ${detail.evidence.id_proof ? t('added') : t('missing')}`}
      </Text>
      {q.isError ? <Text style={s.err} accessibilityRole="alert">{t('Could not load the uploaded files. Pull down to refresh.')}</Text> : null}
      {slots.map((sl) => {
        const mine = forSlot(sl);
        const fail = failed[sl.key];
        const working = busy === sl.key;
        return (
          <View key={sl.key} style={s.slot}>
            <Text style={s.slotLabel}>{sl.label}</Text>
            {mine.length ? <View style={s.thumbs}>{mine.map((a) => <Thumb key={a.id} a={a} onOpen={setViewing} />)}</View> : null}
            {working ? <View style={s.working}><ActivityIndicator color={color.cloth} /><Text style={s.hint}>{t('Uploading...')}</Text></View> : (
              <View style={s.btns}>
                <IconBtn icon="camera-outline" label={`${t('Take a photo')}: ${sl.label}`} disabled={busy !== null} onPress={() => void add(sl, 'camera')} />
                <IconBtn icon="images-outline" label={`${t('Choose a photo from the gallery')}: ${sl.label}`} disabled={busy !== null} onPress={() => void add(sl, 'gallery')} />
                {fail ? <Small label="Retry upload" icon="refresh" disabled={busy !== null} onPress={() => void send(sl, fail.photo)} /> : null}
              </View>
            )}
            {fail ? <Text style={s.err} accessibilityRole="alert">{fail.message}</Text> : null}
            {notice[sl.key] ? <Text style={s.err} accessibilityRole="alert">{t(notice[sl.key])}</Text> : null}
          </View>
        );
      })}
      {others.length ? (
        <View style={s.slot}>
          <Text style={s.slotLabel}>{t('Other documents')}</Text>
          <View style={s.thumbs}>{others.map((a) => <Thumb key={a.id} a={a} onOpen={setViewing} />)}</View>
        </View>
      ) : null}
      <Modal visible={viewing !== null} transparent animationType="fade" onRequestClose={() => setViewing(null)}>
        <View style={s.modal}>
          {viewing?.is_image ? <AuthImage path={`/attachments/${viewing.id}/file`} style={s.full} fit="contain" /> : <Text style={s.modalText}>{t('This file is a document and cannot be previewed here.')}</Text>}
          <Pressable style={s.close} onPress={() => setViewing(null)} accessibilityRole="button" accessibilityLabel={t('Close preview')}><Text style={s.closeText}>{t('Close')}</Text></Pressable>
        </View>
      </Modal>
    </Card>
  );
}

function Thumb({ a, onOpen }: { a: Attachment; onOpen: (a: Attachment) => void }) {
  const t = useT();
  return (
    <Pressable onPress={() => onOpen(a)} accessibilityRole="button" accessibilityLabel={`${t('Open')} ${a.type_label}${a.owner ? `, ${a.owner}` : ''}`}>
      {a.is_image
        ? <AuthImage path={`/attachments/${a.id}/file?thumb=1`} style={s.thumb} />
        : <View style={[s.thumb, s.doc]}><Text style={s.hint}>PDF</Text></View>}
    </Pressable>
  );
}

function Small({ label: en, icon, onPress, disabled }: { label: string; icon?: keyof typeof Ionicons.glyphMap; onPress: () => void; disabled?: boolean }) {
  const label = useT()(en);
  return (
    <Pressable style={[s.small, disabled && s.dim]} disabled={disabled} onPress={onPress} accessibilityRole="button" accessibilityLabel={label} accessibilityState={{ disabled: !!disabled }}>
      {icon ? <Ionicons name={icon} size={20} color={color.cloth} /> : null}
      <Text style={s.smallText} numberOfLines={2} maxFontSizeMultiplier={1.3}>{label}</Text>
    </Pressable>
  );
}

const s = StyleSheet.create({
  status: { color: color.ink, fontSize: font.small, fontWeight: '500' },
  slot: { gap: space.sm, paddingTop: space.sm, borderTopWidth: 1, borderTopColor: color.line },
  slotLabel: { color: color.ink, fontSize: font.body, fontWeight: '500' },
  thumbs: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
  thumb: { width: 72, height: 72, borderRadius: radius.sm, overflow: 'hidden' },
  doc: { alignItems: 'center', justifyContent: 'center', backgroundColor: '#ece7e1' },
  btns: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
  small: { minHeight: touch, flexDirection: 'row', alignItems: 'center', gap: space.xs + 2, paddingHorizontal: space.md, borderRadius: radius.md, borderWidth: 1, borderColor: color.cloth, justifyContent: 'center' },
  smallText: { color: color.cloth, fontSize: font.small, lineHeight: 20, fontWeight: '600', flexShrink: 1, textAlign: 'center' },
  dim: { opacity: 0.5 },
  working: { flexDirection: 'row', alignItems: 'center', gap: space.sm, minHeight: touch },
  hint: { color: color.soft, fontSize: font.small },
  err: { color: color.danger, fontSize: font.small, fontWeight: '500' },
  modal: { flex: 1, backgroundColor: 'rgba(0,0,0,0.92)', alignItems: 'center', justifyContent: 'center', padding: space.md },
  full: { width: '100%', height: '80%' },
  modalText: { color: color.onCloth, fontSize: font.body, textAlign: 'center' },
  close: { minHeight: touch, paddingHorizontal: space.lg, justifyContent: 'center', marginTop: space.md },
  closeText: { color: color.onCloth, fontSize: font.body, fontWeight: '600' },
});
