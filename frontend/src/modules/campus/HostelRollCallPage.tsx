import { useEffect, useMemo, useState } from 'react';
import { Link, useBlocker, useSearchParams } from 'react-router-dom';
import clsx from 'clsx';
import { BedDouble, Building2, CalendarDays, History, MoonStar, Phone, Save, UserCheck, UserX, Users, DoorOpen } from 'lucide-react';
import { Alert, Avatar, Badge, Button, Card, CardHeader, EmptyState, Input, PageHeader, SearchInput, Select, Skeleton, StatTile, useConfirm, useToast } from '@/components/ui';
import { api, ApiError } from '@/lib/api';
import { useApi } from '@/lib/queries';
import { useAuth } from '@/lib/auth';
import { formatDate, formatDateTime, isoDate, telHref } from '@/lib/format';
import { useHostelRefresh } from './hostel/AllocationDialogs';
import { type HostelStat } from './hostel/shared';

type Mark = 'present' | 'absent' | 'leave';
interface Resident {
  student_id: number; name: string; student_uid: string; photo: string | null; phone: string | null; room_no: string; block: string | null; floor: string; bed_no: string | null;
  pass_no: string | null; saved: boolean; status: Mark; remarks: string;
}
interface Sheet {
  hostel: { id: number; name: string; code: string };
  date: string; taken: boolean; editable: boolean; marked_by: string | null; marked_at: string | null; rows: Resident[];
  history: { date: string; total: number; present: number; absent: number; on_leave: number }[];
}
const MARKS: { key: Mark; label: string; on: string }[] = [
  { key: 'present', label: 'Present', on: 'bg-emerald-600 text-white' },
  { key: 'absent', label: 'Absent', on: 'bg-red-600 text-white' },
  { key: 'leave', label: 'On leave', on: 'bg-amber-500 text-slate-900' },
];

