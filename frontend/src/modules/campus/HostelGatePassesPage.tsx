import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import clsx from 'clsx';
import { AlarmClock, CalendarCheck, Check, CheckCheck, CircleCheck, Clock, DoorOpen, Inbox, LogIn, LogOut, Phone, Plus, Printer, X } from 'lucide-react';
import { Alert, Avatar, Button, Card, CardHeader, EmptyState, PageHeader, Skeleton, StatCard, Stagger, StatusBadge, Tabs, useToast } from '@/components/ui';
import { CrudFormModal, CrudTable } from '@/components/crud';
import { api, ApiError } from '@/lib/api';
import { useApi, useCrudMeta } from '@/lib/queries';
import { useAuth } from '@/lib/auth';
import { formatDateTime, telHref } from '@/lib/format';
import { useHostelRefresh } from './hostel/AllocationDialogs';
import { GatePassDrawer, usePassActions } from './hostel/GatePassDrawer';
import { PASS_COLORS, PASS_STATUS, openHostelPrint } from './hostel/shared';

interface Pass {
  id: number; pass_no: string; type_label: string; leave_at: string; return_by: string; destination: string; reason: string; contact_phone: string | null; guardian_informed: boolean;
  hostel_code: string; room_no: string | null; student_name: string; student_uid: string; photo: string | null; late_by: string | null;
}
interface Stats { pending: number; out_now: number; late: number; leaving_today: number; due_today: number; pending_list: Pass[]; out_list: Pass[] }

const TABS = [
  { key: 'all', label: 'All passes' },
  { key: 'pending', label: 'Waiting' },
  { key: 'approved', label: 'Approved' },
  { key: 'out', label: 'Out' },
  { key: 'returned', label: 'Returned' },
  { key: 'rejected', label: 'Not approved' },
];

