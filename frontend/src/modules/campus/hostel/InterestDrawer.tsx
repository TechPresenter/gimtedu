import { useEffect, useState, type FormEvent } from 'react';
import { ClipboardCheck, Mail, MessageCircle, Pencil, Phone } from 'lucide-react';
import { Alert, Avatar, Button, DescriptionList, Drawer, Field, Input, PageLoader, Select, StatusBadge, Textarea, useToast } from '@/components/ui';
import { CrudFormModal, type CrudRecordPayload } from '@/components/crud';
import { api, ApiError } from '@/lib/api';
import { useApi, useCrudMeta } from '@/lib/queries';
import { useAuth } from '@/lib/auth';
import { formatDateTime, formatPhone, telHref, whatsappHref } from '@/lib/format';
import type { Row } from '@/lib/types';
import { useHostelRefresh } from './AllocationDialogs';
import { INTEREST_COLORS, INTEREST_STATUS } from './shared';

/** One registration of the hostel interest list: contact buttons, what the person needs and the follow-up of the office. */
export function InterestDrawer({ id, onClose }: { id: number | null; onClose: () => void }) {
  const { can } = useAuth();
  const toast = useToast();
  const refresh = useHostelRefresh();
  const { data, isLoading, error } = useApi<CrudRecordPayload>(['crud', 'hostel_interests', 'record', id], `crud/hostel_interests/${id}`, undefined, { enabled: !!id });
  const { data: meta } = useCrudMeta('hostel_interests');
  const [form, setForm] = useState({ status: 'new', follow_up_on: '', notes: '' });
  const [busy, setBusy] = useState(false);
  const [editing, setEditing] = useState(false);
  const r = data?.row as Row | undefined;
  const canEdit = can('hostel', 'edit');
  const dirty = !!r && (form.status !== String(r.status) || form.follow_up_on !== String(r.follow_up_on ?? '').slice(0, 10) || form.notes !== String(r.notes ?? ''));

  useEffect(() => {
    if (r) setForm({ status: String(r.status), follow_up_on: String(r.follow_up_on ?? '').slice(0, 10), notes: String(r.notes ?? '') });
  }, [r]);

  const save = async (e: FormEvent) => {
    e.preventDefault();
    if (!r) return;
    setBusy(true);
    try {
      await api.post(`crud/hostel_interests/${r.id}`, form);
      toast.success('Follow-up saved.');
      await refresh();
    } catch (err) {
      const errors = (err as ApiError).errors;
      toast.error(errors && Object.values(errors)[0] ? String(Object.values(errors)[0]) : (err as ApiError).message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <Drawer
        open={!!id}
        onClose={onClose}
        title={r ? String(r.name) : 'Registration'}
        description={r ? `${r.reference_no} · registered ${formatDateTime(r.created_at)}` : undefined}
        footer={
          r && canEdit ? (
            <div className="flex w-full flex-wrap justify-end gap-2">
              <Button variant="ghost" size="sm" icon={Pencil} disabled={dirty} title={dirty ? 'Save the follow-up first' : undefined} onClick={() => setEditing(true)}>Edit details</Button>
              <Button type="submit" form="hostel-interest-follow" size="sm" icon={ClipboardCheck} loading={busy}>Save follow-up</Button>
            </div>
          ) : undefined
        }
      >
        {error ? (
          <Alert variant="error" title="Unable to load the registration">{(error as Error).message}</Alert>
        ) : isLoading || !r ? (
          <PageLoader label="Loading registration…" />
        ) : (
          <div className="space-y-6">
            <div className="flex flex-wrap items-center gap-3">
              <Avatar name={String(r.name)} size="lg" />
              <div className="min-w-0 flex-1">
                <p className="font-semibold text-slate-900 dark:text-white">{String(r.name)}</p>
                <p className="text-sm text-slate-500 dark:text-slate-400">{[r.student_status_label, r.program_short].filter(Boolean).join(' · ')}</p>
              </div>
              <StatusBadge status={String(r.status)} label={INTEREST_STATUS[String(r.status)]} colors={INTEREST_COLORS} />
            </div>
            <div className="flex flex-wrap gap-2">
              <a href={telHref(String(r.phone))} className="btn btn-secondary btn-sm"><Phone className="h-4 w-4" aria-hidden /> {formatPhone(r.phone)}</a>
              <a href={whatsappHref(String(r.phone), `Hello ${String(r.name).split(' ')[0]}, this is GIMT about your hostel registration ${r.reference_no}.`)} target="_blank" rel="noopener noreferrer" className="btn btn-secondary btn-sm">
                <MessageCircle className="h-4 w-4" aria-hidden /> WhatsApp
              </a>
              {!!r.email && <a href={`mailto:${r.email}`} className="btn btn-secondary btn-sm"><Mail className="h-4 w-4" aria-hidden /> Email</a>}
            </div>
            <DescriptionList
              items={[
                { label: 'Hostel', value: String(r.hostel_type_label ?? '') },
                { label: 'Room and food', value: (r.room_food as string) || 'No preference' },
                { label: 'Needed', value: String(r.move_in_label ?? '') },
                { label: 'From', value: (r.place as string) || null },
                { label: 'Program', value: (r.program_name as string | null) ?? 'Not decided' },
                { label: 'Student record', value: r.student_uid ? `${r.student_name} (${r.student_uid})` : null },
                ...(r.message ? [{ label: 'Message', value: String(r.message), full: true }] : []),
              ]}
            />
            {canEdit ? (
              <form id="hostel-interest-follow" onSubmit={save} className="space-y-4 rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                <h3 className="text-sm font-semibold text-slate-900 dark:text-white">Follow-up</h3>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                  <Field label="Status" htmlFor="hi-status"><Select id="hi-status" value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })} options={INTEREST_STATUS} /></Field>
                  <Field label="Next follow-up" htmlFor="hi-follow"><Input id="hi-follow" type="date" value={form.follow_up_on} onChange={(e) => setForm({ ...form, follow_up_on: e.target.value })} /></Field>
                </div>
                <Field label="Office notes" htmlFor="hi-notes" hint="Seen by staff only."><Textarea id="hi-notes" rows={5} maxLength={6000} value={form.notes} onChange={(e) => setForm({ ...form, notes: e.target.value })} /></Field>
              </form>
            ) : (
              !!r.notes && <p className="whitespace-pre-line text-sm text-slate-600 dark:text-slate-300">{String(r.notes)}</p>
            )}
          </div>
        )}
      </Drawer>
      <CrudFormModal open={editing && !!r} onClose={() => setEditing(false)} meta={meta} module="hostel_interests" id={r ? Number(r.id) : null} onSaved={() => void refresh()} />
    </>
  );
}
