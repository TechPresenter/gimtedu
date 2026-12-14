import { Phone, TrendingUp, Users } from 'lucide-react';
import { Alert, Button, Card, CardHeader, DataTable, EmptyState, PersonCell, Reveal, Skeleton, type Column } from '@/components/ui';
import { ZoneDot } from '@/components/zones';
import type { ApiError } from '@/lib/api';
import { useAuth, useZone } from '@/lib/auth';
import { formatDate, formatMoneyShort, formatNumber, formatPercent, formatPhone, telHref, timeAgo } from '@/lib/format';
import { useApi } from '@/lib/queries';
import { PeriodPicker, type PerformanceRow, type Period, type PeriodState, type TeamRow, type ZoneInfo } from './shared';

const num = (v: number, warn?: boolean) => <span className={warn && v > 0 ? 'font-semibold text-amber-700 dark:text-amber-300' : v ? '' : 'text-slate-400'}>{formatNumber(v)}</span>;
/** Less side padding, so that all figures fit on a laptop. */
const tight = <T,>(c: Column<T>): Column<T> => ({ ...c, className: '!px-3 first:!pl-5 last:!pr-5', headerClassName: '!px-3 first:!pl-5 last:!pr-5' });
const range = (p: Period) => `${formatDate(p.from)} to ${formatDate(p.to)}`;

function LoadError({ error, retry, what }: { error: unknown; retry: () => void; what: string }) {
  return (
    <div className="card-body">
      <Alert variant="error" title={`Unable to load ${what}`} action={<Button size="sm" variant="secondary" onClick={retry}>Retry</Button>}>{(error as ApiError).message}</Alert>
    </div>
  );
}

/** One row per zone. Head Office opens the team of a zone from here. */
export function PerformanceCard({ periodState, selected, onSelect }: { periodState: PeriodState; selected?: number | null; onSelect?: (id: number) => void }) {
  const { can } = useAuth();
  const { view } = useZone();
  const { period } = periodState;
  const { data, isLoading, isFetching, error, refetch } = useApi<{ rows: PerformanceRow[] }>(['zones', 'performance', view?.id ?? 0, period], 'zones/performance', { ...period }, { placeholderData: (prev) => prev });
  const rows = data?.rows ?? [];
  const add = (key: 'leads' | 'new' | 'converted' | 'unassigned' | 'applications' | 'confirmed' | 'students' | 'collected' | 'due') => rows.reduce((n, r) => n + r[key], 0);
  const total: PerformanceRow | null = rows.length > 1 ? {
    zone_id: -1, key: 'total', name: 'Total', color: '', leads: add('leads'), new: add('new'), contacted: 0, converted: add('converted'), unassigned: add('unassigned'), applications: add('applications'),
    confirmed: add('confirmed'), students: add('students'), collected: add('collected'), due: add('due'), conversion: add('leads') ? (100 * add('converted')) / add('leads') : 0,
  } : null;
  const columns: Column<PerformanceRow>[] = [
    { key: 'name', header: 'Zone', render: (r) => (r.key === 'total' ? 'Total' : onSelect && r.zone_id ? (
      <button type="button" onClick={() => onSelect(r.zone_id as number)} aria-pressed={r.zone_id === selected} title={`Show the team of the ${r.name}`} className="inline-flex items-center gap-2 whitespace-nowrap rounded font-semibold text-slate-900 underline-offset-4 hover:text-brand-700 hover:underline dark:text-white dark:hover:text-brand-300"><ZoneDot color={r.color} />{r.name}</button>
    ) : (
      <span className="inline-flex items-center gap-2 whitespace-nowrap font-semibold text-slate-900 dark:text-white"><ZoneDot color={r.zone_id ? r.color : null} />{r.name}</span>
    )) },
    { key: 'leads', header: 'Leads', align: 'right', render: (r) => num(r.leads) },
    { key: 'new', header: 'Not called', align: 'right', render: (r) => num(r.new, r.key !== 'total') },
    { key: 'unassigned', header: 'Not given', align: 'right', render: (r) => num(r.unassigned) },
    { key: 'converted', header: 'Applied', align: 'right', render: (r) => <span className="whitespace-nowrap">{r.leads > 0 && <span className="mr-1.5 text-xs font-normal text-slate-400">{formatPercent(r.conversion)}</span>}{num(r.converted)}</span> },
    { key: 'applications', header: 'Applications', align: 'right', render: (r) => num(r.applications) },
    { key: 'confirmed', header: 'Confirmed', align: 'right', render: (r) => num(r.confirmed) },
    { key: 'students', header: 'Students', align: 'right', render: (r) => num(r.students) },
    ...(can('fees') ? [
      { key: 'collected', header: 'Received', align: 'right', render: (r) => <span className="whitespace-nowrap">{formatMoneyShort(r.collected)}</span> },
      { key: 'due', header: 'Fees due', align: 'right', render: (r) => <span className="whitespace-nowrap">{formatMoneyShort(r.due)}</span> },
    ] as Column<PerformanceRow>[] : []),
  ];
  return (
    <Card className="overflow-hidden">
      <CardHeader title="Figures per zone" subtitle={`${range(period)}${onSelect ? '. Click a zone to see its team.' : ''}`} icon={TrendingUp} actions={<PeriodPicker {...periodState} />} />
      {error ? <LoadError error={error} retry={() => void refetch()} what="the figures" /> : (
        <DataTable<PerformanceRow>
          columns={columns.map(tight)}
          rows={total ? [...rows, total] : rows}
          rowKey={(r) => r.key}
          loading={isLoading || isFetching}
          skeletonRows={6}
          caption="Figures per zone"
          rowClassName={(r) => (r.key === 'total' ? 'bg-slate-50 font-semibold dark:bg-slate-800/50' : onSelect && r.zone_id === selected ? 'bg-brand-50/60 dark:bg-brand-500/10' : undefined)}
        />
      )}
    </Card>
  );
}

