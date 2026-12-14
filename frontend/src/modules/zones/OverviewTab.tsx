import clsx from 'clsx';
import { ArrowRight, GraduationCap, Inbox, MapPin, MessageCircle, Phone, PhoneMissed, UserRoundX, Users } from 'lucide-react';
import { Alert, Button, Card, CardHeader, CountUp, Stagger, StatCard } from '@/components/ui';
import { ZoneDot, zoneUrl } from '@/components/zones';
import { useAuth, useZone } from '@/lib/auth';
import { formatNumber, formatPhone, telHref } from '@/lib/format';
import { StaffWarning, type Person, type ZoneInfo, type ZonesOverview } from './shared';

const sum = (zones: ZoneInfo[], key: 'open_leads' | 'new_leads' | 'unassigned' | 'students') => zones.reduce((n, z) => n + z[key], 0);

/** Figures of now: all zones for Head Office, the own zones for a zonal head, the own records for a counsellor. */
export function ZoneKpis({ data, loading }: { data?: ZonesOverview; loading: boolean }) {
  const { own } = useZone();
  const { can } = useAuth();
  const zones = data?.zones ?? [];
  const ho = data?.head_office;
  const leads = can('enquiries') ? '/enquiries' : undefined;
  const cards = [
    <StatCard key="open" label={own ? 'My open leads' : 'Open leads'} icon={MessageCircle} tone="blue" loading={loading} value={sum(zones, 'open_leads') + (ho?.open_leads ?? 0)} to={leads} hint={own ? 'Given to you, not closed' : 'Not converted or closed'} />,
    <StatCard key="new" label="Not called yet" icon={PhoneMissed} tone="amber" loading={loading} value={sum(zones, 'new_leads') + (ho?.new_leads ?? 0)} to={leads && `${leads}?f.status=new`} hint="Status: New" />,
    !own && <StatCard key="un" label="Without counsellor" icon={UserRoundX} tone="red" loading={loading} value={sum(zones, 'unassigned')} hint="Open, given to nobody" />,
    ho && <StatCard key="ho" label="Head Office list" icon={Inbox} tone="slate" loading={loading} value={ho.open_leads} to={leads && zoneUrl(leads, null)} hint="Open, without a zone" />,
    <StatCard key="st" label={own ? 'My students' : 'Active students'} icon={GraduationCap} tone="green" loading={loading} value={sum(zones, 'students')} to={can('students') ? '/students?f.status=active' : undefined} hint={own ? 'Active, from your leads' : 'With a zone'} />,
  ].filter(Boolean) as JSX.Element[];
  return <Stagger className={clsx('mb-6 grid grid-cols-2 gap-3 sm:gap-4', cards.length === 5 ? 'md:grid-cols-3 xl:grid-cols-5' : cards.length === 4 ? 'xl:grid-cols-4' : 'md:grid-cols-3')} itemClassName="h-full [&>*]:h-full" step={50}>{cards}</Stagger>;
}

