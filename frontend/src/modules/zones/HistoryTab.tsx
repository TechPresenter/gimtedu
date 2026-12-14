import { useState } from 'react';
import { Link } from 'react-router-dom';
import { History } from 'lucide-react';
import { Alert, Button, Card, CardHeader, DataTable, EmptyState, Pagination, Select, type Column } from '@/components/ui';
import { ZoneRoute, type ZoneMove, type ZoneTable } from '@/components/zones';
import type { ApiError } from '@/lib/api';
import { useZone } from '@/lib/auth';
import { formatDateTime } from '@/lib/format';
import { useApi } from '@/lib/queries';

interface Move extends ZoneMove { table: ZoneTable; record_id: number; type: string; name: string | null }
interface Page { rows: Move[]; total: number; page: number; per_page: number; pages: number }

const LINKS: Record<ZoneTable, (id: number) => string> = {
  enquiries: (id) => `/enquiries?view=${id}`,
  admissions: (id) => `/admissions/${id}`,
  students: (id) => `/students/${id}`,
  contact_messages: (id) => `/contact-messages?id=${id}`,
  hostel_interests: (id) => `/hostel/interests?view=${id}`,
  wa_contacts: (id) => `/whatsapp/contacts/${id}`,
};

/** Every move between zones (Head Office). */
export function HistoryTab() {
  const { zones } = useZone();
  const [page, setPage] = useState(1);
  const [zone, setZone] = useState('');
  const { data, isLoading, isFetching, error, refetch } = useApi<Page>(['zones', 'transfers', page, zone], 'zones/transfers', { page, zone_id: zone || undefined }, { placeholderData: (prev) => prev });
  const columns: Column<Move>[] = [
    {
      key: 'name',
      header: 'Record',
      render: (r) => (
        <div className="min-w-[9rem] leading-tight">
          <Link to={LINKS[r.table]?.(r.record_id) ?? '/zones?tab=history'} className="font-semibold text-slate-900 hover:text-brand-700 dark:text-white dark:hover:text-brand-300">{r.name || `#${r.record_id}`}</Link>
          <span className="block text-xs text-slate-500 dark:text-slate-400">{r.type}</span>
        </div>
      ),
    },
    { key: 'to', header: 'Moved', render: (r) => <div className="min-w-[8.5rem]"><ZoneRoute from={r.from} to={r.to} /></div> },
    { key: 'to_user', header: 'Person', render: (r) => (r.to_user ? <span className="whitespace-nowrap">{r.to_user}</span> : <span className="text-slate-400">Nobody</span>) },
    { key: 'reason', header: 'Reason', render: (r) => (r.reason ? <span className="block min-w-[10rem] max-w-[18rem]">{r.reason}</span> : <span className="text-slate-400">—</span>) },
    { key: 'at', header: 'When', render: (r) => <span className="whitespace-nowrap text-xs text-slate-500 dark:text-slate-400">{formatDateTime(r.at)}</span> },
    { key: 'by', header: 'By', render: (r) => <span className="whitespace-nowrap">{r.by}</span> },
  ];
  return (
    <Card className="overflow-hidden">
      <CardHeader title="Moves between zones" subtitle={data ? `${data.total} ${data.total === 1 ? 'move' : 'moves'}` : undefined} icon={History}
        actions={<Select inputSize="sm" aria-label="Zone" value={zone} onChange={(e) => { setZone(e.target.value); setPage(1); }} options={zones.map((z) => ({ value: z.id, label: z.name }))} placeholder="All zones" className="!w-40" />} />
      {error ? (
        <div className="card-body"><Alert variant="error" title="Unable to load the history" action={<Button size="sm" variant="secondary" onClick={() => void refetch()}>Retry</Button>}>{(error as ApiError).message}</Alert></div>
      ) : (
        <DataTable<Move> columns={columns} rows={data?.rows ?? []} loading={isLoading || isFetching} skeletonRows={5} caption="Moves between zones"
          empty={<EmptyState icon={History} title="No moves yet" description="When the Head Office moves a lead, application or student to another zone, it is listed here." className="!py-10" />} />
      )}
      {data && data.total > data.per_page && <Pagination className="border-t border-slate-100 dark:border-slate-800" page={data.page} pages={data.pages} total={data.total} perPage={data.per_page} onPage={setPage} />}
    </Card>
  );
}
