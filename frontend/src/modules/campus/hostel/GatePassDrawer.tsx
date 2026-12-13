import { useState, type FormEvent } from 'react';
import { Ban, Check, CheckCheck, Clock, DoorOpen, FilePlus, LogIn, LogOut, Pencil, Phone, Printer, X } from 'lucide-react';
import { Alert, Button, DescriptionList, Drawer, Field, Modal, PageLoader, PersonCell, StatusBadge, Textarea, Timeline, useConfirm, useToast, type TimelineItem } from '@/components/ui';
import { CrudFormModal, type CrudRecordPayload } from '@/components/crud';
import { api, ApiError } from '@/lib/api';
import { useApi, useCrudMeta } from '@/lib/queries';
import { useAuth } from '@/lib/auth';
import { formatDateTime, formatPhone, telHref } from '@/lib/format';
import type { Row } from '@/lib/types';
import { useHostelRefresh } from './AllocationDialogs';
import { PASS_COLORS, PASS_STATUS, openHostelPrint } from './shared';

export type PassAction = 'approve' | 'reject' | 'out' | 'return' | 'cancel';
export interface PassRef { id: number; pass_no: string; student_name: string }

/** Approve / out / return / cancel (with a question first where needed) and the "not approved" reason dialog. */
export function usePassActions() {
  const toast = useToast();
  const confirm = useConfirm();
  const refresh = useHostelRefresh();
  const [busy, setBusy] = useState<string | null>(null);
  const [rejecting, setRejecting] = useState<PassRef | null>(null);
  const [note, setNote] = useState('');
  const [noteError, setNoteError] = useState<string | null>(null);

  const send = async (p: PassRef, action: PassAction, body: Record<string, string> = {}): Promise<boolean> => {
    setBusy(`${action}-${p.id}`);
    try {
      const res = await api.post(`hostel/leaves/${p.id}/${action}`, body);
      toast.success(res.message);
      await refresh();
      return true;
    } catch (e) {
      const err = e as ApiError;
      if (err.errors?.note) setNoteError(String(err.errors.note));
      else {
        toast.error(err.message);
        await refresh();
      }
      return false;
    } finally {
      setBusy(null);
    }
  };
  const run = async (p: PassRef, action: PassAction) => {
    if (action === 'reject') {
      setNote('');
      setNoteError(null);
      setRejecting(p);
      return;
    }
    const ask: Partial<Record<PassAction, [string, string, string]>> = {
      out: ['Mark as out?', 'has left the hostel now.', 'Mark out'],
      return: ['Mark as returned?', 'is back in the hostel now.', 'Mark returned'],
      cancel: ['Cancel this gate pass?', 'can no longer use this pass.', 'Cancel pass'],
    };
    const q = ask[action];
    if (q && !(await confirm({ title: q[0], message: <><strong>{p.student_name}</strong> {q[1]}</>, confirmText: q[2], ...(action === 'cancel' ? { danger: true } : {}) }))) return;
    await send(p, action);
  };
  const submitReject = async (e: FormEvent) => {
    e.preventDefault();
    if (rejecting && (await send(rejecting, 'reject', { note }))) setRejecting(null);
  };

  const dialog = (
    <Modal
      open={!!rejecting}
      onClose={() => setRejecting(null)}
      title="Do not approve this gate pass?"
      description={rejecting ? `${rejecting.student_name} · ${rejecting.pass_no}` : undefined}
      footer={
        <>
          <Button variant="secondary" onClick={() => setRejecting(null)}>Back</Button>
          <Button type="submit" form="pass-reject" variant="danger" icon={X} loading={busy?.startsWith('reject')}>Do not approve</Button>
        </>
      }
    >
      <form id="pass-reject" onSubmit={submitReject} noValidate>
        <Field label="Reason" required htmlFor="pass-note" error={noteError} hint="The student sees this in the portal.">
          <Textarea id="pass-note" rows={3} maxLength={255} value={note} invalid={!!noteError} onChange={(e) => setNote(e.target.value)} placeholder="e.g. Please ask your parents to call the hostel office first." />
        </Field>
      </form>
    </Modal>
  );
  return { run, busy, dialog };
}

