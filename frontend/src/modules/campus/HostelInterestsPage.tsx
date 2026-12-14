import { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { BarChart3, BedDouble, CalendarClock, ClipboardList, ExternalLink, MapPin, MessageCircle, Phone, Sparkles, UserPlus, Users } from 'lucide-react';
import { Alert, Button, Card, CardHeader, EmptyState, PageHeader, ProgressBar, Reveal, Skeleton, StatCard, Stagger, StatusBadge, Tabs } from '@/components/ui';
import { CrudFormModal, CrudTable } from '@/components/crud';
import { ZoneViewNotice, useZoneActions } from '@/components/zones';
import { BarChart } from '@/components/charts';
import { useApi, useCrudMeta } from '@/lib/queries';
import { useAuth } from '@/lib/auth';
import { formatNumber, telHref, whatsappHref } from '@/lib/format';
import { useHostelRefresh } from './hostel/AllocationDialogs';
import { InterestDrawer } from './hostel/InterestDrawer';
import { INTEREST_COLORS, INTEREST_STATUS } from './hostel/shared';

interface Count { key?: string; label: string; total: number }
interface Stats {
  total: number; new: number; active: number; due: number; week: number; allotted: number;
  by_type: Count[]; by_room: Count[]; by_food: Count[]; by_move_in: Count[]; states: Count[]; programs: Count[]; trend: Count[];
  page: { status: 'hidden' | 'planned' | 'open'; register: boolean; url: string };
}

const TABS = [{ key: 'all', label: 'All' }, ...Object.entries(INTEREST_STATUS).map(([key, label]) => ({ key, label }))];

/** "Boys hostel ▓▓▓▓░ 12" lines; shares of the group total. */
function Shares({ title, rows }: { title: string; rows: Count[] }) {
  const sum = rows.reduce((n, r) => n + r.total, 0);
  return (
    <div>
      <p className="mb-2 text-xs font-semibold text-slate-500 dark:text-slate-400">{title}</p>
      <ul className="space-y-2.5">
        {rows.map((r) => (
          <li key={r.label}>
            <div className="mb-1 flex justify-between gap-3 text-sm">
              <span className="truncate text-slate-700 dark:text-slate-200">{r.label}</span>
              <span className="font-semibold tabular-nums text-slate-900 dark:text-white">{formatNumber(r.total)}</span>
            </div>
            <ProgressBar value={sum ? (r.total * 100) / sum : 0} className="!h-1.5" label={r.label} />
          </li>
        ))}
      </ul>
    </div>
  );
}

export default function HostelInterestsPage() {
  const { can } = useAuth();
  const refresh = useHostelRefresh();
  const zone = useZoneActions('hostel_interests');
  const [params, setParams] = useSearchParams();
  const status = INTEREST_STATUS[String(params.get('status'))] ? String(params.get('status')) : 'all';
  const { data: s, isLoading, error } = useApi<Stats>(['crud', 'hostel_interests', 'stats'], 'hostel/interests/stats');
  const { data: meta } = useCrudMeta('hostel_interests');
  const [creating, setCreating] = useState(false);
  const [viewId, setViewId] = useState<number | null>(Number(params.get('view')) || null);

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
  const type = (key: string) => s?.by_type.find((t) => t.key === key)?.total ?? 0;

  return (
    <>
      <PageHeader
        title="Hostel Interest Register"
        description="Students who want to be informed about the hostel. A registration is not a booking."
        breadcrumbs={[{ label: 'Hostel', to: '/hostel' }, { label: 'Interest Register' }]}
        actions={
          <>
            {s && s.page.status !== 'hidden' && (
              <a href={s.page.url} target="_blank" rel="noopener noreferrer" className="btn btn-secondary"><ExternalLink className="h-4 w-4" aria-hidden /> View web page</a>
            )}
            {can('hostel', 'create') && <Button icon={UserPlus} onClick={() => setCreating(true)}>Add registration</Button>}
          </>
        }
      />
      <ZoneViewNotice />
      {error && <Alert variant="error" title="Unable to load the figures" className="mb-6">{(error as Error).message}</Alert>}
      {s && (
        <Alert variant={s.page.status === 'open' ? 'success' : 'info'} className="mb-6"
          title={s.page.status === 'open' ? 'The website shows the hostel as open' : s.page.status === 'planned' ? 'The website shows the hostel as “Proposed”' : 'The hostel page is hidden on the website'}>
          {s.page.status === 'hidden' ? 'New registrations can only be added here.' : s.page.register ? 'Visitors can send the interest form.' : 'The interest form is switched off.'}
          {can('settings', 'view') && <> Change this in <Link to="/settings?tab=website" className="link">Settings › Website › Hostel page</Link>.</>}
        </Alert>
      )}

      <Stagger className="mb-6 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6" step={50}>
        {[
          <StatCard key="active" label="Interested now" icon={Users} tone="navy" loading={isLoading} value={s?.active ?? 0} hint={s ? `${formatNumber(s.total)} registrations in all` : undefined} />,
          <StatCard key="new" label="Not called yet" icon={Sparkles} tone="blue" loading={isLoading} value={s?.new ?? 0} hint="Status: New" to="/hostel/interests?status=new" />,
          <StatCard key="due" label="Follow-up due" icon={CalendarClock} tone="amber" loading={isLoading} value={s?.due ?? 0} hint="Today or earlier" to="/hostel/interests?f.follow=due" />,
          <StatCard key="girls" label="Girls hostel" icon={BedDouble} tone="purple" loading={isLoading} value={type('girls')} hint="Want a girls hostel" />,
          <StatCard key="boys" label="Boys hostel" icon={BedDouble} tone="green" loading={isLoading} value={type('boys')} hint={s ? `${formatNumber(type('any'))} without preference` : undefined} />,
          <StatCard key="week" label="Last 7 days" icon={ClipboardList} tone="orange" loading={isLoading} value={s?.week ?? 0} hint="New registrations" />,
        ]}
      </Stagger>

      <div className="mb-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <Card>
          <CardHeader title="What they need" subtitle="Without “No longer needed”" icon={BedDouble} />
          <div className="card-body space-y-5">
            {isLoading || !s ? <Skeleton className="h-64 w-full" /> : <><Shares title="Room" rows={s.by_room} /><Shares title="Needed from" rows={s.by_move_in} /></>}
          </div>
        </Card>
        <Reveal>
          <Card className="h-full">
            <CardHeader title="Where they come from" subtitle="Home state and program" icon={MapPin} />
            <div className="card-body space-y-5">
              {isLoading || !s ? <Skeleton className="h-64 w-full" /> : s.active === 0 ? (
                <EmptyState icon={MapPin} title="No registrations yet" className="py-8" />
              ) : (
                <><Shares title="Home state" rows={s.states.slice(0, 5)} /><Shares title="Program" rows={s.programs.slice(0, 5)} /></>
              )}
            </div>
          </Card>
        </Reveal>
        <Reveal>
          <Card className="h-full">
            <CardHeader title="Registrations per day" subtitle="Last 14 days" icon={BarChart3} />
            <div className="card-body space-y-5">
              {isLoading || !s ? <Skeleton className="h-64 w-full" /> : (
                <>
                  <BarChart labels={s.trend.map((t) => t.label)} series={[{ label: 'Registrations', data: s.trend.map((t) => t.total), color: '#1D4ED8' }]} height={190} />
                  <Shares title="Food" rows={s.by_food} />
                </>
              )}
            </div>
          </Card>
        </Reveal>
      </div>

      <Tabs tabs={TABS} value={status} onChange={(k) => setParam('status', k === 'all' ? null : k)} variant="pills" className="mb-4" />
      <CrudTable
        key={status}
        module="hostel_interests"
        urlState
        scope={status === 'all' ? {} : { status }}
        title="Registrations"
        addLabel="Add registration"
        onCreate={() => setCreating(true)}
        onView={(r) => setViewId(Number(r.id))}
        emptyTitle="No registrations"
        emptyText="Registrations from the hostel page of the website appear here."
        renderers={{
          name: (r) => (
            <button type="button" onClick={() => setViewId(Number(r.id))} className="min-w-[9rem] text-left leading-tight">
              <span className="block font-semibold text-slate-900 hover:text-brand-700 dark:text-white">{String(r.name)}</span>
              <span className="block text-xs text-slate-500">{String(r.reference_no)}</span>
            </button>
          ),
          status: (r) => <StatusBadge status={String(r.status)} label={INTEREST_STATUS[String(r.status)]} colors={INTEREST_COLORS} />,
        }}
        rowMenu={(r) => [
          { label: 'Call', icon: Phone, onClick: () => { window.location.href = telHref(String(r.phone)); } },
          { label: 'WhatsApp', icon: MessageCircle, onClick: () => window.open(whatsappHref(String(r.phone)), '_blank', 'noopener') },
          ...zone.rowItems(r),
        ]}
        bulkActions={zone.bulkActions}
        onSaved={() => void refresh()}
      />

      <CrudFormModal open={creating} onClose={() => setCreating(false)} meta={meta} module="hostel_interests" title="Add registration" onSaved={() => void refresh()} />
      <InterestDrawer
        id={viewId}
        onClose={() => {
          setViewId(null);
          if (params.get('view')) setParam('view', null);
        }}
      />
      {zone.dialogs}
    </>
  );
}
