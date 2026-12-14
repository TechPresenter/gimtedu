import { useEffect, useMemo, useState } from 'react';
import clsx from 'clsx';
import { UserMinus, UserPlus } from 'lucide-react';
import { Alert, Avatar, Button, EmptyState, Modal, SearchInput, Skeleton, useToast } from '@/components/ui';
import { api, type ApiError } from '@/lib/api';
import { useAuth, useZone } from '@/lib/auth';
import { useApi } from '@/lib/queries';
import { LEVEL_LABEL, countLabel, recordWord, type Assignee, type ZoneTable, type ZoneTarget } from './types';
import { ZoneBadge } from './ZoneBadge';

/** People who can get a record of the zone (null / undefined = everybody this login may choose). */
export function useAssignees(module: 'enquiries' | 'admissions', zoneId?: number | null, enabled = true) {
  return useApi<Assignee[]>(['zone-assignees', module, zoneId ?? 0], 'zones/assignees', { module, zone_id: zoneId || undefined }, { enabled, staleTime: 60_000 });
}

export const assigneeModule = (table: ZoneTable): 'enquiries' | 'admissions' => (table === 'admissions' ? 'admissions' : 'enquiries');

/** The one zone of all records, or undefined when they differ or are not known. */
export function commonZone(records: ZoneTarget[]): number | null | undefined {
  const zones = new Set(records.map((r) => r.zone_id));
  return zones.size === 1 ? [...zones][0] : undefined;
}

interface AssignModalProps {
  /** null = closed */
  target: { table: ZoneTable; records: ZoneTarget[] } | null;
  onClose: () => void;
  onDone: (message: string) => void;
}