export default function HostelGatePassesPage() {
  const { can } = useAuth();
  const toast = useToast();
  const refresh = useHostelRefresh();
  const { run, busy, dialog } = usePassActions();
  const [params, setParams] = useSearchParams();
  const status = TABS.some((t) => t.key === params.get('status')) ? String(params.get('status')) : 'all';
  const { data: s, isLoading, error } = useApi<Stats>(['crud', 'hostel_leaves', 'stats'], 'hostel/leaves/stats', undefined, { refetchInterval: 60_000 });
  const { data: meta } = useCrudMeta('hostel_leaves');
  const [creating, setCreating] = useState(!!params.get('new'));
  const [viewId, setViewId] = useState<number | null>(Number(params.get('view')) || null);
  const canEdit = can('hostel', 'edit');

  useEffect(() => {
    const v = Number(params.get('view')) || null;
    if (v) setViewId(v);
  }, [params]);

  const setParam = (key: string, value: string | null) => {
    const next = new URLSearchParams(params);
    if (value) next.set(key, value);
    else next.delete(key);
    if (key === 'status') next.delete('page');
    setParams(next, { replace: true });
  };
  const bulk = (action: 'approve' | 'return') => async (ids: number[], clear: () => void) => {
    try {
      const res = await api.post('crud/hostel_leaves/bulk', { action, ids });
      toast.success(res.message);
      clear();
      await refresh();
    } catch (e) {
      toast.error((e as ApiError).message);
    }
  };

  const line = (p: Pass, kind: 'pending' | 'out') => (
    <li key={p.id} className="flex flex-wrap items-center gap-3 py-3">
      <Avatar name={p.student_name} src={p.photo} size="md" />
      <button type="button" onClick={() => setViewId(p.id)} className="min-w-[12rem] flex-1 text-left">
        <p className="text-sm font-semibold text-slate-900 hover:text-brand-700 dark:text-white">
          {p.student_name}
          <span className="font-normal text-slate-500"> · {p.type_label} · {p.destination}</span>
        </p>
        <p className={clsx('mt-0.5 text-xs', p.late_by ? 'font-semibold text-red-600 dark:text-red-400' : 'text-slate-500 dark:text-slate-400')}>
          {kind === 'pending'
            ? `${p.hostel_code}${p.room_no ? ` · Room ${p.room_no}` : ''} · ${formatDateTime(p.leave_at)} to ${formatDateTime(p.return_by)}`
            : p.late_by ? `Late by ${p.late_by} · return was ${formatDateTime(p.return_by)}` : `Back by ${formatDateTime(p.return_by)} · ${p.hostel_code}${p.room_no ? ` · Room ${p.room_no}` : ''}`}
        </p>
        {kind === 'pending' && <p className="mt-0.5 line-clamp-2 text-xs text-slate-500 dark:text-slate-400">{p.reason}{p.guardian_informed ? ' · family informed' : ' · family not informed'}</p>}
      </button>
      <div className="flex gap-1.5">
        {kind === 'out' && p.contact_phone && <a href={telHref(p.contact_phone)} className="btn btn-secondary btn-xs" aria-label={`Call ${p.student_name}`}><Phone className="h-3.5 w-3.5" aria-hidden /> Call</a>}
        {canEdit && kind === 'pending' && (
          <>
            <Button size="xs" variant="secondary" icon={X} onClick={() => void run(p, 'reject')} aria-label={`Do not approve the pass of ${p.student_name}`}>No</Button>
            <Button size="xs" icon={Check} loading={busy === `approve-${p.id}`} onClick={() => void run(p, 'approve')}>Approve</Button>
          </>
        )}
        {canEdit && kind === 'out' && <Button size="xs" icon={LogIn} loading={busy === `return-${p.id}`} onClick={() => void run(p, 'return')}>Returned</Button>}
      </div>
    </li>
  );

  return (
    <>
      <PageHeader
        title="Gate Passes"
        description="Outings, night outs and home visits of hostel residents: approve, mark out, mark returned."
        breadcrumbs={[{ label: 'Hostel', to: '/hostel' }, { label: 'Gate Passes' }]}
        actions={can('hostel', 'create') && <Button icon={Plus} onClick={() => setCreating(true)}>New gate pass</Button>}
      />
      {error && <Alert variant="error" title="Unable to load the gate passes" className="mb-6">{(error as Error).message}</Alert>}

      <Stagger className="mb-6 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5" step={50}>
        {[
          <StatCard key="pending" label="Waiting for approval" icon={Inbox} tone="amber" loading={isLoading} value={s?.pending ?? 0} hint="Requests from the portal" to="/hostel/gate-passes?status=pending" />,
          <StatCard key="leaving" label="Leaving today" icon={LogOut} tone="blue" loading={isLoading} value={s?.leaving_today ?? 0} hint="Approved, not out yet" to="/hostel/gate-passes?status=approved" />,
          <StatCard key="out" label="Out now" icon={DoorOpen} tone="purple" loading={isLoading} value={s?.out_now ?? 0} hint="Not back yet" to="/hostel/gate-passes?status=out" />,
          <StatCard key="due" label="Due back today" icon={CalendarCheck} tone="green" loading={isLoading} value={s?.due_today ?? 0} hint="Return time is today" />,
          <StatCard key="late" label="Late" icon={AlarmClock} tone="red" loading={isLoading} value={s?.late ?? 0} hint="Return time is over" to="/hostel/gate-passes?f.late=now" />,
        ]}
      </Stagger>

      <div className="mb-6 grid grid-cols-1 gap-6 xl:grid-cols-2">
        <Card>
          <CardHeader title="Waiting for approval" subtitle="Earliest departure first" icon={Clock} />
          <div className="card-body max-h-[26rem] overflow-y-auto !pt-0">
            {isLoading || !s ? <div className="space-y-3">{[0, 1, 2].map((i) => <Skeleton key={i} className="h-14" />)}</div> : s.pending_list.length === 0 ? (
              <EmptyState icon={CircleCheck} title="Nothing is waiting" description="New requests from the student portal appear here." className="py-8" />
            ) : <ul className="divide-y divide-slate-100 dark:divide-slate-800">{s.pending_list.map((p) => line(p, 'pending'))}</ul>}
          </div>
        </Card>
        <Card>
          <CardHeader title="Out now" subtitle="Late residents first" icon={DoorOpen} />
          <div className="card-body max-h-[26rem] overflow-y-auto !pt-0">
            {isLoading || !s ? <div className="space-y-3">{[0, 1, 2].map((i) => <Skeleton key={i} className="h-14" />)}</div> : s.out_list.length === 0 ? (
              <EmptyState icon={CheckCheck} title="Everyone is in" description="Residents marked out at the gate appear here." className="py-8" />
            ) : <ul className="divide-y divide-slate-100 dark:divide-slate-800">{s.out_list.map((p) => line(p, 'out'))}</ul>}
          </div>
        </Card>
      </div>

      <Tabs tabs={TABS} value={status} onChange={(k) => setParam('status', k === 'all' ? null : k)} variant="pills" className="mb-4" />
      <CrudTable
        key={status}
        module="hostel_leaves"
        urlState
        scope={status === 'all' ? {} : { status }}
        title="Gate pass register"
        addLabel="New gate pass"
        onCreate={() => setCreating(true)}
        onView={(r) => setViewId(Number(r.id))}
        canEdit={(r) => ['pending', 'approved'].includes(String(r.status))}
        canDelete={(r) => r.status !== 'out'}
        emptyTitle="No gate passes"
        emptyText="Passes requested in the student portal or written by the hostel office appear here."
        renderers={{
          pass_no: (r) => <button type="button" onClick={() => setViewId(Number(r.id))} className="whitespace-nowrap font-mono text-xs text-brand-700 hover:underline dark:text-brand-300">{String(r.pass_no)}</button>,
          state: (r) => (
            <div className="leading-tight">
              <StatusBadge status={String(r.state)} label={PASS_STATUS[String(r.state)]} colors={PASS_COLORS} />
              {!!r.late_by && <p className="mt-0.5 whitespace-nowrap text-[11px] text-red-600 dark:text-red-400">late by {String(r.late_by)}</p>}
            </div>
          ),
        }}
        rowMenu={(r) => {
          const p = { id: Number(r.id), pass_no: String(r.pass_no), student_name: String(r.student_name) };
          return [
            canEdit && ['pending', 'rejected'].includes(String(r.status)) && { label: 'Approve', icon: Check, onClick: () => void run(p, 'approve') },
            canEdit && ['pending', 'approved'].includes(String(r.status)) && { label: 'Do not approve', icon: X, onClick: () => void run(p, 'reject') },
            canEdit && r.status === 'approved' && { label: 'Mark out', icon: LogOut, onClick: () => void run(p, 'out') },
            canEdit && r.status === 'out' && { label: 'Mark returned', icon: LogIn, onClick: () => void run(p, 'return') },
            ['approved', 'out', 'returned'].includes(String(r.status)) && { label: 'Print gate pass', icon: Printer, onClick: () => openHostelPrint(`gate-pass/${r.id}`) },
          ];
        }}
        bulkActions={canEdit ? [{ label: 'Approve', icon: Check, onClick: bulk('approve') }, { label: 'Mark returned', icon: LogIn, onClick: bulk('return') }] : []}
        onSaved={() => void refresh()}
      />

      {dialog}
      <CrudFormModal
        open={creating}
        onClose={() => {
          setCreating(false);
          if (params.get('new')) setParam('new', null);
        }}
        meta={meta}
        module="hostel_leaves"
        title="New gate pass"
        onSaved={() => void refresh()}
      />
      <GatePassDrawer
        id={viewId}
        onClose={() => {
          setViewId(null);
          if (params.get('view')) setParam('view', null);
        }}
      />
    </>
  );
}