export default function HostelRollCallPage() {
  const { can } = useAuth();
  const toast = useToast();
  const confirm = useConfirm();
  const refresh = useHostelRefresh();
  const [params, setParams] = useSearchParams();
  const today = isoDate(new Date());
  const { data: overview, isLoading: loadingHostels, error: hostelsError } = useApi<{ hostels: HostelStat[] }>(['hostel', 'overview'], 'hostel/overview');
  const hostels = useMemo(() => overview?.hostels ?? [], [overview]);
  const hostelId = Number(params.get('hostel')) || hostels[0]?.id || 0;
  const date = /^\d{4}-\d{2}-\d{2}$/.test(String(params.get('date'))) ? String(params.get('date')) : today;
  const { data: s, isLoading, error } = useApi<Sheet>(['hostel', 'roll-call', hostelId, date], `hostel/roll-call/${hostelId}`, { date }, { enabled: !!hostelId });
  const [marks, setMarks] = useState<Record<number, { status: Mark; remarks: string }>>({});
  const [touched, setTouched] = useState(false);
  const [q, setQ] = useState('');
  const [only, setOnly] = useState<Mark | ''>('');
  const [busy, setBusy] = useState(false);
  const canEdit = can('hostel', 'edit') && !!s?.editable;
  const failed = error || hostelsError;

  useEffect(() => {
    if (s) {
      setMarks(Object.fromEntries(s.rows.map((r) => [r.student_id, { status: r.status, remarks: r.remarks }])));
      setTouched(false);
    }
  }, [s]);

  // leaving the page (menu, link, reload, closing the tab) with unsaved marks asks first
  useEffect(() => {
    if (!touched) return;
    const ask = (e: BeforeUnloadEvent) => e.preventDefault();
    window.addEventListener('beforeunload', ask);
    return () => window.removeEventListener('beforeunload', ask);
  }, [touched]);
  const blocker = useBlocker(({ currentLocation, nextLocation }) => touched && currentLocation.pathname !== nextLocation.pathname);
  useEffect(() => {
    if (blocker.state !== 'blocked') return;
    void confirm({ title: 'Leave without saving?', message: 'The marks of this roll call are not saved.', confirmText: 'Leave', danger: true }).then((ok) => (ok ? blocker.proceed() : blocker.reset()));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [blocker.state]);

  const count = useMemo(() => {
    const c = { present: 0, absent: 0, leave: 0 };
    Object.values(marks).forEach((m) => { c[m.status] += 1; });
    return c;
  }, [marks]);
  const rooms = useMemo(() => {
    const needle = q.trim().toLowerCase();
    const groups = new Map<string, { title: string; rows: Resident[] }>();
    (s?.rows ?? []).forEach((r) => {
      if (needle && !`${r.name} ${r.student_uid} ${r.room_no}`.toLowerCase().includes(needle)) return;
      if (only && marks[r.student_id]?.status !== only) return;
      const key = `${r.block ?? ''}|${r.room_no}`;
      if (!groups.has(key)) groups.set(key, { title: `Room ${r.room_no}${r.block ? ` · ${r.block}` : ''}`, rows: [] });
      groups.get(key)!.rows.push(r);
    });
    return [...groups.entries()];
  }, [s, q, only, marks]);

  const go = async (next: { hostel?: string; date?: string }) => {
    if (touched && !(await confirm({ title: 'Leave without saving?', message: 'The marks of this roll call are not saved.', confirmText: 'Leave', danger: true }))) return;
    const p = new URLSearchParams(params);
    if (next.hostel) p.set('hostel', next.hostel);
    if (next.date) p.set('date', next.date);
    setParams(p, { replace: true });
  };
  const set = (id: number, patch: Partial<{ status: Mark; remarks: string }>) => {
    setTouched(true);
    if (params.get('date') !== date) {
      // keep the night that is being marked, also when the clock passes midnight
      const p = new URLSearchParams(params);
      p.set('date', date);
      setParams(p, { replace: true });
    }
    setMarks((m) => ({ ...m, [id]: { ...m[id], ...patch } }));
  };
  const save = async () => {
    if (!s) return;
    setBusy(true);
    try {
      const res = await api.post(`hostel/roll-call/${hostelId}`, { date, marks: s.rows.map((r) => ({ student_id: r.student_id, ...marks[r.student_id] })) });
      toast.success(res.message);
      setTouched(false);
      await refresh();
    } catch (e) {
      toast.error((e as ApiError).message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <PageHeader
        title="Night Roll Call"
        description="Mark who is in the hostel at night. Residents out on a gate pass are suggested as “On leave”."
        breadcrumbs={[{ label: 'Hostel', to: '/hostel' }, { label: 'Roll Call' }]}
        actions={
          <>
            <Select aria-label="Hostel" className="!w-auto" value={String(hostelId || '')} onChange={(e) => void go({ hostel: e.target.value })} options={hostels.map((h) => ({ value: h.id, label: h.name }))} />
            <Input type="date" aria-label="Date" className="!w-auto" max={today} value={date} onChange={(e) => e.target.value && void go({ date: e.target.value })} />
            {canEdit && !!s?.rows.length && <Button icon={Save} loading={busy} disabled={s.taken && !touched} onClick={() => void save()}>{s.taken ? 'Save changes' : 'Save roll call'}</Button>}
          </>
        }
      />
      {failed && <Alert variant="error" title="Unable to load the roll call" className="mb-6">{(failed as Error).message}</Alert>}
      {!loadingHostels && !hostelsError && hostels.length === 0 ? (
        <Card><EmptyState icon={Building2} title="No hostels yet" description="Add a hostel and allot rooms first." action={<Button to="/hostel/rooms?tab=hostels" icon={Building2}>Add hostel</Button>} /></Card>
      ) : failed ? null : (
        <div className="grid grid-cols-1 gap-6 xl:grid-cols-4">
          <div className="space-y-6 xl:col-span-3">
            {s && s.rows.length > 0 && (
              <Alert variant={touched ? 'warning' : s.taken ? 'success' : s.editable ? 'info' : 'warning'}
                title={touched ? 'Changes are not saved yet' : s.taken ? `Roll call of ${formatDate(s.date)} is saved` : s.editable ? `Roll call of ${formatDate(s.date)} is not taken yet` : 'No roll call was taken on this date'}>
                {s.taken && s.marked_at ? `${s.marked_by ?? 'Staff'}, ${formatDateTime(s.marked_at)}. ` : ''}
                {!s.editable ? 'A roll call can be changed for 7 days.' : !s.taken ? 'Check the marks below, then save.' : ''}
              </Alert>
            )}
            <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
              <StatTile label="Residents" icon={Users} tone="navy" value={s?.rows.length ?? 0} />
              <StatTile label="Present" icon={UserCheck} tone="green" value={count.present} />
              <StatTile label="Absent" icon={UserX} tone="red" value={count.absent} />
              <StatTile label="On leave" icon={DoorOpen} tone="amber" value={count.leave} />
            </div>
            <Card>
              <CardHeader
                title={s ? s.hostel.name : 'Residents'}
                subtitle="Sorted by room"
                icon={MoonStar}
                actions={
                  <div className="flex flex-wrap items-center gap-2">
                    <SearchInput value={q} onChange={setQ} placeholder="Name, ID or room" size="sm" className="w-44" />
                    <Select aria-label="Show" inputSize="sm" className="!w-auto" value={only} onChange={(e) => setOnly(e.target.value as Mark | '')} options={MARKS.map((m) => ({ value: m.key, label: m.label }))} placeholder="Everyone" />
                  </div>
                }
              />
              <div className="card-body">
                {isLoading || !s ? (
                  <div className="space-y-3">{[0, 1, 2, 3, 4].map((i) => <Skeleton key={i} className="h-14" />)}</div>
                ) : s.rows.length === 0 ? (
                  <EmptyState icon={BedDouble} title="Nobody stays here on this date" description="Allot rooms first, then take the roll call." action={<Button to="/hostel/allocations" variant="secondary">Room allocation</Button>} className="py-10" />
                ) : rooms.length === 0 ? (
                  <EmptyState icon={Users} title="No resident matches" description="Clear the search or the filter." className="py-10" />
                ) : (
                  <div className="space-y-5">
                    {rooms.map(([key, g]) => (
                      <section key={key}>
                        <h3 className="mb-1 text-xs font-semibold text-slate-500 dark:text-slate-400">{g.title}</h3>
                        <ul className="divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-700">
                          {g.rows.map((r) => {
                            const m = marks[r.student_id] ?? { status: r.status, remarks: r.remarks };
                            return (
                              <li key={r.student_id} className={clsx('flex flex-wrap items-center gap-3 p-3', m.status === 'absent' && 'bg-red-50/60 dark:bg-red-500/10')}>
                                <Avatar name={r.name} src={r.photo} size="sm" />
                                <div className="min-w-[9rem] flex-1">
                                  <Link to={`/students/${r.student_id}`} className="block truncate text-sm font-semibold text-slate-900 hover:text-brand-700 dark:text-white">{r.name}</Link>
                                  <p className="truncate text-xs text-slate-500 dark:text-slate-400">{r.student_uid}{r.bed_no ? ` · Bed ${r.bed_no}` : ''}</p>
                                </div>
                                {r.pass_no && <Badge color="purple">Pass {r.pass_no}</Badge>}
                                {m.status === 'absent' && r.phone && <a href={telHref(r.phone)} className="btn btn-secondary btn-xs"><Phone className="h-3.5 w-3.5" aria-hidden /> Call</a>}
                                {(m.status !== 'present' || m.remarks) && (
                                  <Input inputSize="sm" aria-label={`Remark for ${r.name}`} placeholder="Remark" maxLength={190} disabled={!canEdit} value={m.remarks} onChange={(e) => set(r.student_id, { remarks: e.target.value })} className="!w-40" />
                                )}
                                <div role="radiogroup" aria-label={`Mark ${r.name}`} className="flex overflow-hidden rounded-lg border border-slate-200 dark:border-slate-700">
                                  {MARKS.map((o) => (
                                    <button key={o.key} type="button" role="radio" aria-checked={m.status === o.key} disabled={!canEdit} onClick={() => set(r.student_id, { status: o.key })}
                                      className={clsx('px-2.5 py-1.5 text-xs font-semibold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-600 disabled:cursor-not-allowed', m.status === o.key ? o.on : 'bg-white text-slate-600 enabled:hover:bg-slate-50 dark:bg-slate-900 dark:text-slate-300 dark:enabled:hover:bg-slate-800')}>
                                      {o.label}
                                    </button>
                                  ))}
                                </div>
                              </li>
                            );
                          })}
                        </ul>
                      </section>
                    ))}
                    {canEdit && (touched || !s.taken) && (
                      <div className="sticky bottom-3 z-10 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-soft dark:border-slate-700 dark:bg-slate-900">
                        <p className="text-sm text-slate-600 dark:text-slate-300">
                          {count.present} present · {count.leave} on leave · <strong className={count.absent ? 'text-red-600 dark:text-red-400' : ''}>{count.absent} absent</strong>
                        </p>
                        <Button size="sm" icon={Save} loading={busy} onClick={() => void save()}>Save roll call</Button>
                      </div>
                    )}
                  </div>
                )}
              </div>
            </Card>
          </div>
          <Card className="self-start">
            <CardHeader title="Last 14 days" subtitle="Saved roll calls" icon={History} />
            <div className="card-body">
              {!s ? <Skeleton className="h-40" /> : s.history.length === 0 ? (
                <EmptyState icon={CalendarDays} title="Nothing saved yet" className="py-8" />
              ) : (
                <ul className="space-y-1">
                  {s.history.map((h) => (
                    <li key={h.date}>
                      <button type="button" onClick={() => void go({ date: h.date })} className={clsx('w-full rounded-lg px-3 py-2 text-left hover:bg-slate-50 dark:hover:bg-slate-800', h.date === s.date && 'bg-brand-50 dark:bg-brand-500/10')}>
                        <span className="block text-sm font-semibold text-slate-900 dark:text-white">{formatDate(h.date)}</span>
                        <span className="text-xs text-slate-500 dark:text-slate-400">
                          {h.present} present · {h.on_leave} on leave · <span className={h.absent ? 'font-semibold text-red-600 dark:text-red-400' : ''}>{h.absent} absent</span>
                        </span>
                      </button>
                    </li>
                  ))}
                </ul>
              )}
            </div>
          </Card>
        </div>
      )}
    </>
  );
}
