import { ArrowRight } from 'lucide-react';
import { Skeleton } from '@/components/ui';
import type { ApiError } from '@/lib/api';
import { useZone } from '@/lib/auth';
import { formatDateTime } from '@/lib/format';
import { useApi } from '@/lib/queries';
import { ZoneDot } from './ZoneBadge';
import type { ZoneMove, ZoneTable } from './types';

/** "East Zone -> North Zone" with colour marks. */
export function ZoneRoute({ from, to }: { from: string; to: string }) {
  const { zones } = useZone();
  const part = (name: string) => (
    <span className="inline-flex items-center gap-1.5 whitespace-nowrap">
      <ZoneDot color={zones.find((z) => z.name === name)?.color} />
      {name}
    </span>
  );
  if (from === to) return part(to);
  return (
    <span className="inline-flex flex-wrap items-center gap-x-1.5 gap-y-1">
      {part(from)}
      <ArrowRight className="h-3.5 w-3.5 shrink-0 text-slate-400" aria-label="to" />
      {part(to)}
    </span>
  );
}

/** Zone changes of one record, newest first. */
export function ZoneHistory({ table, id, hideEmpty }: { table: ZoneTable; id: number; hideEmpty?: boolean }) {
  const { data, isLoading, error } = useApi<ZoneMove[]>(['zone-history', table, id], 'zones/history', { table, id }, { enabled: id > 0, retry: false });
  if (error) return <p className="text-sm text-red-600 dark:text-red-400">{(error as ApiError).message}</p>;
  if (isLoading || !data) return hideEmpty ? null : <Skeleton className="h-12 w-full" />;
  if (!data.length) return hideEmpty ? null : <p className="text-sm text-slate-500 dark:text-slate-400">Never moved to another zone.</p>;
  return (
    <ol className="space-y-3">
      {data.map((m) => (
        <li key={m.id} className="border-l-2 border-slate-200 pl-3 text-sm dark:border-slate-700">
          <div className="font-medium text-slate-800 dark:text-slate-100"><ZoneRoute from={m.from} to={m.to} /></div>
          {m.to_user && <p className="text-xs text-slate-600 dark:text-slate-300">Given to {m.to_user}{m.from_user && m.from_user !== m.to_user ? ` (before: ${m.from_user})` : ''}</p>}
          {m.reason && <p className="text-xs text-slate-600 dark:text-slate-300">{m.reason}</p>}
          <p className="mt-0.5 text-xs text-slate-400">{m.by} · {formatDateTime(m.at)}</p>
        </li>
      ))}
    </ol>
  );
}
