import { useState } from 'react';
import clsx from 'clsx';
import { UtensilsCrossed } from 'lucide-react';
import { Section } from '../../../components/Ui';
import type { StudentHostel } from '../../shared/types';

/** Mess menu of the student's hostel: opens on today, one button per day. */
export function MessMenu({ mess }: { mess: NonNullable<StudentHostel['mess']> }) {
  const [day, setDay] = useState(mess.today);
  const d = mess.days.find((x) => x.day_no === day) ?? mess.days[0];
  const meals = Object.entries(mess.meals).filter(([m]) => d.meals[m] || mess.timings[m]);
  return (
    <Section title="Mess menu" subtitle={d.day_no === mess.today ? `Today, ${d.day}` : d.day} icon={UtensilsCrossed}>
      <div className="mb-4 grid grid-cols-7 gap-1 sm:flex sm:gap-1.5" role="group" aria-label="Day">
        {mess.days.map((x) => (
          <button
            key={x.day_no}
            type="button"
            aria-pressed={x.day_no === day}
            onClick={() => setDay(x.day_no)}
            className={clsx(
              'rounded-full py-1.5 text-center text-xs sm:px-3 font-semibold transition-colors',
              x.day_no === day ? 'bg-brand-900 text-white dark:bg-brand-600' : 'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700',
            )}
          >
            {x.day.slice(0, 3)}
            {x.day_no === mess.today && <span className="sr-only"> (today)</span>}
          </button>
        ))}
      </div>
      {meals.length === 0 ? (
        <p className="text-sm text-slate-500">No menu for {d.day}.</p>
      ) : (
        <dl className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          {meals.map(([m, label]) => (
            <div key={m} className="rounded-2xl border border-slate-200/80 p-3.5 dark:border-slate-800">
              <dt className="flex flex-wrap items-baseline justify-between gap-x-3">
                <span className="text-sm font-semibold text-slate-900 dark:text-white">{label}</span>
                {mess.timings[m] && <span className="text-xs text-slate-500">{mess.timings[m]}</span>}
              </dt>
              <dd className="mt-1 text-sm text-slate-600 dark:text-slate-300">{d.meals[m] || 'Not announced'}</dd>
            </div>
          ))}
        </dl>
      )}
    </Section>
  );
}