/** Give records to a person (or take them back). The server checks that the person works in the zone of every record. */
export function AssignModal({ target, onClose, onDone }: AssignModalProps) {
  const toast = useToast();
  const { can } = useAuth();
  const { headOffice } = useZone();
  const table = target?.table ?? 'enquiries';
  const records = useMemo(() => target?.records ?? [], [target]);
  const zone = commonZone(records);
  const { data: people = [], isLoading, error: loadError } = useAssignees(assigneeModule(table), zone, !!target);
  const currentId = records.length && records.every((r) => r.person_id !== undefined && r.person_id === records[0].person_id) ? records[0].person_id ?? 0 : undefined;
  const [picked, setPicked] = useState<number | null>(null); // 0 = nobody
  const [q, setQ] = useState('');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  useEffect(() => {
    setPicked(null);
    setQ('');
    setError('');
  }, [target]);

  const groups = useMemo(() => {
    const word = q.trim().toLowerCase();
    const list = people.filter((p) => !word || `${p.name} ${p.zone_names} ${p.designation ?? ''}`.toLowerCase().includes(word));
    return (['own', 'zone', 'all'] as const).map((level) => ({ level, rows: list.filter((p) => p.level === level) })).filter((g) => g.rows.length);
  }, [people, q]);

  const save = async () => {
    if (picked === null) {
      setError('Select a person.');
      return;
    }
    setSaving(true);
    setError('');
    try {
      const ids = records.map((r) => r.id);
      // enquiries and applications have their own action: same checks, and the person also gets the WhatsApp message
      const res = table === 'enquiries' || table === 'admissions'
        ? await api.post(`crud/${table}/bulk`, { action: 'assign', ids, value: picked || null })
        : await api.post('zones/assign', { table, ids, user_id: picked || null });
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
  const what = one?.name || countLabel(table, records.length);
  const row = 'flex w-full items-center gap-3 rounded-xl border px-3 py-2 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500/50 disabled:cursor-not-allowed disabled:opacity-60';
  const tone = (on: boolean) => (on ? 'border-brand-600 bg-brand-50 dark:border-brand-400 dark:bg-brand-500/15' : 'border-slate-200 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800/60');
  return (
    <Modal
      open={!!target}
      onClose={onClose}
      static={saving}
      size="md"
      title={`Give ${what} to`}
      description={zone === undefined ? (records.length > 1 ? 'Choose a person who works in the zone of all selected records.' : undefined) : <span className="inline-flex flex-wrap items-center gap-1.5">Zone: <ZoneBadge plain id={zone} className="!text-sm" /></span>}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={saving}>Cancel</Button>
          <Button icon={picked === 0 ? UserMinus : UserPlus} onClick={save} loading={saving} disabled={picked === null || picked === currentId}>{picked === 0 ? 'Take back' : 'Give'}</Button>
        </>
      }
    >
      {error && <Alert variant="error" className="mb-4">{error}</Alert>}
      {loadError ? (
        <Alert variant="error" title="Unable to load the people">{(loadError as ApiError).message}</Alert>
      ) : isLoading ? (
        <div className="space-y-2">{[0, 1, 2, 3].map((i) => <Skeleton key={i} className="h-12 w-full !rounded-xl" />)}</div>
      ) : (
        <div className="space-y-4">
          {people.length > 6 && <SearchInput value={q} onChange={setQ} placeholder="Search name or zone…" size="sm" />}
          {people.length === 0 && (
            <EmptyState
              icon={UserPlus}
              title={zone ? 'Nobody works in this zone yet' : 'No people found'}
              description={`Add a login that can work with ${recordWord(table, 2)}.`}
              action={headOffice && can('users', 'create') ? <Button size="sm" to="/users?add=1">Add a login</Button> : undefined}
              className="!py-8"
            />
          )}
          {people.length > 0 && groups.length === 0 && <p className="py-6 text-center text-sm text-slate-500">No person matches “{q}”.</p>}
          <div role="radiogroup" aria-label="Person" className="space-y-4">
            {groups.map((g) => (
              <div key={g.level}>
                <p className="mb-1.5 text-xs font-semibold text-slate-500 dark:text-slate-400">{g.level === 'all' ? 'Head Office' : `${LEVEL_LABEL[g.level]}s`}</p>
                <ul className="space-y-1.5">
                  {g.rows.map((p) => {
                    // a record without a zone moves into the zone of the person, so the person must have exactly one
                    const unclear = zone === null && p.level !== 'all' && p.zones.length > 1;
                    return (
                      <li key={p.id}>
                        <button type="button" role="radio" aria-checked={picked === p.id} disabled={unclear} onClick={() => setPicked(p.id)} className={clsx(row, tone(picked === p.id))}>
                          <Avatar name={p.name} src={p.avatar} size="sm" />
                          <span className="min-w-0 flex-1 leading-tight">
                            <span className="block truncate text-sm font-semibold text-slate-900 dark:text-white">{p.name}</span>
                            <span className="block truncate text-xs text-slate-500 dark:text-slate-400">{unclear ? `Works in ${p.zone_names}. Move the record to a zone first.` : `${p.level === 'all' && p.designation ? p.designation : LEVEL_LABEL[p.level]} · ${p.zone_names}`}</span>
                          </span>
                          {currentId === p.id && <span className="badge badge-green shrink-0">Has it now</span>}
                        </button>
                      </li>
                    );
                  })}
                </ul>
              </div>
            ))}
            {currentId !== 0 && (
              <button type="button" role="radio" aria-checked={picked === 0} onClick={() => setPicked(0)} className={clsx(row, tone(picked === 0))}>
                <span className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300"><UserMinus className="h-4 w-4" aria-hidden /></span>
                <span className="min-w-0 flex-1 leading-tight">
                  <span className="block text-sm font-semibold text-slate-900 dark:text-white">Nobody</span>
                  <span className="block text-xs text-slate-500 dark:text-slate-400">Take back. The zonal head and the Head Office still see it.</span>
                </span>
              </button>
            )}
          </div>
          <p className="text-xs text-slate-500 dark:text-slate-400">
            The person gets a notification.{zone === null && groups.some((g) => g.level !== 'all') && ` A ${recordWord(table)} without a zone moves into the zone of the person.`}
          </p>
        </div>
      )}
    </Modal>
  );
}
