import { useEffect, useMemo, useState } from 'react';
import clsx from 'clsx';
import { ArrowRightLeft } from 'lucide-react';
import { Alert, Button, Field, Modal, Select, Textarea, useToast } from '@/components/ui';
import { api, type ApiError } from '@/lib/api';
import { useZone } from '@/lib/auth';
import { LEVEL_LABEL, PERSON_COLUMN, countLabel, type ZoneTable, type ZoneTarget } from './types';
import { assigneeModule, commonZone, useAssignees } from './AssignModal';
import { ZoneBadge, ZoneDot } from './ZoneBadge';

interface TransferModalProps {
  /** null = closed */
  target: { table: ZoneTable; records: ZoneTarget[] } | null;
  onClose: () => void;
  onDone: (message: string) => void;
}

/** Head Office moves records to another zone or to the Head Office list; the server moves the linked records too and keeps a history. */
export function TransferModal({ target, onClose, onDone }: TransferModalProps) {
  const toast = useToast();
  const { zones } = useZone();
  const table = target?.table ?? 'enquiries';
  const records = useMemo(() => target?.records ?? [], [target]);
  const from = commonZone(records);
  const [zone, setZone] = useState<number | null>(null); // 0 = Head Office list
  const [person, setPerson] = useState('');
  const [reason, setReason] = useState('');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  useEffect(() => {
    setZone(null);
    setPerson('');
    setReason('');
    setError('');
  }, [target]);

  const hasPerson = !!PERSON_COLUMN[table];
  const { data: people = [], isLoading } = useAssignees(assigneeModule(table), zone, !!target && zone !== null && hasPerson);
  // a zone login cannot see a record of the Head Office list, so only Head Office people are offered for it
  const choices = people.filter((p) => zone || p.level === 'all').sort((a, b) => Number(a.level === 'all') - Number(b.level === 'all'));
  const noCounsellor = !!zone && !isLoading && !people.some((p) => p.level === 'own');

  const save = async () => {
    if (zone === null) {
      setError('Select a zone.');
      return;
    }
    setSaving(true);
    setError('');
    try {
      const res = await api.post('zones/transfer', { table, ids: records.map((r) => r.id), zone_id: zone || null, user_id: person ? Number(person) : null, reason: reason.trim() });
      toast.success(res.message);
      onDone(res.message);
      onClose();
    } catch (e) {
      setError((e as ApiError).message);
    } finally {
      setSaving(false);
    }
  };

  const one = records.length === 1 ? records[0] : null;
  const pick = (id: number) => {
    setZone(id);
    setPerson('');
    setError('');
  };
  return (
    <Modal
      open={!!target}
      onClose={onClose}
      static={saving}
      size="md"
      title={`Move ${one?.name || countLabel(table, records.length)} to another zone`}
      description={from !== undefined ? <span className="inline-flex flex-wrap items-center gap-1.5">Now in: <ZoneBadge plain id={from} className="!text-sm" /></span> : undefined}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={saving}>Cancel</Button>
          <Button icon={ArrowRightLeft} onClick={save} loading={saving} disabled={zone === null}>Move</Button>
        </>
      }
    >
      <div className="space-y-5">
        {error && <Alert variant="error">{error}</Alert>}
        <div>
          <p className="form-label">New zone</p>
          <div role="radiogroup" aria-label="New zone" className="grid grid-cols-1 gap-2 min-[420px]:grid-cols-2">
            {[...zones, { id: 0, key: 'head-office', name: 'Head Office list', color: '' }].map((z) => {
              const here = from !== undefined && (from ?? 0) === z.id;
              return (
                <button key={z.id} type="button" role="radio" aria-checked={zone === z.id} disabled={here} onClick={() => pick(z.id)}
                  className={clsx('flex items-center gap-2.5 rounded-xl border px-3 py-2.5 text-left text-sm font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500/50 disabled:cursor-not-allowed disabled:opacity-50',
                    zone === z.id ? 'border-brand-600 bg-brand-50 text-brand-900 dark:border-brand-400 dark:bg-brand-500/15 dark:text-white' : 'border-slate-200 text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800/60')}>
                  <ZoneDot color={z.color} />
                  <span className="min-w-0 flex-1 truncate">{z.name}</span>
                  {here && <span className="text-xs font-normal text-slate-500">now</span>}
                </button>
              );
            })}
          </div>
        </div>
        {hasPerson && zone !== null && (
          <Field label="Person" htmlFor="transfer-person" hint={noCounsellor ? 'This zone has no counsellor yet. The zonal head sees it unassigned.' : zone ? 'Counsellors of the zone get new records one after the other.' : 'Without a person it waits in the Head Office list.'}>
            <Select id="transfer-person" value={person} onChange={(e) => setPerson(e.target.value)} disabled={isLoading} placeholder={zone === 0 ? 'Nobody' : noCounsellor ? 'Nobody (zonal head decides)' : 'Next counsellor in turn'}
              options={choices.map((p) => ({ value: p.id, label: `${p.name} (${LEVEL_LABEL[p.level]})` }))} />
          </Field>
        )}
        <Field label="Reason" htmlFor="transfer-reason" hint="Shown in the history of the record.">
          <Textarea id="transfer-reason" rows={2} maxLength={255} value={reason} onChange={(e) => setReason(e.target.value)} placeholder="e.g. The family lives in Patna" />
        </Field>
        {table !== 'contact_messages' && table !== 'hostel_interests' && (
          <p className="rounded-xl bg-slate-50 px-3.5 py-3 text-xs text-slate-600 dark:bg-slate-800/60 dark:text-slate-300">
            The enquiry, application, student record and WhatsApp contact of the same person move together. The old zone no longer sees them.
          </p>
        )}
      </div>
    </Modal>
  );
}
