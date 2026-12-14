import { useState } from 'react';
import { CircleCheck, ExternalLink, UserPlus } from 'lucide-react';
import { useQueryClient } from '@tanstack/react-query';
import { Alert, Button, EmptyState, Modal, Skeleton } from '@/components/ui';
import { AssignModal, ZoneDot, countLabel, type ZoneTable, type ZoneTarget } from '@/components/zones';
import type { ApiError } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { useApi } from '@/lib/queries';
import type { StrandedLeads } from '../types';

/**
 * Open leads that stay with a person who cannot work on them any more (login inactive or zone taken away): per zone with
 * "Give to ...". Opened after such a change and from the notice on the Users page.
 */
export function StrandedLeadsModal({ user, onClose }: { user: { id: number; name: string } | null; onClose: () => void }) {
  const { can } = useAuth();
  const qc = useQueryClient();
  const [give, setGive] = useState<{ table: ZoneTable; records: ZoneTarget[] } | null>(null);
  const { data, isLoading, error, refetch } = useApi<StrandedLeads>(['user-stranded', user?.id], `users/${user?.id}/stranded`, undefined, { enabled: !!user, staleTime: 0 });
  const refresh = () => {
    void refetch();
    void qc.invalidateQueries({ predicate: (q) => ['crud', 'users-stats', 'user-detail', 'enquiries-stats'].includes(String(q.queryKey[0])) });
  };
  const open = (table: ZoneTable, ids: number[], zone_id: number | null) => setGive({ table, records: ids.map((id) => ({ id, zone_id, person_id: user?.id })) });
  return (
    <>
      <Modal
        open={!!user && !give}
        onClose={onClose}
        size="lg"
        title={`Open leads of ${user?.name ?? ''}`}
        description={data && !data.groups.length ? undefined : 'This person cannot work on them any more: the login is inactive or does not work in the zone.'}
        footer={
          <>
            {can('enquiries') && !!data?.enquiries && <Button variant="ghost" icon={ExternalLink} to={`/enquiries?f.assigned_to=${user?.id}`}>Open the list</Button>}
            <Button variant="secondary" onClick={onClose}>{data?.groups.length ? 'Later' : 'Close'}</Button>
          </>
        }
      >
        {error ? (
          <Alert variant="error" title="Unable to load the leads">{(error as ApiError).message}</Alert>
        ) : isLoading || !data ? (
          <div className="space-y-2">{[0, 1].map((i) => <Skeleton key={i} className="h-16 w-full !rounded-xl" />)}</div>
        ) : !data.groups.length ? (
          <EmptyState icon={CircleCheck} title="Nothing is left" description="Every open lead has a person who can work on it." className="!py-8" />
        ) : (
          <ul className="space-y-2">
            {data.groups.map((g) => (
              <li key={g.zone_id ?? 0} className="flex flex-col gap-3 rounded-xl border border-slate-200 px-4 py-3 dark:border-slate-700 sm:flex-row sm:items-center">
                <div className="min-w-0 flex-1">
                  <p className="flex items-center gap-2 text-sm font-semibold text-slate-900 dark:text-white"><ZoneDot color={g.color} />{g.zone}</p>
                  <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                    {[g.enquiries ? countLabel('enquiries', g.enquiries) : '', g.admissions ? countLabel('admissions', g.admissions) : ''].filter(Boolean).join(' · ')}
                  </p>
                </div>
                <div className="flex flex-wrap gap-2">
                  {g.enquiries > 0 && can('enquiries', 'edit') && <Button size="sm" icon={UserPlus} onClick={() => open('enquiries', g.enquiry_ids ?? [], g.zone_id)}>Give {countLabel('enquiries', g.enquiries)} to…</Button>}
                  {g.admissions > 0 && can('admissions', 'edit') && <Button size="sm" variant="secondary" icon={UserPlus} onClick={() => open('admissions', g.admission_ids ?? [], g.zone_id)}>Give {countLabel('admissions', g.admissions)} to…</Button>}
                </div>
              </li>
            ))}
          </ul>
        )}
      </Modal>
      <AssignModal target={give} onClose={() => setGive(null)} onDone={refresh} />
    </>
  );
}
