import clsx from 'clsx';
import { Building2, Check, MapPinned, UserRound, type LucideIcon } from 'lucide-react';
import { Alert } from '@/components/ui';
import { ZoneDot } from '@/components/zones';
import type { ZoneRef } from '@/lib/types';
import type { ZoneLevel } from '../types';

const ORDER: Record<ZoneLevel, number> = { all: 0, zone: 1, own: 2 };
export const narrower = (a: ZoneLevel, b: ZoneLevel | null | undefined): ZoneLevel => (b && ORDER[b] > ORDER[a] ? b : a);

const LEVELS: { key: ZoneLevel; label: string; text: string; icon: LucideIcon }[] = [
  { key: 'all', label: 'Head Office (all zones)', text: 'Sees every zone and the records without a zone.', icon: Building2 },
  { key: 'zone', label: 'Whole zone (Zonal Head)', text: 'Sees every lead, application and student of the zones below.', icon: MapPinned },
  { key: 'own', label: 'Only own leads (Counsellor)', text: 'Sees only what is given to this person in the zones below.', icon: UserRound },
];

/** Zone names with their colour dot; "Head Office" for a login without zone limit. */
export function ZoneList({ level, zones, className }: { level: ZoneLevel; zones: ZoneRef[]; className?: string }) {
  if (level === 'all') {
    return <span className={clsx('inline-flex items-center gap-1.5 whitespace-nowrap', className)}><ZoneDot />Head Office</span>;
  }
  if (!zones.length) return <span className={clsx('font-medium text-red-600 dark:text-red-400', className)}>No zone yet</span>;
  return (
    <span className={clsx('inline-flex flex-wrap items-center gap-x-3 gap-y-0.5', className)}>
      {zones.map((z) => (
        <span key={z.id} className="inline-flex items-center gap-1.5 whitespace-nowrap">
          <ZoneDot color={z.color} />
          {z.name}
        </span>
      ))}
    </span>
  );
}

interface Props {
  level: ZoneLevel;
  zones: number[];
  options: (ZoneRef & { active: boolean })[];
  onLevel: (l: ZoneLevel) => void;
  onZones: (z: number[]) => void;
  /** Role that limits the login, e.g. Zone Counsellor */
  limit: { level: ZoneLevel; role: string } | null;
  isSuper: boolean;
  isSelf: boolean;
  errors: Record<string, string>;
}

/** "Zone access" part of the user form: whose records the person works with, and in which zones. */
export function ZoneAccessFields({ level, zones, options, onLevel, onZones, limit, isSuper, isSelf, errors }: Props) {
  const locked = isSuper || isSelf;
  const current = isSuper ? 'all' : narrower(level, limit?.level);
  const list = options.filter((z) => z.active || zones.includes(z.id));
  return (
    <section aria-labelledby="zone-access-title" className="space-y-3 border-t border-slate-100 pt-5 dark:border-slate-800">
      <h3 id="zone-access-title" className="text-xs font-semibold uppercase tracking-wider text-brand-700 dark:text-brand-300">Zone access</h3>
      {isSuper && <Alert variant="info">A Super Admin always works for the Head Office and sees every zone.</Alert>}
      {isSelf && !isSuper && <Alert variant="info">You cannot change your own zone access. Ask another administrator.</Alert>}
      <div>
        <p className="form-label">Works for<span className="ml-0.5 text-red-500" aria-hidden>*</span></p>
        <div role="radiogroup" aria-label="Works for" className="grid grid-cols-1 gap-2 md:grid-cols-3">
          {LEVELS.map((l) => {
            const on = current === l.key;
            const tooWide = !!limit && ORDER[l.key] < ORDER[limit.level];
            return (
              <button
                key={l.key}
                type="button"
                role="radio"
                aria-checked={on}
                disabled={!on && (locked || tooWide)}
                onClick={() => !locked && onLevel(l.key)}
                title={tooWide && !isSuper ? `The role ${limit?.role} does not allow this` : undefined}
                className={clsx(
                  'flex items-start gap-3 rounded-xl border px-3 py-2.5 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500/50 disabled:cursor-not-allowed disabled:opacity-50',
                  on ? 'border-brand-600 bg-brand-50 dark:border-brand-400 dark:bg-brand-500/15' : 'border-slate-200 enabled:hover:bg-slate-50 dark:border-slate-700 dark:enabled:hover:bg-slate-800/60',
                )}
              >
                <l.icon className={clsx('mt-0.5 h-4 w-4 shrink-0', on ? 'text-brand-700 dark:text-brand-300' : 'text-slate-400')} aria-hidden />
                <span className="min-w-0">
                  <span className="block text-sm font-semibold text-slate-800 dark:text-slate-100">{l.label}</span>
                  <span className="mt-0.5 block text-xs text-slate-500 dark:text-slate-400">{l.text}</span>
                </span>
              </button>
            );
          })}
        </div>
        {errors.zone_access && <p className="form-error" role="alert">{errors.zone_access}</p>}
        {limit && !isSuper && (
          <p className="form-hint">
            The role {limit.role} limits this login to its own {limit.level === 'own' ? 'leads' : 'zones'}. Fees are view only; users, settings and backup stay closed.
          </p>
        )}
      </div>
      {current !== 'all' && (
        <div>
          <p className="form-label">Zones<span className="ml-0.5 text-red-500" aria-hidden>*</span></p>
          <div role="group" aria-label="Zones" className={clsx('flex flex-wrap gap-2', errors.zones && 'rounded-xl ring-1 ring-red-300 ring-offset-4 dark:ring-offset-slate-900')}>
            {list.map((z) => {
              const on = zones.includes(z.id);
              return (
                <button
                  key={z.id}
                  type="button"
                  role="checkbox"
                  aria-checked={on}
                  disabled={locked}
                  onClick={() => onZones(on ? zones.filter((x) => x !== z.id) : [...zones, z.id])}
                  className={clsx(
                    'inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-sm font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500/50 disabled:cursor-not-allowed disabled:opacity-60',
                    on ? 'border-brand-600 bg-brand-50 text-brand-900 dark:border-brand-400 dark:bg-brand-500/15 dark:text-white' : 'border-slate-200 text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800/60',
                  )}
                >
                  <ZoneDot color={z.color} />
                  {z.name}
                  {on && <Check className="h-3.5 w-3.5" strokeWidth={3} aria-hidden />}
                </button>
              );
            })}
          </div>
          {errors.zones ? <p className="form-error mt-2" role="alert">{errors.zones}</p> : <p className="form-hint">One person can work in several zones.</p>}
        </div>
      )}
    </section>
  );
}
