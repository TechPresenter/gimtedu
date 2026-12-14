import { useState, type ReactNode } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import clsx from 'clsx';
import { MapPinned } from 'lucide-react';
import { Button, useToast } from '@/components/ui';
import { useAuth, useZone } from '@/lib/auth';
import type { ApiError } from '@/lib/api';
import type { Row } from '@/lib/types';

const HEAD_OFFICE_COLOR = '#64748B';

/** Colour mark of a zone; grey = Head Office (no zone). */
export function ZoneDot({ color, className }: { color?: string | null; className?: string }) {
  return <span className={clsx('inline-block h-2.5 w-2.5 shrink-0 rounded-full ring-1 ring-inset ring-black/10 dark:ring-white/20', className)} style={{ backgroundColor: color || HEAD_OFFICE_COLOR }} aria-hidden />;
}

interface ZoneBadgeProps {
  /** Zone of the record; null = Head Office list. Name and colour are looked up when they are not given. */
  id: number | null | undefined;
  name?: string | null;
  color?: string | null;
  /** Dot and text without the pill, for table cells. */
  plain?: boolean;
  className?: string;
}

/** Colour dot + zone name ("Head Office" for records without a zone). */
export function ZoneBadge({ id, name, color, plain, className }: ZoneBadgeProps) {
  const { zones } = useZone();
  const zone = id ? zones.find((z) => z.id === id) : undefined;
  const label = id ? name || zone?.name || `Zone ${id}` : 'Head Office';
  return (
    <span className={clsx('inline-flex items-center gap-1.5 whitespace-nowrap', plain ? 'text-sm text-slate-700 dark:text-slate-200' : 'badge badge-slate', className)} title={plain ? undefined : `Zone: ${label}`}>
      <ZoneDot color={id ? color || zone?.color : null} className={plain ? undefined : '!h-2 !w-2'} />
      {label}
    </span>
  );
}

/** zone_id of an API row: undefined when the endpoint does not send it. */
export function rowZone(row: Row | undefined | null): number | null | undefined {
  if (!row || row.zone_id === undefined) return undefined;
  return row.zone_id ? Number(row.zone_id) : null;
}

const zoneCell = (r: Row) => <ZoneBadge plain id={rowZone(r) ?? null} name={r.zone_name as string | null} color={r.zone_color as string | null} />;
/** CrudTable renderers for the zone column of a module. */
export const zoneRenderers: Record<string, (r: Row) => ReactNode> = { zone_name: zoneCell, zone_id: zoneCell, zone: zoneCell };

/** Switch the zone of the top bar and load everything again. */
export function useSwitchZoneView() {
  const { setZoneView } = useAuth();
  const qc = useQueryClient();
  return async (id: number | null) => {
    await setZoneView(id);
    await qc.invalidateQueries();
  };
}

/** Line above a list while Head Office looks at one zone only. Renders nothing otherwise. */
export function ZoneViewNotice({ className }: { className?: string }) {
  const { headOffice, view } = useZone();
  const show = useSwitchZoneView();
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  if (!headOffice || !view) return null;
  return (
    <div className={clsx('mb-5 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-100', className)} role="status">
      <ZoneDot color={view.color} />
      <span className="min-w-0 flex-1">Only <strong className="font-semibold">{view.name}</strong> is shown.</span>
      <Button
        size="xs"
        variant="secondary"
        icon={MapPinned}
        loading={busy}
        onClick={async () => {
          setBusy(true);
          try {
            await show(null);
          } catch (e) {
            toast.error((e as ApiError).message);
          } finally {
            setBusy(false);
          }
        }}
      >
        Show all zones
      </Button>
    </div>
  );
}

/** List filtered to one zone, e.g. zoneUrl('/enquiries', 5); null = records without a zone. */
export const zoneUrl = (path: string, id: number | null) => `${path}${path.includes('?') ? '&' : '?'}f.zone_id=${id ?? 'none'}`;