function People({ label, people, none }: { label: string; people: Person[]; none: string }) {
  return (
    <div className="min-w-0">
      <p className="text-xs font-semibold text-slate-500 dark:text-slate-400">{label}</p>
      {people.length === 0 ? (
        <p className="mt-0.5 text-sm text-slate-400">{none}</p>
      ) : (
        <ul className="mt-0.5 space-y-0.5">
          {people.map((p) => (
            <li key={p.id} className="flex items-center gap-2 text-sm text-slate-800 dark:text-slate-100">
              <span className="min-w-0 truncate font-medium">{p.name}</span>
              {p.phone && (
                <a href={telHref(p.phone)} className="shrink-0 rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-brand-700 dark:hover:bg-slate-800 dark:hover:text-white" aria-label={`Call ${p.name}`} title={formatPhone(p.phone)}>
                  <Phone className="h-3.5 w-3.5" aria-hidden />
                </a>
              )}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

/** One zone: people, states and the leads that wait. */
export function ZoneCard({ zone, onTeam, autoOff }: { zone: ZoneInfo; onTeam?: () => void; autoOff?: boolean }) {
  const { can } = useAuth();
  const { own } = useZone();
  const figures: [string, number, string][] = [
    ['Open leads', zone.open_leads, ''],
    ['Not called yet', zone.new_leads, zone.new_leads ? 'text-amber-700 dark:text-amber-300' : ''],
    ...(own ? [] : [['Without counsellor', zone.unassigned, zone.unassigned ? 'text-red-600 dark:text-red-400' : ''] as [string, number, string]]),
    ['Students', zone.students, ''],
  ];
  return (
    <Card className="flex h-full flex-col overflow-hidden">
      <div className="h-1" style={{ backgroundColor: zone.color }} aria-hidden />
      <div className="flex flex-1 flex-col gap-4 p-5">
        <div className="flex items-start justify-between gap-3">
          <div className="min-w-0">
            <h3 className="flex items-center gap-2 font-display text-base font-bold text-slate-900 dark:text-white"><ZoneDot color={zone.color} />{zone.name}</h3>
            {zone.hq_city && <p className="mt-0.5 flex items-center gap-1 text-xs text-slate-500 dark:text-slate-400"><MapPin className="h-3 w-3" aria-hidden />Main office: {zone.hq_city}</p>}
          </div>
          {!own && <span className={clsx('badge shrink-0', zone.auto_assign && !autoOff ? 'badge-green' : 'badge-slate')} title="How new leads reach the counsellors">{zone.auto_assign && !autoOff ? 'Given automatically' : 'Given by hand'}</span>}
        </div>
        <dl className={clsx('grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-slate-100 bg-slate-100 dark:border-slate-800 dark:bg-slate-800', figures.length === 4 ? 'sm:grid-cols-4' : 'sm:grid-cols-3')}>
          {figures.map(([label, n, tone]) => (
            <div key={label} className="flex flex-col justify-between bg-white px-3 py-2.5 dark:bg-slate-900">
              <dt className="text-[11px] leading-tight text-slate-500 dark:text-slate-400">{label}</dt>
              <dd className={clsx('mt-1 font-display text-lg font-bold', tone || 'text-slate-900 dark:text-white')}><CountUp value={n} /></dd>
            </div>
          ))}
        </dl>
        <StaffWarning zone={zone} />
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <People label={zone.heads.length > 1 ? 'Zonal heads' : 'Zonal head'} people={zone.heads} none="None" />
          <People label={`Counsellors${zone.counsellors.length ? ` (${zone.counsellors.length})` : ''}`} people={zone.counsellors} none="None" />
        </div>
        <div>
          <p className="text-xs font-semibold text-slate-500 dark:text-slate-400">States ({zone.states.length})</p>
          <p className="mt-0.5 text-xs leading-relaxed text-slate-600 dark:text-slate-300">{zone.states.map((s) => s.state).join(', ') || 'No state belongs to this zone.'}</p>
        </div>
      </div>
      <div className="flex flex-wrap gap-2 border-t border-slate-100 px-5 py-3 dark:border-slate-800">
        {can('enquiries') && <Button size="sm" variant="secondary" to={zoneUrl('/enquiries', zone.id)} iconRight={ArrowRight}>Open leads</Button>}
        {onTeam && <Button size="sm" variant="ghost" icon={Users} onClick={onTeam}>Team</Button>}
      </div>
    </Card>
  );
}

/** Leads whose home state is not known or abroad: nobody in a zone sees them. */
function HeadOfficeCard({ data }: { data: NonNullable<ZonesOverview['head_office']> }) {
  const { can } = useAuth();
  const n = data.open_leads;
  return (
    <Card className={clsx('mb-6', n > 0 && 'border-amber-200 dark:border-amber-500/30')}>
      <div className="flex flex-col gap-4 p-5 sm:flex-row sm:items-center">
        <span className={clsx('inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl', n ? 'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300')}><Inbox className="h-5 w-5" aria-hidden /></span>
        <div className="min-w-0 flex-1">
          <h2 className="font-display text-base font-bold text-slate-900 dark:text-white">Head Office list: {n ? `${formatNumber(n)} open ${n === 1 ? 'lead has' : 'leads have'} no zone` : 'nothing is waiting'}</h2>
          <p className="mt-0.5 text-sm text-slate-600 dark:text-slate-300">
            {n ? 'The home state is missing or abroad, so no zone sees them. Ask for the state or move them to a zone.' : 'Leads without a home state or from abroad appear here.'}
            {data.states.length > 0 && ` States without a zone: ${data.states.map((s) => s.state).join(', ')}.`}
          </p>
        </div>
        {n > 0 && can('enquiries') && <Button to={zoneUrl('/enquiries', null)} iconRight={ArrowRight} className="shrink-0">Open the list</Button>}
      </div>
    </Card>
  );
}

export function OverviewTab({ data, onTeam, onSettings }: { data: ZonesOverview; onTeam: (zoneId: number) => void; onSettings?: () => void }) {
  return (
    <>
      {data.head_office && <HeadOfficeCard data={data.head_office} />}
      {!data.settings.auto_assign && (
        <Alert variant="info" className="mb-6" title="New leads are given by hand" action={onSettings && <Button size="xs" variant="secondary" onClick={onSettings}>Settings</Button>}>Automatic giving is switched off for all zones.</Alert>
      )}
      <Stagger className="grid grid-cols-1 gap-5 lg:grid-cols-2 2xl:grid-cols-3" itemClassName="h-full min-w-0" step={50}>
        {data.zones.map((z) => <ZoneCard key={z.id} zone={z} autoOff={!data.settings.auto_assign} onTeam={() => onTeam(z.id)} />)}
      </Stagger>
    </>
  );
}

/** Contact card of the zone for a counsellor. */
export function MyZoneCard({ zone }: { zone: ZoneInfo }) {
  return (
    <Card className="h-full">
      <CardHeader title={<span className="inline-flex items-center gap-2"><ZoneDot color={zone.color} />{zone.name}</span>} subtitle={zone.hq_city ? `Main office: ${zone.hq_city}` : undefined} />
      <div className="card-body space-y-4">
        <People label={zone.heads.length > 1 ? 'Your zonal heads' : 'Your zonal head'} people={zone.heads} none="Please ask the Head Office" />
        <div>
          <p className="text-xs font-semibold text-slate-500 dark:text-slate-400">States</p>
          <p className="mt-0.5 text-sm text-slate-700 dark:text-slate-200">{zone.states.map((s) => s.state).join(', ') || 'None'}</p>
        </div>
      </div>
    </Card>
  );
}

