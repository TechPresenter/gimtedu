<?php
/**
 * Zones: who gets a new lead, moving records between zones, the "nobody has called yet" alert and the figures per zone.
 * Who may SEE what is decided in app/zones.php; read that file first.
 *
 *   zone_route('enquiries', $id)                      zone + counsellor of a new lead (after every db_insert of a lead)
 *   zone_assign('enquiries', [$ids], $userId)         give records to a person (checks that the person works in the zone)
 *   zone_transfer('enquiries', [$ids], $zoneId, ...)  Head Office moves records (with their application, student, contact)
 *   zone_assignee_error($userId, $zoneId)             null, or why this person cannot get a record of the zone
 *   zone_assignees($zoneId)                           people who can get a record of the zone
 *   zone_escalate_due()                               tell the zonal head about leads that nobody has called
 *   zone_performance($from, $to)                      one row per zone; zone_team($zoneId, ...) one row per person
 *   zone_crud_select/join/column/filters()            zone column and filter of a CRUD list (app/modules)
 */

require_once __DIR__ . '/phone.php';

/** Word for one record in messages. */
function zone_record_label(string $table, int $n = 1): string
{
    $one = ['enquiries' => 'enquiry', 'admissions' => 'application', 'students' => 'student', 'contact_messages' => 'message', 'hostel_interests' => 'hostel interest', 'wa_contacts' => 'WhatsApp contact'][$table] ?? 'record';
    return $n === 1 ? $one : ($one === 'enquiry' ? 'enquiries' : $one . 's');
}

/* ------------------------------------------------------------------ people of a zone */

/**
 * Active staff who can get leads / applications: id, name, designation, level, zones. $zoneId null = records without a zone
 * (Head Office list): everybody is offered, because giving such a record to a zone person also puts it into that zone.
 */
