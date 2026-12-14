import { useState } from 'react';
import { Link } from 'react-router-dom';
import clsx from 'clsx';
import { AlarmClock, CalendarClock, ClipboardList, MapPinned, Phone, PhoneCall, Sparkles, Users, type LucideIcon } from 'lucide-react';
import { Alert, Button, CountUp, DataTable, PersonCell, StatusBadge, type Column } from '@/components/ui';
import { ZoneDot } from '@/components/zones';
import type { ApiError } from '@/lib/api';
import { useZone } from '@/lib/auth';
import { formatDate, formatMoneyShort, formatNumber, formatPhone, isoDate, labelize, telHref, timeAgo } from '@/lib/format';
import { useApi } from '@/lib/queries';
import type { PerformanceRow, TeamRow } from '@/modules/zones/shared';
import { HUES, type Hue } from './hues';
import { Panel, PanelEmpty, PeriodSelect, ViewAll } from './Panel';
import type { MyWork } from './types';

type Can = (module: string, action?: 'view' | 'create' | 'edit') => boolean;
interface SessionRange { sessionStart: string; sessionEnd: string; can: Can }

type PeriodKey = '30' | 'month' | 'session';
const PERIODS: { value: PeriodKey; label: string }[] = [{ value: '30', label: 'Last 30 days' }, { value: 'month', label: 'This month' }, { value: 'session', label: 'This session' }];

function useRange(sessionStart: string, sessionEnd: string) {
  const [key, setKey] = useState<PeriodKey>('30');
  const today = isoDate();
  const start = new Date();
  start.setDate(start.getDate() - 29);
  const range = key === 'session' ? { from: sessionStart, to: sessionEnd < today ? sessionEnd : today } : key === 'month' ? { from: `${today.slice(0, 8)}01`, to: today } : { from: isoDate(start), to: today };
  return { range, select: <PeriodSelect label="Period of the figures" value={key} onChange={setKey} options={PERIODS} /> };
}

const num = (v: number, warn?: boolean) => <span className={clsx('tabular-nums', warn && v > 0 ? 'font-semibold text-amber-700 dark:text-amber-300' : !v && 'text-slate-400')}>{formatNumber(v)}</span>;

function LoadError({ error, retry }: { error: unknown; retry: () => void }) {
  return (
    <Alert variant="error" title="Unable to load the figures" className="mx-5 mb-5 sm:mx-6" action={<Button size="sm" variant="secondary" onClick={retry}>Retry</Button>}>
      {(error as ApiError).message}
    </Alert>
  );
}

/* ------------------------------------------------------------ Head Office: one row per zone */
const SUM_KEYS = ['leads', 'new', 'applications', 'confirmed', 'students', 'collected', 'due'] as const;

export function ZonesCard({ sessionStart, sessionEnd, can }: SessionRange) {
  const { range, select } = useRange(sessionStart, sessionEnd);
  const { data, isLoading, error, refetch } = useApi<{ rows: PerformanceRow[] }>(['zones', 'performance', 0, range], 'zones/performance', { ...range }, { placeholderData: (prev) => prev });
  const rows = data?.rows ?? [];
  const total = rows.length ? ({ ...rows[0], zone_id: -1, key: 'total', name: 'All zones', ...Object.fromEntries(SUM_KEYS.map((k) => [k, rows.reduce((n, r) => n + r[k], 0)])) } as PerformanceRow) : null;
  const columns: Column<PerformanceRow>[] = [
    {
      key: 'name', header: 'Zone',
      render: (r) => (r.key === 'total' ? r.name : (
        <span className="inline-flex items-center gap-2 whitespace-nowrap font-semibold text-slate-900 dark:text-white"><ZoneDot color={r.zone_id ? r.color : null} />{r.name}</span>
      )),
    },
    { key: 'leads', header: 'Leads', align: 'right', render: (r) => num(r.leads) },
    { key: 'new', header: 'Not called yet', align: 'right', render: (r) => num(r.new, r.key !== 'total') },
    { key: 'applications', header: 'Applications', align: 'right', render: (r) => num(r.applications) },
    { key: 'confirmed', header: 'Confirmed', align: 'right', render: (r) => num(r.confirmed) },
    { key: 'students', header: 'Students now', align: 'right', render: (r) => num(r.students) },
    ...(can('fees') ? ([
      { key: 'collected', header: 'Fees received', align: 'right', render: (r) => <span className="whitespace-nowrap tabular-nums">{formatMoneyShort(r.collected)}</span> },
      { key: 'due', header: 'Fees due now', align: 'right', render: (r) => <span className="whitespace-nowrap tabular-nums">{formatMoneyShort(r.due)}</span> },
    ] as Column<PerformanceRow>[]) : []),
  ];
  return (
    <Panel title="Zones" subtitle={`${formatDate(range.from)} to ${formatDate(range.to)}`} icon={MapPinned} hue="violet" action={<>{select}<ViewAll to="/zones" label="Open zones" /></>} bodyClassName="!px-0 !pb-0">
      {error ? <LoadError error={error} retry={() => void refetch()} /> : (
        <DataTable<PerformanceRow>
          columns={columns}
          rows={total ? [...rows, total] : rows}
          rowKey={(r) => r.key}
          loading={isLoading}
          skeletonRows={7}
          caption="Figures per zone"
          rowClassName={(r) => (r.key === 'total' ? 'bg-slate-50 font-semibold dark:bg-slate-800/50' : undefined)}
        />
      )}
    </Panel>
  );
}

