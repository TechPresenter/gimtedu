import { useState } from 'react';
import { Link } from 'react-router-dom';
import { TriangleAlert } from 'lucide-react';
import { Input, Select } from '@/components/ui';
import { useAuth, useZone } from '@/lib/auth';
import { isoDate } from '@/lib/format';
import { useApi } from '@/lib/queries';

/* ------------------------------------------------------------------ API types (api/routes/zones.php) */

export interface Person { id: number; name: string; designation: string | null; phone: string | null }
export interface ZoneState { state: string; office_city: string | null }
export interface ZoneInfo {
  id: number; key: string; name: string; hq_city: string | null; color: string; auto_assign: boolean; status: string;
  states: ZoneState[]; heads: Person[]; counsellors: Person[];
  open_leads: number; new_leads: number; unassigned: number; students: number;
}
export interface ZonesOverview {
  zones: ZoneInfo[];
  head_office: { states: ZoneState[]; open_leads: number; new_leads: number } | null;
  settings: { auto_assign: boolean; first_call_hours: number };
  can_manage: boolean;
}
export interface PerformanceRow {
  zone_id: number | null; key: string; name: string; color: string;
  leads: number; new: number; contacted: number; converted: number; unassigned: number; applications: number; confirmed: number; students: number; collected: number; due: number; conversion: number;
}
export interface TeamRow {
  id: number; name: string; designation: string | null; avatar: string | null; phone: string | null; email: string; status: string; last_login_at: string | null;
  level: 'all' | 'zone' | 'own'; role: string; leads: number; new: number; converted: number; followups_due: number; applications: number; confirmed: number;
}

/** Zones with people and open leads. The zone of the top bar is part of the key, because it limits the answer. */
export function useZonesOverview() {
  const { view } = useZone();
  return useApi<ZonesOverview>(['zones', 'overview', view?.id ?? 0], 'zones');
}

/* ------------------------------------------------------------------ period */

export interface Period { from: string; to: string }
const daysAgo = (n: number) => {
  const d = new Date();
  d.setDate(d.getDate() - n);
  return isoDate(d);
};
const PRESETS: { value: string; label: string; from: () => string }[] = [
  { value: '7', label: 'Last 7 days', from: () => daysAgo(6) },
  { value: '30', label: 'Last 30 days', from: () => daysAgo(29) },
  { value: '90', label: 'Last 90 days', from: () => daysAgo(89) },
  { value: 'month', label: 'This month', from: () => `${isoDate().slice(0, 8)}01` },
  { value: '365', label: 'Last 12 months', from: () => daysAgo(364) },
];

export function usePeriod(initial = '30') {
  const [preset, setPreset] = useState(initial);
  const [period, setPeriod] = useState<Period>(() => ({ from: (PRESETS.find((p) => p.value === initial) ?? PRESETS[1]).from(), to: isoDate() }));
  return {
    preset, period, setPeriod,
    pick: (value: string) => {
      setPreset(value);
      const p = PRESETS.find((x) => x.value === value);
      if (p) setPeriod({ from: p.from(), to: isoDate() });
    },
  };
}

export type PeriodState = ReturnType<typeof usePeriod>;

/** Period choice of the figures: ready-made periods or own dates. */
export function PeriodPicker({ preset, period, pick, setPeriod }: PeriodState) {
  return (
    <div className="flex flex-wrap items-center gap-2">
      <Select inputSize="sm" value={preset} onChange={(e) => pick(e.target.value)} options={[...PRESETS.map((p) => ({ value: p.value, label: p.label })), { value: 'own', label: 'Own dates' }]} aria-label="Period" className="!w-40" />
      {preset === 'own' && (
        <span className="inline-flex items-center gap-1.5 text-xs text-slate-500">
          <Input type="date" inputSize="sm" aria-label="From" value={period.from} max={period.to} onChange={(e) => e.target.value && setPeriod({ ...period, from: e.target.value })} className="!w-36" />
          to
          <Input type="date" inputSize="sm" aria-label="To" value={period.to} min={period.from} max={isoDate()} onChange={(e) => e.target.value && setPeriod({ ...period, to: e.target.value })} className="!w-36" />
        </span>
      )}
    </div>
  );
}

/* ------------------------------------------------------------------ small parts */

/** Yellow line "no counsellor / no head yet" of a zone; null when the zone has both. */
export function StaffWarning({ zone }: { zone: ZoneInfo }) {
  const { can } = useAuth();
  const { headOffice } = useZone();
  const text = !zone.heads.length && !zone.counsellors.length ? 'Nobody works in this zone yet. New leads wait without a person.'
    : !zone.counsellors.length ? 'No counsellor yet. New leads wait for the zonal head.'
      : !zone.heads.length ? 'No zonal head yet. Call alerts go to the Head Office.' : null;
  if (!text) return null;
  return (
    <p className="flex items-start gap-2 rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:bg-amber-500/10 dark:text-amber-100">
      <TriangleAlert className="mt-px h-3.5 w-3.5 shrink-0" aria-hidden />
      <span>
        {text} {headOffice && can('users', 'create') && <Link to="/users?add=1" className="font-semibold underline underline-offset-2">Add a login</Link>}
      </span>
    </p>
  );
}