/** One row per person of a zone. */
export function TeamCard({ zone, period }: { zone: Pick<ZoneInfo, 'id' | 'name' | 'color'>; period: Period }) {
  const { can } = useAuth();
  const { headOffice } = useZone();
  const { data, isLoading, isFetching, error, refetch } = useApi<{ rows: TeamRow[] }>(['zones', 'team', zone.id, period], `zones/${zone.id}/team`, { ...period });
  const columns: Column<TeamRow>[] = [
    { key: 'name', header: 'Person', render: (r) => <div className="min-w-[11rem] whitespace-nowrap"><PersonCell name={r.name} src={r.avatar} sub={<>{r.role}{r.status !== 'active' && <span className="text-red-600 dark:text-red-400"> · login off</span>}</>} /></div> },
    { key: 'leads', header: 'Leads', align: 'right', render: (r) => num(r.leads) },
    { key: 'new', header: 'Not called', align: 'right', render: (r) => num(r.new, true) },
    { key: 'followups_due', header: 'Follow-ups due', align: 'right', render: (r) => num(r.followups_due, true) },
    { key: 'converted', header: 'Applied', align: 'right', render: (r) => num(r.converted) },
    { key: 'applications', header: 'Applications', align: 'right', render: (r) => num(r.applications) },
    { key: 'confirmed', header: 'Confirmed', align: 'right', render: (r) => num(r.confirmed) },
    { key: 'last_login_at', header: 'Last sign-in', render: (r) => <span className="whitespace-nowrap text-xs text-slate-500 dark:text-slate-400">{r.last_login_at ? timeAgo(r.last_login_at) : 'Never'}</span> },
  ];
  return (
    <Card className="overflow-hidden">
      <CardHeader title={<span className="inline-flex items-center gap-2"><ZoneDot color={zone.color} />Team of the {zone.name}</span>} subtitle={range(period)} />
      {error ? <LoadError error={error} retry={() => void refetch()} what="the team" /> : (
        <DataTable<TeamRow>
          columns={columns.map(tight)}
          rows={data?.rows ?? []}
          loading={isLoading || isFetching}
          skeletonRows={3}
          caption={`Team of the ${zone.name}`}
          empty={<EmptyState icon={Users} title="Nobody works in this zone yet" description={headOffice ? 'Add a login with the role Zonal Head or Zone Counsellor and choose this zone.' : 'Please ask the Head Office to add a login.'} action={headOffice && can('users', 'create') ? <Button size="sm" to="/users?add=1">Add a login</Button> : undefined} className="!py-10" />}
          actions={(r) => (
            <div className="flex justify-end gap-1">
              {r.phone && <a href={telHref(r.phone)} className="btn-icon !h-8 !w-8 !rounded-lg" aria-label={`Call ${r.name}`} title={formatPhone(r.phone)}><Phone className="h-4 w-4" aria-hidden /></a>}
              {can('enquiries') && <Button size="xs" variant="ghost" to={`/enquiries?f.assigned_to=${r.id}`}>Leads</Button>}
            </div>
          )}
        />
      )}
    </Card>
  );
}

/** The own work of a counsellor in one zone. */
export function MyFigures({ zone, period }: { zone: ZoneInfo; period: Period }) {
  const { data, isLoading, error, refetch } = useApi<{ rows: TeamRow[] }>(['zones', 'team', zone.id, period], `zones/${zone.id}/team`, { ...period });
  const r = data?.rows[0];
  const items: [string, number | undefined, string][] = [
    ['Leads given to you', r?.leads, ''],
    ['Not called yet', r?.new, 'text-amber-700 dark:text-amber-300'],
    ['Follow-ups due', r?.followups_due, 'text-amber-700 dark:text-amber-300'],
    ['Applied', r?.converted, ''],
    ['Applications', r?.applications, ''],
    ['Confirmed', r?.confirmed, 'text-emerald-700 dark:text-emerald-400'],
  ];
  return (
    <Reveal className="h-full">
      <Card className="h-full overflow-hidden">
        <CardHeader title={<span className="inline-flex items-center gap-2"><ZoneDot color={zone.color} />{zone.name}</span>} subtitle={range(period)} />
        {error ? <LoadError error={error} retry={() => void refetch()} what="your figures" /> : (
          <dl className="grid grid-cols-2 gap-px bg-slate-100 sm:grid-cols-3 dark:bg-slate-800">
            {items.map(([label, n, tone]) => (
              <div key={label} className="bg-white px-5 py-4 dark:bg-slate-900">
                <dt className="text-xs text-slate-500 dark:text-slate-400">{label}</dt>
                <dd className={`mt-1 font-display text-xl font-bold ${(n && tone) || 'text-slate-900 dark:text-white'}`}>{isLoading ? <Skeleton className="h-7 w-10" /> : formatNumber(n ?? 0)}</dd>
              </div>
            ))}
          </dl>
        )}
      </Card>
    </Reveal>
  );
}