/* ------------------------------------------------------------ Zonal head: people of the zone */
export function TeamCard({ sessionStart, sessionEnd, can }: SessionRange) {
  const { view, zones, headOffice } = useZone();
  const { range, select } = useRange(sessionStart, sessionEnd);
  const [picked, setPicked] = useState<number | null>(null);
  // Head Office: the zone of the top bar. A head of several zones can switch here.
  const zone = view ?? zones.find((z) => z.id === picked) ?? zones[0];
  const { data, isLoading, error, refetch } = useApi<{ rows: TeamRow[] }>(['zones', 'team', zone.id, range], `zones/${zone.id}/team`, { ...range });
  const columns: Column<TeamRow>[] = [
    { key: 'name', header: 'Person', render: (r) => <div className="min-w-[11rem] whitespace-nowrap"><PersonCell name={r.name} src={r.avatar} sub={r.role} /></div> },
    { key: 'leads', header: 'Leads', align: 'right', render: (r) => num(r.leads) },
    { key: 'new', header: 'Not called yet', align: 'right', render: (r) => num(r.new, true) },
    { key: 'followups_due', header: 'Follow-ups due', align: 'right', render: (r) => num(r.followups_due, true) },
    { key: 'applications', header: 'Applications', align: 'right', render: (r) => num(r.applications) },
    { key: 'confirmed', header: 'Confirmed', align: 'right', render: (r) => num(r.confirmed) },
    { key: 'last_login_at', header: 'Last sign-in', render: (r) => <span className="whitespace-nowrap text-xs text-slate-500 dark:text-slate-400">{r.last_login_at ? timeAgo(r.last_login_at) : 'Never'}</span> },
  ];
  return (
    <Panel
      title={<span className="inline-flex items-center gap-2">{headOffice ? `Team of the ${zone.name}` : 'My team'}<ZoneDot color={zone.color} /></span>}
      subtitle={`${headOffice ? '' : `${zone.name} · `}${formatDate(range.from)} to ${formatDate(range.to)}`}
      icon={Users}
      hue="violet"
      action={
        <>
          {!view && zones.length > 1 && <PeriodSelect label="Zone" value={String(zone.id)} onChange={(v) => setPicked(Number(v))} options={zones.map((z) => ({ value: String(z.id), label: z.name }))} />}
          {select}
          <ViewAll to="/zones" label="Open zone" />
        </>
      }
      bodyClassName="!px-0 !pb-0"
    >
      {error ? <LoadError error={error} retry={() => void refetch()} /> : (
        <DataTable<TeamRow>
          columns={columns}
          rows={data?.rows ?? []}
          loading={isLoading}
          skeletonRows={3}
          caption={`Team of the ${zone.name}`}
          empty={<PanelEmpty icon={Users} title="Nobody works in this zone yet" description={headOffice ? 'Add a login with the role Zonal Head or Zone Counsellor and choose this zone.' : 'Please ask the Head Office to add a login.'} />}
          actions={can('enquiries') ? (r) => <Button size="xs" variant="ghost" to={`/enquiries?f.assigned_to=${r.id}`}>Leads</Button> : undefined}
        />
      )}
    </Panel>
  );
}

