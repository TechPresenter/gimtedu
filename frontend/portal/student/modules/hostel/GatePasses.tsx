import { useState, type FormEvent } from 'react';
import { DoorOpen, Plus, Send, TicketCheck } from 'lucide-react';
import { Button, Field, Input, Modal, Select, Textarea, useConfirm } from '@/components/ui';
import { formatDateTime } from '@/lib/format';
import { EmptyBlock, Section } from '../../../components/Ui';
import { fieldErrors } from '../../../lib/errors';
import { StatusBadge, useStudentPost } from '../../shared/ui';
import type { GatePass, StudentHostel } from '../../shared/types';

const BLANK = { type: 'outing', leave_at: '', return_by: '', destination: '', reason: '', contact_phone: '', guardian_informed: false };

/** Request form for an outing, night out or home visit. The warden approves it in the hostel office. */
export function GatePassModal({ open, onClose, data }: { open: boolean; onClose: () => void; data: StudentHostel }) {
  const [form, setForm] = useState(BLANK);
  const post = useStudentPost<typeof form>('hostel/gate-passes', {
    invalidate: [['hostel']],
    onSuccess: () => {
      setForm(BLANK);
      onClose();
    },
  });
  const errors = fieldErrors(post.error);
  const set = (k: keyof typeof form) => (e: { target: { value: string } }) => setForm((f) => ({ ...f, [k]: e.target.value }));
  const submit = (e: FormEvent) => {
    e.preventDefault();
    post.mutate(form);
  };
  return (
    <Modal
      open={open}
      onClose={onClose}
      size="lg"
      title="Request a gate pass"
      description="Leave only after the warden has approved the pass."
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" form="gate-pass" loading={post.isPending} icon={Send}>
            Send request
          </Button>
        </>
      }
    >
      <form id="gate-pass" onSubmit={submit} className="grid grid-cols-1 gap-4 sm:grid-cols-2" noValidate>
        <Field label="Type" required error={errors.type} htmlFor="gp-type">
          <Select id="gp-type" value={form.type} onChange={set('type')} options={data.pass_types} invalid={!!errors.type} />
        </Field>
        <Field label="Place of visit" required error={errors.destination} htmlFor="gp-place">
          <Input id="gp-place" value={form.destination} onChange={set('destination')} maxLength={190} placeholder="e.g. Home, Patna" invalid={!!errors.destination} />
        </Field>
        <Field label="Leaving at" required error={errors.leave_at} htmlFor="gp-out">
          <Input id="gp-out" type="datetime-local" value={form.leave_at} onChange={set('leave_at')} invalid={!!errors.leave_at} />
        </Field>
        <Field label="Return by" required error={errors.return_by} htmlFor="gp-in">
          <Input id="gp-in" type="datetime-local" value={form.return_by} min={form.leave_at || undefined} onChange={set('return_by')} invalid={!!errors.return_by} />
        </Field>
        <Field label="Reason" required error={errors.reason} htmlFor="gp-reason" className="sm:col-span-2" aside={`${form.reason.length}/500`}>
          <Textarea id="gp-reason" rows={3} value={form.reason} onChange={set('reason')} maxLength={500} invalid={!!errors.reason} />
        </Field>
        <Field label="Phone during the leave" required error={errors.contact_phone} htmlFor="gp-phone" className="sm:col-span-2">
          <Input id="gp-phone" type="tel" inputMode="tel" autoComplete="tel" value={form.contact_phone} onChange={set('contact_phone')} maxLength={20} placeholder="A number that will be answered" invalid={!!errors.contact_phone} />
        </Field>
        <label className="flex items-start gap-2.5 text-sm text-slate-700 dark:text-slate-200 sm:col-span-2">
          <input type="checkbox" className="form-check mt-0.5" checked={form.guardian_informed} onChange={(e) => setForm((f) => ({ ...f, guardian_informed: e.target.checked }))} />
          My parents or guardian know about this leave.
        </label>
      </form>
    </Modal>
  );
}

function PassRow({ p }: { p: GatePass }) {
  const confirm = useConfirm();
  const cancel = useStudentPost<Record<string, never>>(`hostel/gate-passes/${p.id}/cancel`, { invalidate: [['hostel']] });
  const ask = async () => {
    if (await confirm({ title: 'Cancel this gate pass?', message: `${p.pass_no} · ${p.destination}`, confirmText: 'Cancel pass', danger: true })) cancel.mutate({});
  };
  return (
    <li className="px-2 py-3">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="min-w-0">
          <p className="text-sm font-semibold text-slate-900 dark:text-white">
            {p.type_label} · {p.destination}
          </p>
          <p className="text-xs text-slate-500">
            {p.pass_no} · {formatDateTime(p.leave_at)} to {formatDateTime(p.return_by)}
          </p>
        </div>
        <StatusBadge status={p.late ? 'overdue' : p.status} label={p.late ? 'Late' : p.status_label} />
      </div>
      {p.status === 'rejected' && p.note && (
        <p className="mt-2 rounded-xl bg-red-50 px-3 py-2 text-[13px] text-red-800 dark:bg-red-500/10 dark:text-red-200">
          <strong>Reason:</strong> {p.note}
        </p>
      )}
      {p.status === 'approved' && <p className="mt-1.5 text-[13px] text-slate-600 dark:text-slate-300">Show the pass number {p.pass_no} at the gate when you leave.</p>}
      {p.late && <p className="mt-1.5 text-[13px] text-red-700 dark:text-red-300">Your return time is over. Please call the warden now.</p>}
      {p.can_cancel && (
        <button type="button" onClick={() => void ask()} disabled={cancel.isPending} className="mt-1.5 text-xs font-semibold text-brand-800 underline-offset-2 hover:underline disabled:opacity-60 dark:text-brand-200">
          Cancel this request
        </button>
      )}
    </li>
  );
}

export function GatePassSection({ data, onNew }: { data: StudentHostel; onNew: () => void }) {
  return (
    <Section
      title="My gate passes"
      subtitle="Outings, night outs and home visits"
      icon={TicketCheck}
      bodyClassName="p-2 sm:p-3"
      action={
        <button type="button" className="btn btn-soft btn-sm" onClick={onNew}>
          <Plus className="h-4 w-4" aria-hidden /> Request
        </button>
      }
    >
      {data.passes.length === 0 ? (
        <EmptyBlock compact icon={DoorOpen} title="No gate passes yet" text="Going out or home? Request a pass here and wait for the warden's approval." />
      ) : (
        <ul className="max-h-[30rem] divide-y divide-slate-100 overflow-y-auto dark:divide-slate-800">
          {data.passes.map((p) => (
            <PassRow key={p.id} p={p} />
          ))}
        </ul>
      )}
    </Section>
  );
}
