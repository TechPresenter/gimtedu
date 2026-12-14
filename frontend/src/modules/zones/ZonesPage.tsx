import { useSearchParams } from 'react-router-dom';
import { History, LayoutGrid, MapPinned, Settings2, TrendingUp, UserPlus } from 'lucide-react';
import { Alert, Button, Card, CardSkeleton, EmptyState, PageHeader, Tabs, type TabDef } from '@/components/ui';
import { ZoneViewNotice } from '@/components/zones';
import type { ApiError } from '@/lib/api';
import { useAuth, useZone } from '@/lib/auth';
import { MyFigures, PerformanceCard, TeamCard } from './FiguresTab';
import { HistoryTab } from './HistoryTab';
import { MyZoneCard, OverviewTab, ZoneCard, ZoneKpis } from './OverviewTab';
import { SettingsTab } from './SettingsTab';
import { StatesTab } from './StatesTab';
import { PeriodPicker, usePeriod, useZonesOverview, type ZonesOverview } from './shared';

/** Zones: Head Office sees all of them, a zonal head the own zones with the team, a counsellor the own figures. */
export default function ZonesPage() {
  const { can } = useAuth();
  const { headOffice, own } = useZone();
  const { data, isLoading, error, refetch } = useZonesOverview();
  return (
    <>
      <PageHeader
        title={headOffice ? 'Zones' : own ? 'My zone' : 'My zone and team'}
        description={headOffice ? 'Leads, applications and students are divided by home state. A zone sees only its own records.' : own ? 'Your leads and figures. You see only the records given to you.' : 'Your team and the records of your zone.'}
        breadcrumbs={[{ label: 'Zones' }]}
        actions={headOffice && can('users', 'create') ? <Button variant="secondary" icon={UserPlus} to="/users?add=1">Add a login</Button> : undefined}
      />
      <ZoneViewNotice />
      {error ? (
        <Alert variant="error" title="Unable to load the zones" action={<Button size="sm" variant="secondary" onClick={() => void refetch()}>Retry</Button>}>{(error as ApiError).message}</Alert>
      ) : !isLoading && data?.zones.length === 0 ? (
        <Card><EmptyState icon={MapPinned} title="No zone yet" description={headOffice ? 'The zones are not set up on this database.' : 'Your login has no zone yet. Please ask the Head Office.'} /></Card>
      ) : (
        <>
          <ZoneKpis data={data} loading={isLoading} />
          {!data ? (
            <div className="grid grid-cols-1 gap-5 lg:grid-cols-2"><CardSkeleton lines={6} /><CardSkeleton lines={6} /></div>
          ) : headOffice ? (
            <HeadOffice data={data} />
          ) : own ? (
            <Counsellor data={data} />
          ) : (
            <ZonalHead data={data} />
          )}
        </>
      )}
    </>
  );
}

function HeadOffice({ data }: { data: ZonesOverview }) {
  const [params, setParams] = useSearchParams();
  const periodState = usePeriod();
  const tabs: TabDef[] = [
    { key: 'overview', label: 'Overview', icon: LayoutGrid },
    { key: 'performance', label: 'Figures and teams', icon: TrendingUp },
    ...(data.can_manage ? [{ key: 'states', label: 'States', icon: MapPinned }, { key: 'history', label: 'History', icon: History }, { key: 'settings', label: 'Settings', icon: Settings2 }] : []),
  ];
  const asked = params.get('tab') ?? 'overview';
  const tab = tabs.some((t) => t.key === asked) ? asked : 'overview';
  const go = (key: string, zone?: number) => {
    const next = new URLSearchParams(params);
    if (key === 'overview') next.delete('tab');
    else next.set('tab', key);
    if (zone) next.set('zone', String(zone));
    else next.delete('zone');
    setParams(next, { replace: true });
  };
  const team = data.zones.find((z) => z.id === Number(params.get('zone'))) ?? data.zones[0];
  return (
    <>
      <Tabs tabs={tabs} value={tab} onChange={(k) => go(k)} className="mb-5" />
      {tab === 'overview' && <OverviewTab data={data} onTeam={(id) => go('performance', id)} onSettings={data.can_manage ? () => go('settings') : undefined} />}
      {tab === 'performance' && (
        <div className="space-y-6">
          <PerformanceCard periodState={periodState} selected={team.id} onSelect={(id) => go('performance', id)} />
          <TeamCard zone={team} period={periodState.period} />
        </div>
      )}
      {tab === 'states' && <StatesTab data={data} />}
      {tab === 'history' && <HistoryTab />}
      {tab === 'settings' && <SettingsTab data={data} />}
    </>
  );
}

function ZonalHead({ data }: { data: ZonesOverview }) {
  const periodState = usePeriod();
  return (
    <div className="space-y-6">
      <div className={data.zones.length > 1 ? 'grid grid-cols-1 gap-5 lg:grid-cols-2' : undefined}>
        {data.zones.map((z) => <ZoneCard key={z.id} zone={z} autoOff={!data.settings.auto_assign} />)}
      </div>
      <PerformanceCard periodState={periodState} />
      {data.zones.map((z) => <TeamCard key={z.id} zone={z} period={periodState.period} />)}
    </div>
  );
}

function Counsellor({ data }: { data: ZonesOverview }) {
  const periodState = usePeriod();
  return (
    <>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h2 className="font-display text-lg font-bold text-slate-900 dark:text-white">My work</h2>
        <PeriodPicker {...periodState} />
      </div>
      <div className="space-y-6">
        {data.zones.map((z) => (
          <div key={z.id} className="grid grid-cols-1 gap-5 lg:grid-cols-3">
            <div className="min-w-0 lg:col-span-2"><MyFigures zone={z} period={periodState.period} /></div>
            <MyZoneCard zone={z} />
          </div>
        ))}
      </div>
    </>
  );
}