/* ------------------------------------------------------------ Counsellor: own work */
function WorkTile({ to, label, value, icon: Icon, hue }: { to: string; label: string; value: number; icon: LucideIcon; hue: Hue }) {
  const h = HUES[hue];
  return (
    <Link to={to} className={clsx('flex items-center gap-3 rounded-2xl p-3 outline-none transition duration-300 hover:-translate-y-0.5 focus-visible:ring-2 focus-visible:ring-brand-500/40 motion-reduce:transition-none motion-reduce:hover:translate-y-0', h.tint, h.ring, h.glow)}>
      <span className={clsx('inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl', h.chip)}><Icon className="h-5 w-5" aria-hidden /></span>
      <span className="min-w-0">
        <span className="block font-display text-xl font-bold leading-tight tabular-nums text-slate-900 dark:text-white"><CountUp value={value} format={(n) => formatNumber(Math.round(n))} /></span>
        <span className="block text-xs text-slate-500 dark:text-slate-400">{label}</span>
      </span>
    </Link>
  );
}

export function MyWorkCard({ data }: { data: MyWork }) {
  const today = isoDate();
  return (
    <Panel title="My work today" subtitle="Leads and applications that were given to you" icon={PhoneCall} hue="violet" action={<ViewAll to="/enquiries" label="All my leads" />}>
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <WorkTile to="/enquiries?f.status=new" label="New leads to call" value={data.new} icon={Sparkles} hue="indigo" />
        <WorkTile to="/enquiries?f.followup=today" label="Follow-ups due today" value={data.due_today} icon={CalendarClock} hue="sky" />
        <WorkTile to="/enquiries?f.followup=overdue" label="Follow-ups overdue" value={data.overdue} icon={AlarmClock} hue="amber" />
        {data.applications !== null && <WorkTile to="/admissions/list" label="My open applications" value={data.applications} icon={ClipboardList} hue="emerald" />}
      </div>
      {data.leads.length === 0 ? (
        <PanelEmpty icon={PhoneCall} title="Nothing to call right now" description="New leads and follow-ups that are due will be listed here." />
      ) : (
        <ul className="mt-4 grid grid-cols-1 gap-x-8 lg:grid-cols-2" aria-label="Leads to call first">
          {data.leads.map((l) => (
            <li key={l.id} className="flex items-center gap-3 border-t border-slate-100 py-2.5 dark:border-slate-800">
              <Link to={`/enquiries?q=${encodeURIComponent(l.phone || l.name)}`} className="group min-w-0 flex-1 rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500/40">
                <span className="block truncate text-[13px] font-semibold text-slate-800 group-hover:text-brand-800 dark:text-slate-100 dark:group-hover:text-white">{l.name}</span>
                <span className="block truncate text-xs text-slate-500 dark:text-slate-400">{[l.program, l.city, l.source ? labelize(l.source) : null].filter(Boolean).join(' · ')}</span>
              </Link>
              <span className="flex shrink-0 flex-col items-end gap-1">
                <StatusBadge status={l.status} />
                <span className={clsx('text-[11px]', l.due && l.follow_up_date && l.follow_up_date < today ? 'font-semibold text-amber-700 dark:text-amber-300' : 'text-slate-400')}>
                  {l.due && l.follow_up_date ? (l.follow_up_date === today ? 'Follow-up today' : `Due since ${formatDate(l.follow_up_date)}`) : `Received ${timeAgo(l.created_at)}`}
                </span>
              </span>
              {l.phone && (
                <a href={telHref(l.phone)} className="btn-icon !h-9 !w-9 shrink-0 !rounded-lg" aria-label={`Call ${l.name}`} title={formatPhone(l.phone)}><Phone className="h-4 w-4" aria-hidden /></a>
              )}
            </li>
          ))}
        </ul>
      )}
    </Panel>
  );
}