/** Gate pass detail: resident, plan, timeline and the next step (approve, out, return). */
export function GatePassDrawer({ id, onClose }: { id: number | null; onClose: () => void }) {
  const { can } = useAuth();
  const refresh = useHostelRefresh();
  const { run, busy, dialog } = usePassActions();
  const { data, isLoading, error } = useApi<CrudRecordPayload>(['hostel', 'gate-pass', id], `crud/hostel_leaves/${id}`, undefined, { enabled: !!id });
  const { data: meta } = useCrudMeta('hostel_leaves');
  const [editing, setEditing] = useState(false);
  const p = data?.row as Row | undefined;
  const canEdit = can('hostel', 'edit');
  const ref: PassRef | null = p ? { id: Number(p.id), pass_no: String(p.pass_no), student_name: String(p.student_name) } : null;
  const status = String(p?.status ?? '');

  const timeline: TimelineItem[] = [];
  if (p) {
    timeline.push({ icon: FilePlus, tone: 'blue', title: p.requested_via === 'office' ? 'Written by the hostel office' : 'Requested in the student portal', time: formatDateTime(p.created_at) });
    if (p.decided_at) timeline.push({ icon: status === 'rejected' ? X : Check, tone: status === 'rejected' ? 'red' : 'green', title: <>{status === 'rejected' ? 'Not approved' : 'Approved'}{p.decided_by_name ? <> by <strong>{String(p.decided_by_name)}</strong></> : null}</>, time: formatDateTime(p.decided_at) });
    if (p.out_at) timeline.push({ icon: LogOut, tone: 'amber', title: 'Left the hostel', time: formatDateTime(p.out_at) });
    if (p.in_at) timeline.push({ icon: LogIn, tone: p.late_by ? 'red' : 'green', title: p.late_by ? `Came back, late by ${p.late_by}` : 'Came back in time', time: formatDateTime(p.in_at) });
    else if (p.state === 'late') timeline.push({ icon: Clock, tone: 'red', title: `Not back yet, late by ${p.late_by}`, time: `Return was ${formatDateTime(p.return_by)}` });
    if (status === 'cancelled') timeline.push({ icon: Ban, tone: 'slate', title: 'Cancelled', time: p.updated_at ? formatDateTime(p.updated_at) : undefined });
  }

  return (
    <>
      <Drawer
        open={!!id}
        onClose={onClose}
        title={p ? `Gate pass ${p.pass_no}` : 'Gate pass'}
        description={p ? `${p.type_label} · ${p.hostel_name}` : undefined}
        footer={
          p && ref && (
            <div className="flex w-full flex-wrap justify-end gap-2">
              {['approved', 'out', 'returned'].includes(status) && <Button variant="secondary" size="sm" icon={Printer} onClick={() => openHostelPrint(`gate-pass/${p.id}`)}>Print</Button>}
              {canEdit && ['pending', 'approved'].includes(status) && (
                <>
                  <Button variant="ghost" size="sm" icon={Pencil} onClick={() => setEditing(true)}>Edit</Button>
                  <Button variant="secondary" size="sm" icon={X} onClick={() => void run(ref, 'reject')}>Do not approve</Button>
                </>
              )}
              {canEdit && ['pending', 'rejected'].includes(status) && <Button size="sm" icon={Check} loading={busy === `approve-${p.id}`} onClick={() => void run(ref, 'approve')}>Approve</Button>}
              {canEdit && status === 'approved' && <Button size="sm" icon={DoorOpen} loading={busy === `out-${p.id}`} onClick={() => void run(ref, 'out')}>Mark out</Button>}
              {canEdit && status === 'out' && <Button size="sm" icon={CheckCheck} loading={busy === `return-${p.id}`} onClick={() => void run(ref, 'return')}>Mark returned</Button>}
            </div>
          )
        }
      >
        {error ? (
          <Alert variant="error" title="Unable to load the gate pass">{(error as Error).message}</Alert>
        ) : isLoading || !p ? (
          <PageLoader label="Loading gate pass…" />
        ) : (
          <div className="space-y-6">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <PersonCell name={String(p.student_name)} src={p.student_photo as string | null} sub={`${p.student_uid} · ${p.resident_sub}`} />
              <StatusBadge status={String(p.state)} label={PASS_STATUS[String(p.state)]} colors={PASS_COLORS} />
            </div>
            {p.state === 'late' && <Alert variant="warning" title={`Late by ${p.late_by}`}>Call the resident, then inform the family if nobody answers.</Alert>}
            {!!p.decision_note && <Alert variant="info" title={status === 'rejected' ? 'Reason given to the student' : 'Note'}>{String(p.decision_note)}</Alert>}
            {!!p.contact_phone && <a href={telHref(String(p.contact_phone))} className="btn btn-secondary btn-sm"><Phone className="h-4 w-4" aria-hidden /> Call {formatPhone(p.contact_phone)}</a>}
            <DescriptionList
              items={[
                { label: 'Leaving', value: formatDateTime(p.leave_at) },
                { label: 'Return by', value: formatDateTime(p.return_by) },
                { label: 'Place of visit', value: String(p.destination), full: true },
                { label: 'Reason', value: String(p.reason), full: true },
                { label: 'Parent / guardian informed', value: Number(p.guardian_informed) ? 'Yes, says the student' : 'No' },
              ]}
            />
            <section>
              <h3 className="mb-3 text-sm font-semibold text-slate-900 dark:text-white">Timeline</h3>
              <Timeline items={timeline} />
            </section>
          </div>
        )}
      </Drawer>
      {dialog}
      <CrudFormModal open={editing && !!p} onClose={() => setEditing(false)} meta={meta} module="hostel_leaves" id={p ? Number(p.id) : null} onSaved={() => void refresh()} />
    </>
  );
}
