import { useState } from 'react';
import { ArrowRightLeft } from 'lucide-react';
import { Alert, Button, Card, Field, Modal, Select, useToast } from '@/components/ui';
import { ZoneDot } from '@/components/zones';
import { api, type ApiError } from '@/lib/api';
import { useZone } from '@/lib/auth';
import { useInvalidate } from '@/lib/queries';
import type { ZoneState, ZonesOverview } from './shared';

interface Moving { state: string; zoneId: number | null }

/** Which state belongs to which zone. */
export function StatesTab({ data }: { data: ZonesOverview }) {
  const [moving, setMoving] = useState<Moving | null>(null);
  const groups: { id: number | null; name: string; color: string | null; states: ZoneState[] }[] = [
    ...data.zones.map((z) => ({ id: z.id, name: z.name, color: z.color, states: z.states })),
    ...(data.head_office?.states.length ? [{ id: null, name: 'Head Office list', color: null, states: data.head_office.states }] : []),
  ];
  return (
    <>
      <Alert variant="info" className="mb-5" title="The home state decides the zone">A change here counts for new records only. Records that already exist stay where they are. You can move them from the lists.</Alert>
      <div className="gap-5 md:columns-2 xl:columns-3">
        {groups.map((g) => (
          <Card key={g.id ?? 0} className="mb-5 break-inside-avoid overflow-hidden">
            <div className="flex items-center gap-2 border-b border-slate-100 px-4 py-3 dark:border-slate-800">
              <ZoneDot color={g.color} />
              <h3 className="min-w-0 flex-1 truncate text-sm font-semibold text-slate-900 dark:text-white">{g.name}</h3>
              <span className="text-xs text-slate-500 dark:text-slate-400">{g.states.length} {g.states.length === 1 ? 'state' : 'states'}</span>
            </div>
            {g.states.length === 0 ? (
              <p className="px-4 py-6 text-center text-sm text-slate-500">No state belongs to this zone.</p>
            ) : (
              <ul className="divide-y divide-slate-100 dark:divide-slate-800">
                {g.states.map((s) => (
                  <li key={s.state} className="flex items-center gap-2 py-1.5 pl-4 pr-2">
                    <span className="min-w-0 flex-1 py-1 text-sm leading-tight text-slate-800 dark:text-slate-100">
                      {s.state}
                      {s.office_city && <span className="block text-xs text-slate-500 dark:text-slate-400">Office: {s.office_city}</span>}
                    </span>
                    <Button size="xs" variant="ghost" icon={ArrowRightLeft} onClick={() => setMoving({ state: s.state, zoneId: g.id })} aria-label={`Move ${s.state} to another zone`}>Move</Button>
                  </li>
                ))}
              </ul>
            )}
          </Card>
        ))}
      </div>
      <MoveState moving={moving} onClose={() => setMoving(null)} />
    </>
  );
}

function MoveState({ moving, onClose }: { moving: Moving | null; onClose: () => void }) {
  const { zones } = useZone(); // all zones, also while the page shows one zone only
  const toast = useToast();
  const invalidate = useInvalidate();
  const [zone, setZone] = useState('');
  const [error, setError] = useState('');
  const [saving, setSaving] = useState(false);
  const close = () => {
    setZone('');
    setError('');
    onClose();
  };
  const save = async () => {
    if (!moving) return;
    if (!zone) {
      setError('Select the new zone.');
      return;
    }
    setSaving(true);
    setError('');
    try {
      const res = await api.post('zones/states', { state: moving.state, zone_id: zone === 'none' ? null : Number(zone) });
      toast.success(res.message);
      await invalidate('zones');
      close();
    } catch (e) {
      const err = e as ApiError;
      setError(Object.values(err.errors ?? {})[0] ?? err.message);
    } finally {
      setSaving(false);
    }
  };
  const options = [...zones.map((z) => ({ value: String(z.id), label: z.name })), { value: 'none', label: 'Head Office list' }].filter((o) => o.value !== String(moving?.zoneId ?? 'none'));
  return (
    <Modal open={!!moving} onClose={close} static={saving} size="sm" title={`Move ${moving?.state ?? 'state'}`} description="Only new records follow the change."
      footer={<><Button variant="secondary" onClick={close} disabled={saving}>Cancel</Button><Button onClick={save} loading={saving}>Move state</Button></>}>
      <Field label="New zone" required htmlFor="state-zone" error={error}>
        <Select id="state-zone" value={zone} onChange={(e) => { setZone(e.target.value); setError(''); }} options={options} placeholder="Select a zone" invalid={!!error} />
      </Field>
    </Modal>
  );
}
