import { useEffect, useMemo, useState } from 'react';
import { useBlocker, useSearchParams } from 'react-router-dom';
import clsx from 'clsx';
import { Building2, Copy, Printer, RotateCcw, Save, UtensilsCrossed } from 'lucide-react';
import { Alert, Badge, Button, Card, CardHeader, EmptyState, Input, PageHeader, Select, Skeleton, Textarea, useConfirm, useToast } from '@/components/ui';
import { api, ApiError } from '@/lib/api';
import { useApi } from '@/lib/queries';
import { useAuth } from '@/lib/auth';
import { formatDateTime } from '@/lib/format';
import { useHostelRefresh } from './hostel/AllocationDialogs';
import { openHostelPrint, type HostelStat } from './hostel/shared';

interface Week {
  hostel: { id: number; name: string; code: string };
  meals: Record<string, string>;
  timings: Record<string, string>;
  days: { day_no: number; day: string; meals: Record<string, string> }[];
  today: number;
  filled: number;
  updated_at: string | null;
}
type Draft = { days: Record<number, Record<string, string>>; timings: Record<string, string> };

const toDraft = (w: Week): Draft => ({ days: Object.fromEntries(w.days.map((d) => [d.day_no, { ...d.meals }])), timings: { ...w.timings } });
const EXAMPLES: Record<string, string> = { breakfast: 'e.g. Poha, boiled egg, tea', lunch: 'e.g. Rice, dal, seasonal vegetable, salad', snacks: 'e.g. Tea, biscuits', dinner: 'e.g. Roti, paneer, dal, kheer' };
const TIMES: Record<string, string> = { breakfast: '7:30 - 9:00 AM', lunch: '12:30 - 2:00 PM', snacks: '5:00 - 6:00 PM', dinner: '8:00 - 9:30 PM' };

