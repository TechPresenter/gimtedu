import { useState, type ReactNode } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { ArrowRightLeft, UserPlus } from 'lucide-react';
import type { DropdownItem } from '@/components/ui';
import type { CrudBulkAction } from '@/components/crud';
import { useAuth, useZone } from '@/lib/auth';
import type { Paginated, Row } from '@/lib/types';
import { AssignModal } from './AssignModal';
import { TransferModal } from './TransferModal';
import { rowZone } from './ZoneBadge';
import { PERSON_COLUMN, TABLE_PERM, type ZoneTable, type ZoneTarget } from './types';

interface Open {
  table: ZoneTable;
  records: ZoneTarget[];
  clear?: () => void;
}

/**
 * "Give to ..." and "Move to another zone" for one table: menu items, bulk buttons and the two dialogs.
 *   const zone = useZoneActions('enquiries');
 *   <CrudTable rowMenu={(r) => [...zone.rowItems(r)]} bulkActions={zone.bulkActions} />  {zone.dialogs}
 * A counsellor gets neither, a zonal head can give, Head Office (zones.manage) can also move. The server checks the same.
 */
export function useZoneActions(table: ZoneTable) {
  const { can } = useAuth();
  const { headOffice, own } = useZone();
  const qc = useQueryClient();
  const [give, setGive] = useState<Open | null>(null);
  const [move, setMove] = useState<Open | null>(null);
  const column = PERSON_COLUMN[table];
  const canGive = !!column && !own && can(TABLE_PERM[table], 'edit');
  const canMove = headOffice && can('zones', 'manage');

  const toTarget = (r: Row): ZoneTarget => ({
    id: Number(r.id),
    name: String(r.name ?? r.full_name ?? '') || undefined,
    zone_id: rowZone(r),
    person_id: column && r[column] !== undefined ? (r[column] ? Number(r[column]) : null) : undefined,
  });

  const openGive = (records: ZoneTarget[], clear?: () => void) => setGive({ table, records, clear });
  const openMove = (records: ZoneTarget[], clear?: () => void) => setMove({ table, records, clear });

  /** The table hands over ids only: zone and person come from the rows that were loaded for the list. */
  const fromIds = (ids: number[]): ZoneTarget[] => {
    const rows = new Map<number, Row>();
    qc.getQueriesData<Paginated<Row>>({ queryKey: ['crud', table] }).forEach(([, d]) => d?.rows?.forEach?.((r) => rows.set(Number(r.id), r)));
    return ids.map((id) => (rows.has(id) ? toTarget(rows.get(id) as Row) : { id }));
  };

  const done = (open: Open | null) => {
    open?.clear?.();
    // the records of the same person can change on every screen (board, profile, student, figures)
    void qc.invalidateQueries({ predicate: (query) => !['crud-meta', 'lookup'].includes(String(query.queryKey[0])) });
  };

  const rowItems = (r: Row): (DropdownItem | false)[] => [
    canGive && { label: 'Give to…', icon: UserPlus, onClick: () => openGive([toTarget(r)]) },
    canMove && { label: 'Move to another zone…', icon: ArrowRightLeft, onClick: () => openMove([toTarget(r)]) },
  ];
  const bulkActions: CrudBulkAction[] = [
    ...(canGive ? [{ label: 'Give to…', icon: UserPlus, onClick: (ids: number[], clear: () => void) => openGive(fromIds(ids), clear) }] : []),
    ...(canMove ? [{ label: 'Move to zone…', icon: ArrowRightLeft, onClick: (ids: number[], clear: () => void) => openMove(fromIds(ids), clear) }] : []),
  ];
  const dialogs: ReactNode = (
    <>
      {canGive && <AssignModal target={give} onClose={() => setGive(null)} onDone={() => done(give)} />}
      {canMove && <TransferModal target={move} onClose={() => setMove(null)} onDone={() => done(move)} />}
    </>
  );
  return { canGive, canMove, toTarget, give: openGive, move: openMove, rowItems, bulkActions, dialogs };
}