function zone_assignees(?int $zoneId = null, string $module = 'enquiries'): array
{
    $rows = zone_unscoped(fn () => db_all("SELECT DISTINCT u.id, u.name, u.designation, u.avatar FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
        LEFT JOIN role_permissions rp ON rp.role_id = r.id LEFT JOIN permissions p ON p.id = rp.permission_id
        WHERE u.status = 'active' AND (r.is_super = 1 OR (p.module = ? AND p.action IN ('edit', 'manage'))) ORDER BY u.name", [$module]));
    $out = [];
    foreach ($rows as $r) {
        $login = zone_login((int) $r['id']);
        if ($zoneId !== null && !zone_covers((int) $r['id'], $zoneId)) {
            continue;
        }
        if ($login['level'] !== 'all' && !$login['zones']) {
            continue;
        }
        $out[] = ['id' => (int) $r['id'], 'name' => $r['name'], 'designation' => $r['designation'], 'avatar' => $r['avatar'], 'level' => $login['level'], 'zones' => $login['zones'],
            'zone_names' => $login['level'] === 'all' ? 'Head Office' : implode(', ', array_map('zone_name', $login['zones']))];
    }
    return $out;
}

/** Why $userId cannot get a record of the zone, or null when it is fine. Use it wherever a person is chosen. */
function zone_assignee_error(int $userId, ?int $zoneId, string $module = 'enquiries'): ?string
{
    foreach (zone_assignees(null, $module) as $p) {
        if ($p['id'] === $userId) {
            $me = function_exists('user_id') ? user_id() : null;
            if ($me && zone_restricted()) {
                $mine = zone_login($me);
                if ($mine['level'] === 'own' && $userId !== $me) {
                    return 'Only the zonal head or the Head Office can give a record to another person.';
                }
                if ($p['level'] === 'all' || !array_intersect($p['zones'], $mine['zones'])) {
                    return $p['name'] . ' does not work in your zone.';
                }
            }
            if ($p['level'] === 'all') {
                return null;
            }
            if ($zoneId === null) {
                return count($p['zones']) === 1 ? null : $p['name'] . ' works in several zones. Choose the zone of the record first.';
            }
            return in_array($zoneId, $p['zones'], true) ? null : $p['name'] . ' does not work in the ' . zone_name($zoneId) . '.';
        }
    }
    return 'Select an active person who handles ' . ($module === 'admissions' ? 'applications.' : 'enquiries.');
}

/** Logins of one level ('own' = counsellors, 'zone' = zonal heads) that work in the zone and can open $module. */
function zone_people(int $zoneId, string $level, string $module = 'enquiries'): array
{
    $ids = zone_unscoped(fn () => array_map('intval', db_column("SELECT u.id FROM users u JOIN user_zones uz ON uz.user_id = u.id WHERE uz.zone_id = ? AND u.status = 'active' ORDER BY u.id", [$zoneId])));
    return array_values(array_filter($ids, fn ($id) => zone_login($id)['level'] === $level && !empty(zone_user_permissions($id)[$module]['view'])));
}

/** Permissions of any user; works in CLI / website requests too, where app/auth.php is not loaded. */
function zone_user_permissions(int $userId): array
{
    static $cache = [];
    if (!isset($cache[$userId])) {
        $perms = [];
        foreach (zone_unscoped(fn () => db_all('SELECT DISTINCT p.module, p.action FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.id = rp.permission_id WHERE ur.user_id = ?', [$userId])) as $r) {
            $perms[$r['module']][$r['action']] = true;
        }
        $cache[$userId] = zone_login($userId)['level'] === 'all' ? $perms : zone_limit_permissions($perms);
    }
    return $cache[$userId];
}

/** The counsellor whose turn it is in the zone (round robin), or null when the zone has none or automatic giving is off. */
function zone_next_counsellor(int $zoneId): ?int
{
    if (setting('zone_auto_assign', '1') !== '1') {
        return null;
    }
    return zone_unscoped(fn () => db_transaction(function () use ($zoneId): ?int {
        $z = db_row("SELECT auto_assign, last_assigned_user_id FROM zones WHERE id = ? AND status = 'active' FOR UPDATE", [$zoneId]);
        $pool = $z && $z['auto_assign'] ? zone_people($zoneId, 'own') : [];
        if (!$pool) {
            return null;
        }
        $next = $pool[0];
        foreach ($pool as $id) {
            if ($id > (int) $z['last_assigned_user_id']) {
                $next = $id;
                break;
            }
        }
        db_update('zones', ['last_assigned_user_id' => $next], 'id = ?', [$zoneId]);
        return $next;
    }));
}

/* ------------------------------------------------------------------ new leads */

/**
 * Zone and counsellor of a new enquiry / application. Call it after the insert and before notify(): it fills what is empty
 * and never takes a record away from somebody. Sends no message itself. Returns ['zone_id' => ?int, 'assigned_to' => ?int].
 */
function zone_route(string $table, int $id): array
{
    if (!in_array($table, ['enquiries', 'admissions'], true) || !in_array('zone_id', db_table_columns($table), true)) {
        return ['zone_id' => null, 'assigned_to' => null];
    }
    return zone_unscoped(function () use ($table, $id): array {
        $r = db_row('SELECT * FROM ' . $table . ' WHERE id = ?', [$id]);
        if (!$r) {
            return ['zone_id' => null, 'assigned_to' => null];
        }
        $set = [];
        $zone = $r['zone_id'] ? (int) $r['zone_id'] : zone_by_state($r['state'] ?? null, $r['country'] ?? null);
        $person = $r['assigned_to'] ? (int) $r['assigned_to'] : null;
        // an application stays with the counsellor (and zone) of the enquiry it came from
        $enquiry = $table === 'admissions' && $r['enquiry_id'] ? db_row('SELECT zone_id, assigned_to FROM enquiries WHERE id = ?', [(int) $r['enquiry_id']]) : null;
        if ($enquiry) {
            $zone = $zone ?? ($enquiry['zone_id'] ? (int) $enquiry['zone_id'] : null);
            if ($person === null && $enquiry['assigned_to'] && ($zone === null || zone_covers((int) $enquiry['assigned_to'], $zone))) {
                $person = (int) $enquiry['assigned_to'];
            }
        }
        if ($zone !== null && $person === null) {
            $person = zone_next_counsellor($zone);
        }
        if ($zone !== null && !$r['zone_id']) {
            $set['zone_id'] = $zone;
        }
        if ($person !== null && !$r['assigned_to']) {
            $set += ['assigned_to' => $person, 'assigned_at' => date('Y-m-d H:i:s')];
        }
        if ($set) {
            db_update($table, $set, 'id = ?', [$id]);
        }
        if ($enquiry && !$enquiry['zone_id'] && $zone !== null) {
            zone_move_person('enquiries', (int) $r['enquiry_id'], $zone, $person, 'Home state known from the application', true); // the enquiry had no state yet
        }
        return ['zone_id' => $zone, 'assigned_to' => $person];
    });
}

/* ------------------------------------------------------------------ giving and moving records */

/** Records that belong to the same person: [table => [ids]] (enquiry, website message, application, student, WhatsApp contact), without $table/$id. */
function zone_linked_records(string $table, int $id): array
{
    return zone_unscoped(function () use ($table, $id): array {
        $found = [$table => [$id]];
        $add = function (string $t, array $ids) use (&$found): void {
            foreach (array_filter(array_map('intval', $ids)) as $i) {
                if (!in_array($i, $found[$t] ?? [], true)) {
                    $found[$t][] = $i;
                }
            }
        };
        $wa = in_array('zone_id', db_table_columns('wa_contacts'), true);
        for ($round = 0; $round < 3; $round++) {
            foreach ($found['contact_messages'] ?? [] as $i) {
                $add('enquiries', db_column('SELECT enquiry_id FROM contact_messages WHERE id = ?', [$i]));
            }
            foreach ($found['enquiries'] ?? [] as $i) {
                $add('contact_messages', db_column('SELECT id FROM contact_messages WHERE enquiry_id = ?', [$i]));
                $add('admissions', array_merge(db_column('SELECT admission_id FROM enquiries WHERE id = ?', [$i]), db_column('SELECT id FROM admissions WHERE enquiry_id = ?', [$i])));
            }
            foreach ($found['admissions'] ?? [] as $i) {
                $add('enquiries', array_merge(db_column('SELECT enquiry_id FROM admissions WHERE id = ?', [$i]), db_column('SELECT id FROM enquiries WHERE admission_id = ?', [$i])));
                $add('students', array_merge(db_column('SELECT student_id FROM admissions WHERE id = ?', [$i]), db_column('SELECT id FROM students WHERE admission_id = ?', [$i])));
            }
            foreach ($found['students'] ?? [] as $i) {
                $add('admissions', array_merge(db_column('SELECT admission_id FROM students WHERE id = ?', [$i]), db_column('SELECT id FROM admissions WHERE student_id = ?', [$i])));
            }
            foreach ($wa ? ['enquiries' => 'enquiry_id', 'admissions' => 'admission_id', 'students' => 'student_id'] : [] as $t => $col) {
                foreach ($found[$t] ?? [] as $i) {
                    $add('wa_contacts', db_column("SELECT id FROM wa_contacts WHERE $col = ?", [$i]));
                }
            }
            foreach ($table === 'wa_contacts' && $round === 0 ? [$id] : [] as $i) {
                $c = db_row('SELECT enquiry_id, admission_id, student_id FROM wa_contacts WHERE id = ?', [$i]) ?: [];
                foreach (['enquiries' => 'enquiry_id', 'admissions' => 'admission_id', 'students' => 'student_id'] as $t => $col) {
                    $add($t, [$c[$col] ?? 0]);
                }
            }
        }
        $found[$table] = array_values(array_diff($found[$table], [$id]));
        return array_filter($found);
    });
}

/**
 * Put a record and the records of the same person (zone_linked_records()) into a zone and give them to $person (null =
 * nobody), with a history row for each. $onlyEmpty: linked records that have a zone already stay where they are. It checks
 * no rights: zone_assign(), zone_transfer() and the lead forms call it after their own checks. Returns the number of linked records.
 */
function zone_move_person(string $table, int $id, ?int $zoneId, ?int $person, string $reason = '', bool $onlyEmpty = false): int
{
    return zone_unscoped(fn () => db_transaction(function () use ($table, $id, $zoneId, $person, $reason, $onlyEmpty): int {
        $list = zone_linked_records($table, $id);
        $list[$table] = array_merge([$id], $list[$table] ?? []);
        $linked = 0;
        foreach ($list as $t => $ids) {
            $col = ZONE_ROOTS[$t];
            foreach ($ids as $rid) {
                $main = $t === $table && $rid === $id;
                $row = db_row('SELECT * FROM ' . $t . ' WHERE id = ?', [$rid]);
                if (!$row || (!$main && $onlyEmpty && $row['zone_id'])) {
                    continue;
                }
                $set = ['zone_id' => $zoneId] + ($col !== null ? [$col => $person] : []);
                if ($col === 'assigned_to') {
                    $set['assigned_at'] = $person ? date('Y-m-d H:i:s') : null;
                }
                if ($t === 'enquiries') {
                    $set['escalated_at'] = null;
                }
                db_update($t, $set, 'id = ?', [$rid]);
                zone_log_move($t, (int) $rid, $row['zone_id'] ? (int) $row['zone_id'] : null, $zoneId, $col !== null && $row[$col] ? (int) $row[$col] : null, $col !== null ? $person : null, $reason);
                $linked += $main ? 0 : 1;
            }
        }
        return $linked;
    }));
}

/**
 * Give records to a person ($userId null = take them back). Records the signed-in user cannot see are skipped. A record of
 * the Head Office list that goes to a person with one zone moves into that zone. Throws CrudException when the person does
 * not fit. Returns the ids that were changed; the caller writes the activity log and the notification.
 */
function zone_assign(string $table, array $ids, ?int $userId, string $module = ''): array
{
    $person = ZONE_ROOTS[$table] ?? null;
    if ($person === null) {
        throw new CrudException('This record cannot be given to a person.');
    }
    $module = $module !== '' ? $module : ($table === 'admissions' ? 'admissions' : 'enquiries');
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $rows = $ids ? db_all("SELECT id, zone_id, $person AS person FROM " . $table . ' WHERE id IN (' . implode(',', $ids) . ')', []) : [];
    if ($userId === null && zone_restricted() && zone_login((int) user_id())['level'] === 'own') {
        throw new CrudException('Only the zonal head or the Head Office can take a record back.');
    }
    foreach ($userId ? $rows : [] as $r) {
        if ($e = zone_assignee_error($userId, $r['zone_id'] ? (int) $r['zone_id'] : null, $module)) {
            throw new CrudException($e);
        }
    }
    $login = $userId ? zone_login($userId) : null;
    $hasAt = in_array('assigned_at', db_table_columns($table), true);
    $hasEsc = in_array('escalated_at', db_table_columns($table), true);
    return db_transaction(function () use ($table, $rows, $userId, $person, $login, $hasAt, $hasEsc): array {
        $done = [];
        foreach ($rows as $r) {
            if ((int) $r['person'] === (int) $userId) {
                continue;
            }
            if (!$r['zone_id'] && $login && $login['level'] !== 'all') {
                zone_move_person($table, (int) $r['id'], $login['zones'][0], $userId, 'Given to a person of the zone', true);
            } else {
                $set = [$person => $userId] + ($hasAt ? ['assigned_at' => $userId ? date('Y-m-d H:i:s') : null] : []) + ($hasEsc ? ['escalated_at' => null] : []);
                zone_unscoped(fn () => db_update($table, $set, 'id = ?', [(int) $r['id']]));
            }
            $done[] = (int) $r['id'];
        }
        return $done;
    });
}

/** History row of a zone change. */
function zone_log_move(string $table, int $id, ?int $from, ?int $to, ?int $fromUser, ?int $toUser, string $reason = ''): void
{
    db_insert('zone_transfers', ['record_type' => $table, 'record_id' => $id, 'from_zone_id' => $from, 'to_zone_id' => $to, 'from_user_id' => $fromUser, 'to_user_id' => $toUser,
        'reason' => $reason !== '' ? mb_substr($reason, 0, 255) : null, 'created_by' => function_exists('user_id') ? user_id() : null]);
}

/**
 * Head Office moves records to another zone (null = Head Office list), together with the enquiry, website message,
 * application, student and WhatsApp contact of the same person. $userId = who gets them there; null = the next counsellor of the zone.
 * Returns ['moved' => n, 'linked' => n, 'person' => name|null].
 */
function zone_transfer(string $table, array $ids, ?int $zoneId, ?int $userId = null, string $reason = ''): array
{
    if (zone_restricted() || !can('zones', 'manage')) {
        throw new CrudException('Only the Head Office can move records to another zone.');
    }
    if (!array_key_exists($table, ZONE_ROOTS) || ($zoneId !== null && !isset(zones_all()[$zoneId]))) {
        throw new CrudException('Select a zone.');
    }
    if ($userId && ($e = zone_assignee_error($userId, $zoneId, $table === 'admissions' ? 'admissions' : 'enquiries'))) {
        throw new CrudException($e);
    }
    if ($userId && $zoneId === null && zone_login($userId)['level'] !== 'all') {
        throw new CrudException('Records of the Head Office list can only be given to Head Office staff.');
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $notify = [];
    $move = function () use ($table, $ids, $zoneId, $userId, $reason, &$notify): array {
        $moved = $linked = 0;
        foreach ($ids as $id) {
            $main = db_row('SELECT * FROM ' . $table . ' WHERE id = ?', [$id]);
            if (!$main) {
                continue;
            }
            $sameZone = (int) $main['zone_id'] === (int) $zoneId;
            $person = $userId;
            // a website message has no person itself, but its enquiry moves along
            if (!$person && $zoneId !== null && (ZONE_ROOTS[$table] !== null || !empty($main['enquiry_id']))) {
                $current = (int) (ZONE_ROOTS[$table] !== null ? $main[ZONE_ROOTS[$table]] : db_value('SELECT assigned_to FROM enquiries WHERE id = ?', [(int) $main['enquiry_id']]));
                $person = $current && zone_covers($current, $zoneId) ? $current : zone_next_counsellor($zoneId);
            }
            if ($sameZone && ZONE_ROOTS[$table] !== null && (int) $main[ZONE_ROOTS[$table]] === (int) $person) {
                continue;
            }
            $linked += zone_move_person($table, $id, $zoneId, $person, $reason);
            $moved++;
            if ($person) {
                $notify[$person][] = $id;
            }
        }
        return ['moved' => $moved, 'linked' => $linked];
    };
    $res = zone_unscoped(fn () => db_transaction($move));
    $url = ['enquiries' => 'admin/enquiries', 'admissions' => 'admin/admissions', 'students' => 'admin/students'][$table] ?? null;
    foreach ($notify as $uid => $list) {
        if ($uid !== (int) user_id()) {
            notify($uid, 'enquiry', sprintf('%d %s moved to you', count($list), zone_record_label($table, count($list))), zone_name($zoneId) . ($reason !== '' ? ': ' . $reason : ''), $url, 'map');
        }
    }
    if ($res['moved']) {
        log_activity('update', $table, implode(',', array_slice($ids, 0, 20)), sprintf('Moved %d %s to %s%s', $res['moved'], zone_record_label($table, $res['moved']), zone_name($zoneId), $reason !== '' ? ': ' . $reason : ''));
    }
    $names = array_keys($notify);
    return $res + ['person' => count($names) === 1 ? (string) db_value('SELECT name FROM users WHERE id = ?', [$names[0]]) : null];
}

/** Zone changes of a record, newest first. */
function zone_history(string $table, int $id): array
{
    $rows = db_all('SELECT h.*, uf.name AS from_user, ut.name AS to_user, uc.name AS by_name FROM zone_transfers h LEFT JOIN users uf ON uf.id = h.from_user_id LEFT JOIN users ut ON ut.id = h.to_user_id
        LEFT JOIN users uc ON uc.id = h.created_by WHERE h.record_type = ? AND h.record_id = ? ORDER BY h.id DESC LIMIT 50', [$table, $id]);
    return array_map(fn ($h) => ['id' => (int) $h['id'], 'from' => zone_name($h['from_zone_id'] ? (int) $h['from_zone_id'] : null), 'to' => zone_name($h['to_zone_id'] ? (int) $h['to_zone_id'] : null),
        'from_user' => $h['from_user'], 'to_user' => $h['to_user'], 'reason' => $h['reason'], 'by' => $h['by_name'] ?? 'Automatic', 'at' => $h['created_at']], $rows);
}

/* ------------------------------------------------------------------ zone column and filter of a CRUD list */

/** Columns for 'select' of a module that has the join of zone_crud_join(). */
function zone_crud_select(): string
{
    return "COALESCE(z.name, 'Head Office') AS zone_name, z.color AS zone_color";
}

function zone_crud_join(string $alias = 't'): string
{
    return "LEFT JOIN zones z ON z.id = $alias.zone_id";
}

/** The column "Zone"; people who work in one zone do not need it, they can switch it on. */
function zone_crud_column(): array
{
    return ['key' => 'zone_name', 'label' => 'Zone', 'sortable' => 'COALESCE(z.sort_order, 99)', 'hidden' => zone_restricted() && count(zone_login((int) user_id())['zones']) < 2];
}

/** The filter "Zone" (key zone_id; "none" = Head Office list) as a list for 'filters' => [...zone_crud_filters(), ...]; empty for a login with one zone. */
function zone_crud_filters(string $alias = 't'): array
{
    $mine = zone_restricted() ? zone_login((int) user_id())['zones'] : null;
    $options = $sql = [];
    foreach (zones_all() as $id => $z) {
        if ($mine === null ? $z['status'] === 'active' : in_array($id, $mine, true)) {
            $options[$id] = $z['name'];
            $sql[$id] = $alias . '.zone_id = ' . (int) $id;
        }
    }
    if (count($options) < 2) {
        return [];
    }
    if ($mine === null) {
        $options['none'] = 'Head Office list';
        $sql['none'] = $alias . '.zone_id IS NULL';
    }
    return [['key' => 'zone_id', 'label' => 'Zone', 'options' => $options, 'sql_map' => $sql]];
}

/* ------------------------------------------------------------------ nobody has called yet */

/**
 * Leads that are still "new" without any follow-up zone_first_call_hours after they were given to a counsellor (or came
 * in, when they have none): tells the zonal heads of the zone once per lead, Head Office when the zone has no head.
 * Runs at most every 10 minutes from GET /notifications and from the newsletter cron. Returns the number of leads.
 */
function zone_escalate_due(bool $force = false): int
{
    $hours = (int) setting('zone_first_call_hours', '24');
    if ($hours <= 0 || !in_array('escalated_at', db_table_columns('enquiries'), true)) {
        return 0;
    }
    return zone_unscoped(function () use ($hours, $force): int {
        if (!$force) {
            // one request per 10 minutes wins this row
            $slot = (string) intdiv(time(), 600);
            db_exec("INSERT IGNORE INTO settings (`group`, `key`, `value`) VALUES ('zones', 'zone_escalation_slot', '')");
            if (!db_exec("UPDATE settings SET `value` = ? WHERE `key` = 'zone_escalation_slot' AND `value` <> ?", [$slot, $slot])) {
                return 0;
            }
        }
        $rows = db_all("SELECT e.id, e.name, e.zone_id, u.name AS person FROM enquiries e LEFT JOIN users u ON u.id = e.assigned_to
            WHERE e.status = 'new' AND e.escalated_at IS NULL AND e.zone_id IS NOT NULL AND COALESCE(e.assigned_at, e.created_at) < DATE_SUB(NOW(), INTERVAL $hours HOUR)
              AND e.created_at > DATE_SUB(NOW(), INTERVAL 30 DAY) AND NOT EXISTS (SELECT 1 FROM admission_followups f WHERE f.enquiry_id = e.id) ORDER BY e.id LIMIT 200");
        $byZone = [];
        foreach ($rows as $r) {
            $byZone[(int) $r['zone_id']][] = $r;
        }
        foreach ($byZone as $zone => $list) {
            $names = implode(', ', array_map(fn ($r) => $r['name'] . ($r['person'] ? ' (' . $r['person'] . ')' : ' (no counsellor)'), array_slice($list, 0, 5))) . (count($list) > 5 ? ' …' : '');
            $title = sprintf('%d %s in %s not called yet', count($list), count($list) === 1 ? 'lead' : 'leads', zone_name($zone));
            $heads = zone_people($zone, 'zone');
            notify($heads ?: 'perm:zones', 'enquiry', $title, "No call in $hours hours: $names", 'admin/enquiries?f.status=new', 'clock');
            db_exec('UPDATE enquiries SET escalated_at = NOW() WHERE id IN (' . implode(',', array_map(fn ($r) => (int) $r['id'], $list)) . ')');
        }
        return count($rows);
    });
}

/* ------------------------------------------------------------------ figures */

/**
 * Figures per zone between two dates (Y-m-d): leads, new, contacted, applications, confirmed, students, fees collected,
 * fees due. The zone filter applies, so a zonal head gets the own zones only. The last row (zone_id null) = Head Office list.
 */
function zone_performance(string $from, string $to): array
{
    $end = $to . ' 23:59:59';
    $by = function (string $sql, array $args): array {
        $out = [];
        foreach (db_all($sql, $args) as $r) {
            $out[(int) $r['zone_id']] = $r;
        }
        return $out;
    };
    $enq = $by("SELECT e.zone_id, COUNT(*) AS leads, SUM(e.status = 'new') AS fresh, SUM(e.status <> 'new') AS contacted, SUM(e.status = 'converted') AS converted, SUM(e.assigned_to IS NULL) AS unassigned
        FROM enquiries e WHERE e.created_at BETWEEN ? AND ? GROUP BY e.zone_id", [$from, $end]);
    $adm = $by("SELECT a.zone_id, COUNT(*) AS applications, SUM(a.stage = 'confirmed') AS confirmed FROM admissions a WHERE a.created_at BETWEEN ? AND ? GROUP BY a.zone_id", [$from, $end]);
    $stu = $by("SELECT s.zone_id, COUNT(*) AS students FROM students s WHERE s.status = 'active' GROUP BY s.zone_id", []);
    $paid = $by("SELECT COALESCE(s.zone_id, a.zone_id) AS zone_id, SUM(p.amount) AS collected FROM payments p LEFT JOIN students s ON s.id = p.student_id LEFT JOIN admissions a ON a.id = p.admission_id
        WHERE p.status = 'success' AND p.payment_date BETWEEN ? AND ? GROUP BY 1", [$from, $end]);
    $due = $by("SELECT s.zone_id, SUM(f.balance_amount) AS due FROM student_fees f JOIN students s ON s.id = f.student_id WHERE f.status NOT IN ('paid', 'cancelled', 'waived') GROUP BY s.zone_id", []);
    $scope = zone_active_scope();
    $zones = array_filter(zones_all(), fn ($z) => $scope === null ? $z['status'] === 'active' || isset($enq[$z['id']]) || isset($stu[$z['id']]) : in_array($z['id'], $scope['zones'], true));
    if ($scope === null) {
        $zones[0] = ['id' => 0, 'key' => 'head-office', 'name' => 'Head Office list', 'color' => '#64748B', 'hq_city' => null];
    }
    $out = [];
    foreach ($zones as $z) {
        $i = $z['id'];
        $leads = (int) ($enq[$i]['leads'] ?? 0);
        $out[] = ['zone_id' => $i ?: null, 'key' => $z['key'], 'name' => $z['name'], 'color' => $z['color'], 'leads' => $leads, 'new' => (int) ($enq[$i]['fresh'] ?? 0),
            'contacted' => (int) ($enq[$i]['contacted'] ?? 0), 'converted' => (int) ($enq[$i]['converted'] ?? 0), 'unassigned' => (int) ($enq[$i]['unassigned'] ?? 0),
            'applications' => (int) ($adm[$i]['applications'] ?? 0), 'confirmed' => (int) ($adm[$i]['confirmed'] ?? 0), 'students' => (int) ($stu[$i]['students'] ?? 0),
            'collected' => round((float) ($paid[$i]['collected'] ?? 0), 2), 'due' => round((float) ($due[$i]['due'] ?? 0), 2),
            'conversion' => $leads ? round(100 * (int) ($enq[$i]['converted'] ?? 0) / $leads, 1) : 0.0];
    }
    return $out;
}

/** People of a zone with their work between two dates: leads given, not called yet, follow-ups due, applications, confirmed. A counsellor gets only the own row. */
function zone_team(int $zoneId, string $from, string $to): array
{
    $people = db_all("SELECT u.id, u.name, u.designation, u.avatar, u.phone, u.email, u.status, u.last_login_at FROM users u JOIN user_zones uz ON uz.user_id = u.id WHERE uz.zone_id = ? ORDER BY u.name", [$zoneId]);
    $scope = zone_active_scope();
    if ($scope !== null && $scope['level'] === 'own') {
        $people = array_filter($people, fn ($p) => (int) $p['id'] === $scope['user']);
    }
    $end = $to . ' 23:59:59';
    $enq = db_all("SELECT e.assigned_to AS id, COUNT(*) AS leads, SUM(e.status = 'new') AS fresh, SUM(e.status = 'converted') AS converted,
            SUM(e.follow_up_date <= CURDATE() AND e.status NOT IN ('converted', 'closed', 'not_interested')) AS due
        FROM enquiries e WHERE e.zone_id = ? AND e.assigned_to IS NOT NULL AND e.created_at BETWEEN ? AND ? GROUP BY e.assigned_to", [$zoneId, $from, $end]);
    $adm = db_all("SELECT a.assigned_to AS id, COUNT(*) AS applications, SUM(a.stage = 'confirmed') AS confirmed FROM admissions a WHERE a.zone_id = ? AND a.assigned_to IS NOT NULL AND a.created_at BETWEEN ? AND ? GROUP BY a.assigned_to", [$zoneId, $from, $end]);
    $enq = array_column($enq, null, 'id');
    $adm = array_column($adm, null, 'id');
    return array_values(array_map(function ($p) use ($enq, $adm): array {
        $i = (int) $p['id'];
        $level = zone_login($i)['level'];
        return ['id' => $i, 'name' => $p['name'], 'designation' => $p['designation'], 'avatar' => $p['avatar'] ? upload_url($p['avatar']) : null, 'phone' => $p['phone'], 'email' => $p['email'],
            'status' => $p['status'], 'last_login_at' => $p['last_login_at'], 'level' => $level, 'role' => $level === 'own' ? 'Counsellor' : ($level === 'zone' ? 'Zonal Head' : 'Head Office'),
            'leads' => (int) ($enq[$i]['leads'] ?? 0), 'new' => (int) ($enq[$i]['fresh'] ?? 0), 'converted' => (int) ($enq[$i]['converted'] ?? 0), 'followups_due' => (int) ($enq[$i]['due'] ?? 0),
            'applications' => (int) ($adm[$i]['applications'] ?? 0), 'confirmed' => (int) ($adm[$i]['confirmed'] ?? 0)];
    }, $people));
}