export default function HostelMessPage() {
  const { can } = useAuth();
  const toast = useToast();
  const confirm = useConfirm();
  const refresh = useHostelRefresh();
  const [params, setParams] = useSearchParams();
  const { data: overview, isLoading: loadingHostels, error: hostelsError } = useApi<{ hostels: HostelStat[] }>(['hostel', 'overview'], 'hostel/overview');
  const hostels = useMemo(() => overview?.hostels ?? [], [overview]);
  const hostelId = Number(params.get('hostel')) || hostels[0]?.id || 0;
  const { data: w, isLoading, error } = useApi<Week>(['hostel', 'mess', hostelId], `hostel/mess/${hostelId}`, undefined, { enabled: !!hostelId });
  const [draft, setDraft] = useState<Draft | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const canEdit = can('hostel', 'edit');
  const failed = error || hostelsError;
  const dirty = !!w && !!draft && JSON.stringify(draft) !== JSON.stringify(toDraft(w));

  useEffect(() => {
    if (w) {
      setDraft(toDraft(w));
      setErrors({});
    }
  }, [w]);
  // leaving the page or reloading the browser tab with unsaved changes asks first
  useEffect(() => {
    if (!dirty) return;
    const ask = (e: BeforeUnloadEvent) => e.preventDefault();
    window.addEventListener('beforeunload', ask);
    return () => window.removeEventListener('beforeunload', ask);
  }, [dirty]);
  const blocker = useBlocker(({ currentLocation, nextLocation }) => dirty && currentLocation.pathname !== nextLocation.pathname);
  useEffect(() => {
    if (blocker.state !== 'blocked') return;
    void confirm({ title: 'Leave without saving?', message: 'The changes in this menu are not saved.', confirmText: 'Leave', danger: true }).then((ok) => (ok ? blocker.proceed() : blocker.reset()));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [blocker.state]);

  const setItem = (day: number, meal: string, v: string) => setDraft((d) => d && { ...d, days: { ...d.days, [day]: { ...d.days[day], [meal]: v } } });
  const changeHostel = async (id: string) => {
    if (dirty && !(await confirm({ title: 'Leave without saving?', message: 'The changes in this menu are not saved.', confirmText: 'Leave', danger: true }))) return;
    setParams({ hostel: id }, { replace: true });
  };
  const copyDay = async (from: number) => {
    if (!draft || !w) return;
    const day = w.days.find((d) => d.day_no === from)?.day;
    if (!(await confirm({ title: `Copy ${day} to all days?`, message: 'The meals of the other six days are replaced. You can still undo before saving.', confirmText: 'Copy' }))) return;
    setDraft({ ...draft, days: Object.fromEntries(w.days.map((d) => [d.day_no, { ...draft.days[from] }])) });
  };
  const save = async () => {
    if (!draft) return;
    setBusy(true);
    setErrors({});
    try {
      const res = await api.post(`hostel/mess/${hostelId}`, draft);
      toast.success(res.message);
      await refresh();
    } catch (e) {
      const err = e as ApiError;
      setErrors((err.errors ?? {}) as Record<string, string>);
      toast.error(err.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <PageHeader
        title="Mess Menu"
        description="Weekly menu and meal timings. Residents see the menu of their hostel in the student portal."
        breadcrumbs={[{ label: 'Hostel', to: '/hostel' }, { label: 'Mess Menu' }]}
        actions={
          <>
            <Select aria-label="Hostel" className="!w-auto" value={String(hostelId || '')} onChange={(e) => void changeHostel(e.target.value)} options={hostels.map((h) => ({ value: h.id, label: h.name }))} />
            <Button variant="secondary" icon={Printer} disabled={!w?.filled || dirty} title={dirty ? 'Save the menu first' : undefined} onClick={() => openHostelPrint(`mess/${hostelId}`)}>Print</Button>
            {canEdit && dirty && <Button variant="ghost" icon={RotateCcw} onClick={() => w && setDraft(toDraft(w))}>Undo</Button>}
            {canEdit && <Button icon={Save} loading={busy} disabled={!dirty} onClick={() => void save()}>Save menu</Button>}
          </>
        }
      />
      {failed && <Alert variant="error" title="Unable to load the menu" className="mb-6">{(failed as Error).message}</Alert>}
      {!loadingHostels && !hostelsError && hostels.length === 0 ? (
        <Card><EmptyState icon={Building2} title="No hostels yet" description="Add a hostel first, then write its mess menu." action={<Button to="/hostel/rooms?tab=hostels" icon={Building2}>Add hostel</Button>} /></Card>
      ) : failed ? null : isLoading || !w || !draft ? (
        <Card><div className="card-body space-y-3">{[0, 1, 2, 3, 4].map((i) => <Skeleton key={i} className="h-20" />)}</div></Card>
      ) : (
        <Card>
          <CardHeader
            title={w.hostel.name}
            subtitle={w.updated_at ? `Last saved ${formatDateTime(w.updated_at)}` : 'No menu saved yet. Empty meals are not shown to residents.'}
            icon={UtensilsCrossed}
            actions={dirty ? <Badge color="amber">Not saved</Badge> : undefined}
          />
          <div className="card-body">
            <div className="hidden gap-3 lg:grid lg:grid-cols-[8.5rem_repeat(4,minmax(0,1fr))]">
              <span />
              {Object.entries(w.meals).map(([m, label]) => <p key={m} className="text-sm font-semibold text-slate-900 dark:text-white">{label}</p>)}
            </div>
            <div className="mt-2 grid grid-cols-1 gap-3 border-b border-slate-100 pb-4 dark:border-slate-800 sm:grid-cols-2 lg:grid-cols-[8.5rem_repeat(4,minmax(0,1fr))]">
              <p className="self-center text-sm font-medium text-slate-500 dark:text-slate-400 sm:col-span-2 lg:col-span-1">Timings</p>
              {Object.entries(w.meals).map(([m, label]) => (
                <div key={m}>
                  <p className="mb-1 text-xs font-medium text-slate-500 lg:hidden">{label}</p>
                  <Input inputSize="sm" aria-label={`${label} timing`} maxLength={60} disabled={!canEdit} value={draft.timings[m] ?? ''} invalid={!!errors[`timings.${m}`]} placeholder={`e.g. ${TIMES[m] ?? ''}`} onChange={(e) => setDraft({ ...draft, timings: { ...draft.timings, [m]: e.target.value } })} />
                </div>
              ))}
            </div>
            <ul className="divide-y divide-slate-100 dark:divide-slate-800">
              {w.days.map((d) => (
                <li key={d.day_no} className={clsx('grid grid-cols-1 gap-3 py-4 sm:grid-cols-2 lg:grid-cols-[8.5rem_repeat(4,minmax(0,1fr))]', d.day_no === w.today && '-mx-3 rounded-xl bg-brand-50/60 px-3 dark:bg-brand-500/10')}>
                  <div className="flex items-center gap-2 sm:col-span-2 lg:col-span-1 lg:flex-col lg:items-start">
                    <p className="font-semibold text-slate-900 dark:text-white">{d.day}</p>
                    {d.day_no === w.today && <Badge color="blue">Today</Badge>}
                    {canEdit && Object.values(draft.days[d.day_no] ?? {}).some((v) => v.trim()) && (
                      <button type="button" onClick={() => void copyDay(d.day_no)} className="ml-auto inline-flex items-center gap-1 text-xs font-medium text-brand-700 hover:underline dark:text-brand-300 lg:ml-0"><Copy className="h-3.5 w-3.5" aria-hidden /> Copy to all days</button>
                    )}
                  </div>
                  {Object.entries(w.meals).map(([m, label]) => (
                    <div key={m}>
                      <p className="mb-1 text-xs font-medium text-slate-500 lg:hidden">{label}</p>
                      <Textarea rows={2} maxLength={500} disabled={!canEdit} aria-label={`${d.day} ${label}`} value={draft.days[d.day_no]?.[m] ?? ''} invalid={!!errors[`days.${d.day_no}.${m}`]} placeholder={canEdit && d.day_no === 1 ? EXAMPLES[m] : undefined} onChange={(e) => setItem(d.day_no, m, e.target.value)} className="!text-sm" />
                      {errors[`days.${d.day_no}.${m}`] && <p className="mt-1 text-xs text-red-600">{errors[`days.${d.day_no}.${m}`]}</p>}
                    </div>
                  ))}
                </li>
              ))}
            </ul>
          </div>
        </Card>
      )}
    </>
  );
}
