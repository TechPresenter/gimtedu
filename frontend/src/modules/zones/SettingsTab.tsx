import { useEffect, useState, type FormEvent } from 'react';
import { BellRing, MapPinned, Save } from 'lucide-react';
import { Alert, Button, Card, CardHeader, Field, Input, Toggle, useToast } from '@/components/ui';
import { ZoneDot } from '@/components/zones';
import { api, type ApiError } from '@/lib/api';
import { useInvalidate } from '@/lib/queries';
import type { ZoneInfo, ZonesOverview } from './shared';

/** How new leads are given and when the "nobody has called" alert comes. */
export function SettingsTab({ data }: { data: ZonesOverview }) {
  const toast = useToast();
  const invalidate = useInvalidate();
  const [auto, setAuto] = useState(data.settings.auto_assign);
  const [hours, setHours] = useState(String(data.settings.first_call_hours));
  const [error, setError] = useState('');
  const [saving, setSaving] = useState(false);
  useEffect(() => {
    setAuto(data.settings.auto_assign);
    setHours(String(data.settings.first_call_hours));
  }, [data.settings.auto_assign, data.settings.first_call_hours]);
  const dirty = auto !== data.settings.auto_assign || hours !== String(data.settings.first_call_hours);

  const save = async (e: FormEvent) => {
    e.preventDefault();
    if (!/^\d{1,3}$/.test(hours) || Number(hours) > 240) {
      setError('Enter a whole number from 0 to 240.');
      return;
    }
    setSaving(true);
    setError('');
    try {
      const res = await api.put('zones/settings', { auto_assign: auto, first_call_hours: Number(hours) });
      toast.success(res.message);
      await invalidate('zones');
    } catch (err) {
      const x = err as ApiError;
      setError(x.errors?.first_call_hours ?? x.message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="grid grid-cols-1 items-start gap-6 xl:grid-cols-2">
      <form onSubmit={save} noValidate>
        <Card>
          <CardHeader title="Rules for all zones" icon={BellRing} />
          <div className="card-body space-y-6">
            <Toggle id="zone-auto" checked={auto} onChange={setAuto} label="Give new leads automatically" description="The counsellors of a zone get new leads one after the other. Without a counsellor the zonal head sees them unassigned." />
            <Field label="Alert when nobody has called" htmlFor="zone-hours" error={error} hint="The zonal head gets one notification for a lead that is still new after this time. 0 switches the alert off.">
              <Input id="zone-hours" type="number" inputMode="numeric" min={0} max={240} value={hours} onChange={(e) => setHours(e.target.value)} suffix="hours" invalid={!!error} className="max-w-full" />
            </Field>
          </div>
          <div className="flex justify-end border-t border-slate-100 px-5 py-3.5 dark:border-slate-800">
            <Button type="submit" icon={Save} loading={saving} disabled={!dirty}>Save</Button>
          </div>
        </Card>
      </form>
      <Card>
        <CardHeader title="Each zone" subtitle="Main office city and automatic giving" icon={MapPinned} />
        {!data.settings.auto_assign && <div className="px-5 pt-4"><Alert variant="info">Automatic giving is off for all zones, so these switches have no effect now.</Alert></div>}
        <ul className="divide-y divide-slate-100 dark:divide-slate-800">{data.zones.map((z) => <ZoneSettings key={z.id} zone={z} />)}</ul>
      </Card>
    </div>
  );
}

function ZoneSettings({ zone }: { zone: ZoneInfo }) {
  const toast = useToast();
  const invalidate = useInvalidate();
  const [city, setCity] = useState(zone.hq_city ?? '');
  const [busy, setBusy] = useState(false);
  useEffect(() => setCity(zone.hq_city ?? ''), [zone.hq_city]);
  const put = async (body: Record<string, unknown>) => {
    setBusy(true);
    try {
      const res = await api.put(`zones/${zone.id}`, body);
      toast.success(res.message);
      await invalidate('zones');
    } catch (e) {
      toast.error((e as ApiError).message);
    } finally {
      setBusy(false);
    }
  };
  const changed = city.trim() !== (zone.hq_city ?? '');
  const submit = (e: FormEvent) => {
    e.preventDefault();
    if (changed) void put({ hq_city: city.trim() });
  };
  return (
    <li className="flex flex-wrap items-center gap-x-4 gap-y-2.5 px-5 py-3.5">
      <span className="flex min-w-0 flex-1 items-center gap-2 text-sm font-semibold text-slate-900 sm:w-36 sm:flex-none dark:text-white"><ZoneDot color={zone.color} /><span className="truncate">{zone.name}</span></span>
      <form className="order-last flex w-full items-center gap-2 sm:order-none sm:w-auto sm:min-w-0 sm:flex-1" onSubmit={submit}>
        <Input inputSize="sm" value={city} maxLength={80} onChange={(e) => setCity(e.target.value)} placeholder="Main office city" aria-label={`Main office city of the ${zone.name}`} />
        {changed && <Button type="submit" size="sm" loading={busy}>Save</Button>}
      </form>
      <Toggle checked={zone.auto_assign} disabled={busy} onChange={(v) => void put({ auto_assign: v })} label={<span className="text-xs leading-6">Automatic</span>} />
    </li>
  );
}
