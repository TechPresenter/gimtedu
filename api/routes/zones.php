<?php
/**
 * Zones: overview, team figures, states and settings (Head Office), giving records to a person, moving them to another
 * zone and the history. Rules: app/zones.php (who sees what) + app/services/zones.php (routing, moving, figures).
 *
 *   GET  /zones                              zones with states, people, open leads + settings        zones.view
 *   GET  /zones/performance?from=&to=        one row per zone                                        zones.view
 *   GET  /zones/{id}/team?from=&to=          one row per person of the zone                          zones.view
 *   PUT  /zones/{id}                         {auto_assign, hq_city}                                  zones.manage
 *   POST /zones/states                       {state, zone_id|null}  (new records only)               zones.manage
 *   PUT  /zones/settings                     {auto_assign, first_call_hours}                         zones.manage
 *   GET  /zones/assignees?module=&zone_id=   people who can get a record (zone_id "" = no zone)      edit right of the module
 *   POST /zones/assign                       {table, ids[], user_id|null}                            edit right of the table
 *   POST /zones/transfer                     {table, ids[], zone_id|null, user_id|null, reason}      zones.manage (Head Office)
 *   GET  /zones/history?table=&id=           zone changes of one record                              view right of the table
 *   GET  /zones/transfers?page=&zone_id=     all zone changes                                        zones.manage (Head Office)
 */
require_once APP_ROOT . '/app/crud.php';
require_once APP_ROOT . '/app/services/zones.php';

/** Permission module of a table of ZONE_ROOTS. */
function zones_api_module(string $table): string
{
    $map = ['enquiries' => 'enquiries', 'admissions' => 'admissions', 'students' => 'students', 'contact_messages' => 'contact_messages', 'hostel_interests' => 'hostel', 'wa_contacts' => 'whatsapp_contacts'];
    return $map[$table] ?? api_error('Unknown record type.', 422, ['table' => 'Unknown record type.']);
}

/** [from, to] of the query string, default = the last 30 days. */
function zones_api_period(): array
{
    $ok = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d\d-\d\d$/', $v) && strtotime($v) ? $v : null;
    $to = $ok($_GET['to'] ?? null) ?? date('Y-m-d');
    $from = $ok($_GET['from'] ?? null) ?? date('Y-m-d', strtotime($to . ' -29 days'));
    return $from <= $to ? [$from, $to] : [$to, $from];
}

/** A whole number of the request body, or null for "" / null / "none". */
function zones_api_id(string $key): ?int
{
    $v = api_param($key);
    return is_scalar($v) && (int) $v > 0 ? (int) $v : null;
}

/** 403 for zone logins and for an unfinished Head Office role. */
function zones_api_head_office(): void
{
    api_require('zones', 'manage');
    if (zone_restricted()) {
        api_error('Only the Head Office can do this.', 403);
    }
}

route('GET', '/zones', function () {
    api_require('zones', 'view');
    $scope = zone_active_scope();
    $counts = array_column(db_all("SELECT COALESCE(e.zone_id, 0) AS zone_id, SUM(e.status NOT IN ('converted', 'closed', 'not_interested')) AS open_leads, SUM(e.status = 'new') AS fresh,
        SUM(e.assigned_to IS NULL AND e.status NOT IN ('converted', 'closed', 'not_interested')) AS unassigned FROM enquiries e GROUP BY COALESCE(e.zone_id, 0)"), null, 'zone_id');
    $students = db_pairs("SELECT s.zone_id, COUNT(*) FROM students s WHERE s.status = 'active' AND s.zone_id IS NOT NULL GROUP BY s.zone_id");
    $people = [];
    foreach (db_all("SELECT uz.zone_id, u.id, u.name, u.designation, u.phone FROM user_zones uz JOIN users u ON u.id = uz.user_id WHERE u.status = 'active' ORDER BY u.name") as $r) {
        $people[(int) $r['zone_id']][zone_login((int) $r['id'])['level']][] = ['id' => (int) $r['id'], 'name' => $r['name'], 'designation' => $r['designation'], 'phone' => $r['phone']];
    }
    $states = [];
    foreach (db_all('SELECT state, zone_id, office_city FROM zone_states ORDER BY state') as $r) {
        $states[(int) $r['zone_id']][] = ['state' => $r['state'], 'office_city' => $r['office_city']];
    }
    $full = [];
    foreach (db_all('SELECT * FROM zones ORDER BY sort_order, id') as $z) {
        $id = (int) $z['id'];
        if ($scope !== null && !in_array($id, $scope['zones'], true)) {
            continue;
        }
        $full[] = ['id' => $id, 'key' => $z['zone_key'], 'name' => $z['name'], 'hq_city' => $z['hq_city'], 'color' => $z['color'], 'auto_assign' => (bool) $z['auto_assign'], 'status' => $z['status'],
            'states' => $states[$id] ?? [], 'heads' => $people[$id]['zone'] ?? [], 'counsellors' => $people[$id]['own'] ?? [],
            'open_leads' => (int) ($counts[$id]['open_leads'] ?? 0), 'new_leads' => (int) ($counts[$id]['fresh'] ?? 0), 'unassigned' => (int) ($counts[$id]['unassigned'] ?? 0), 'students' => (int) ($students[$id] ?? 0)];
    }
    api_ok(['zones' => $full,
        'head_office' => $scope === null ? ['states' => $states[0] ?? [], 'open_leads' => (int) ($counts[0]['open_leads'] ?? 0), 'new_leads' => (int) ($counts[0]['fresh'] ?? 0)] : null,
        'settings' => ['auto_assign' => setting('zone_auto_assign', '1') === '1', 'first_call_hours' => (int) setting('zone_first_call_hours', '24')],
        'can_manage' => !zone_restricted() && can('zones', 'manage')]);
});

route('GET', '/zones/performance', function () {
    api_require('zones', 'view');
    [$from, $to] = zones_api_period();
    api_ok(['from' => $from, 'to' => $to, 'rows' => zone_performance($from, $to)]);
});

route('GET', '/zones/{id:\d+}/team', function ($p) {
    api_require('zones', 'view');
    $id = (int) $p['id'];
    $scope = zone_active_scope();
    if (!isset(zones_all()[$id]) || ($scope !== null && !in_array($id, $scope['zones'], true))) {
        api_error('Zone not found.', 404);
    }
    [$from, $to] = zones_api_period();
    api_ok(['from' => $from, 'to' => $to, 'zone' => zones_all()[$id], 'rows' => zone_team($id, $from, $to)]);
});

route('PUT', '/zones/settings', function () {
    zones_api_head_office();
    $in = api_validate(['first_call_hours' => 'required|integer|min:0|max:240']);
    $auto = filter_var(api_param('auto_assign', true), FILTER_VALIDATE_BOOLEAN);
    save_setting('zone_auto_assign', $auto ? '1' : '0', 'zones');
    save_setting('zone_first_call_hours', (string) (int) $in['first_call_hours'], 'zones');
    log_activity('update', 'zones', null, sprintf('Zone settings: new leads are given to counsellors %s, call alert after %d hours', $auto ? 'automatically' : 'by hand', (int) $in['first_call_hours']));
    api_ok(['auto_assign' => $auto, 'first_call_hours' => (int) $in['first_call_hours']], 'Zone settings saved.');
});

route('PUT', '/zones/{id:\d+}', function ($p) {
    zones_api_head_office();
    $z = db_row('SELECT * FROM zones WHERE id = ?', [(int) $p['id']]) ?: api_error('Zone not found.', 404);
    $in = api_validate(['hq_city' => 'nullable|max:80']);
    $set = [];
    if (api_param('auto_assign') !== null) {
        $set['auto_assign'] = filter_var(api_param('auto_assign'), FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
    }
    if (array_key_exists('hq_city', api_input())) {
        $set['hq_city'] = trim(api_str($in['hq_city'] ?? '')) ?: null;
    }
    if ($set) {
        db_update('zones', $set, 'id = ?', [(int) $z['id']]);
        zones_cache_clear();
        log_activity('update', 'zones', (int) $z['id'], 'Changed ' . $z['name'] . (isset($set['auto_assign']) ? ': new leads are given ' . ($set['auto_assign'] ? 'automatically' : 'by hand') : ''));
    }
    api_ok(null, $z['name'] . ' saved.');
});

route('POST', '/zones/states', function () {
    zones_api_head_office();
    $state = trim(api_str(api_param('state')));
    $row = db_row('SELECT * FROM zone_states WHERE state = ?', [$state]) ?: api_error('Select a state.', 422, ['state' => 'Select a state.']);
    $zone = zones_api_id('zone_id');
    if ($zone !== null && !isset(zones_all()[$zone])) {
        api_error('Select a zone.', 422, ['zone_id' => 'Select a zone.']);
    }
    if ((int) $row['zone_id'] !== (int) $zone) {
        db_update('zone_states', ['zone_id' => $zone], 'id = ?', [(int) $row['id']]);
        zones_cache_clear();
        log_activity('update', 'zones', $zone, sprintf('%s moved from %s to %s (new records only)', $row['state'], zone_name($row['zone_id'] ? (int) $row['zone_id'] : null), zone_name($zone)));
    }
    api_ok(null, $row['state'] . ' now belongs to ' . ($zone ? 'the ' : '') . zone_name($zone) . '. Records that already exist stay where they are.');
});

route('GET', '/zones/assignees', function () {
    $module = api_query('module', 'enquiries') === 'admissions' ? 'admissions' : 'enquiries';
    if (!can($module, 'edit') && !can($module, 'create')) {
        api_require($module, 'edit');
    }
    $zone = (int) api_query('zone_id', 0) ?: null;
    $rows = zone_assignees($zone, $module);
    if (zone_restricted()) {
        $mine = zone_login((int) user_id());
        $rows = array_filter($rows, fn ($p) => $p['id'] === $mine['user'] || ($mine['level'] === 'zone' && $p['level'] !== 'all' && array_intersect($p['zones'], $mine['zones'])));
    }
    $out = [];
    foreach ($rows as $p) {
        $out[] = ['id' => $p['id'], 'name' => $p['name'], 'designation' => $p['designation'], 'avatar' => $p['avatar'] ? upload_url($p['avatar']) : null, 'level' => $p['level'], 'zones' => $p['zones'], 'zone_names' => $p['zone_names']];
    }
    api_ok($out);
});

route('POST', '/zones/assign', function () {
    $table = api_str(api_param('table'));
    api_require(zones_api_module($table), 'edit');
    $user = zones_api_id('user_id');
    $ids = is_array(api_param('ids')) ? array_slice(api_param('ids'), 0, 500) : [];
    try {
        $done = zone_assign($table, $ids, $user);
    } catch (CrudException $e) {
        api_error($e->getMessage(), 422, ['user_id' => $e->getMessage()]);
    }
    $n = count($done);
    $name = $user ? (string) db_value('SELECT name FROM users WHERE id = ?', [$user]) : '';
    if ($n) {
        log_activity('update', $table, implode(',', array_slice($done, 0, 20)), $user ? sprintf('Gave %d %s to %s', $n, zone_record_label($table, $n), $name) : sprintf('Took back %d %s', $n, zone_record_label($table, $n)));
        if ($user && $user !== (int) user_id()) {
            notify($user, 'enquiry', sprintf('%d %s given to you', $n, zone_record_label($table, $n)), 'By ' . (current_user()['name'] ?? 'the office'), ['admissions' => 'admin/admissions'][$table] ?? 'admin/enquiries', 'user-check');
        }
    }
    api_ok(['changed' => $n], $n ? ($user ? sprintf('%d %s given to %s.', $n, zone_record_label($table, $n), $name) : sprintf('%d %s taken back.', $n, zone_record_label($table, $n))) : 'Nothing to change.');
});

route('POST', '/zones/transfer', function () {
    zones_api_head_office();
    $table = api_str(api_param('table'));
    zones_api_module($table);
    $ids = is_array(api_param('ids')) ? array_slice(api_param('ids'), 0, 500) : [];
    if (!$ids) {
        api_error('Select at least one record.', 422, ['ids' => 'Select at least one record.']);
    }
    try {
        $res = zone_transfer($table, $ids, zones_api_id('zone_id'), zones_api_id('user_id'), trim(api_str(api_param('reason'))));
    } catch (CrudException $e) {
        api_error($e->getMessage(), 422, ['zone_id' => $e->getMessage()]);
    }
    $to = zone_name(zones_api_id('zone_id'));
    api_ok($res, $res['moved'] ? sprintf('%d %s moved to %s%s.', $res['moved'], zone_record_label($table, $res['moved']), $to, $res['person'] ? ' and given to ' . $res['person'] : '') : 'Nothing to change: already there.');
});

route('GET', '/zones/history', function () {
    $table = api_str(api_query('table', ''));
    api_require(zones_api_module($table), 'view');
    $id = (int) api_query('id', 0);
    if (!zone_can_see($table, $id)) {
        api_error('Record not found.', 404);
    }
    api_ok(zone_history($table, $id));
});

route('GET', '/zones/transfers', function () {
    zones_api_head_office();
    $zone = (int) api_query('zone_id', 0);
    $where = $zone ? 'WHERE (h.from_zone_id = ? OR h.to_zone_id = ?)' : '';
    $args = $zone ? [$zone, $zone] : [];
    $per = 25;
    $page = max(1, (int) api_query('page', 1));
    $total = (int) db_value("SELECT COUNT(*) FROM zone_transfers h $where", $args);
    $wa = db_table_exists('wa_contacts');
    $rows = db_all("SELECT h.*, uf.name AS from_user, ut.name AS to_user, uc.name AS by_name, COALESCE(e.name, TRIM(CONCAT(a.first_name, ' ', COALESCE(a.last_name, ''))), TRIM(CONCAT(s.first_name, ' ', COALESCE(s.last_name, ''))), m.name, i.name" . ($wa ? ', w.name, w.phone' : '') . ") AS record_name
        FROM zone_transfers h LEFT JOIN users uf ON uf.id = h.from_user_id LEFT JOIN users ut ON ut.id = h.to_user_id LEFT JOIN users uc ON uc.id = h.created_by
        LEFT JOIN enquiries e ON h.record_type = 'enquiries' AND e.id = h.record_id LEFT JOIN admissions a ON h.record_type = 'admissions' AND a.id = h.record_id
        LEFT JOIN students s ON h.record_type = 'students' AND s.id = h.record_id LEFT JOIN contact_messages m ON h.record_type = 'contact_messages' AND m.id = h.record_id
        LEFT JOIN hostel_interests i ON h.record_type = 'hostel_interests' AND i.id = h.record_id" . ($wa ? " LEFT JOIN wa_contacts w ON h.record_type = 'wa_contacts' AND w.id = h.record_id" : '') . " $where ORDER BY h.id DESC LIMIT " . $per . ' OFFSET ' . (($page - 1) * $per), $args);
    api_ok(['rows' => array_map(fn ($h) => ['id' => (int) $h['id'], 'table' => $h['record_type'], 'record_id' => (int) $h['record_id'], 'type' => ucfirst(zone_record_label($h['record_type'])), 'name' => $h['record_name'],
        'from' => zone_name($h['from_zone_id'] ? (int) $h['from_zone_id'] : null), 'to' => zone_name($h['to_zone_id'] ? (int) $h['to_zone_id'] : null), 'from_user' => $h['from_user'], 'to_user' => $h['to_user'],
        'reason' => $h['reason'], 'by' => $h['by_name'] ?? 'Automatic', 'at' => $h['created_at']], $rows), 'total' => $total, 'page' => $page, 'per_page' => $per, 'pages' => max(1, (int) ceil($total / $per))]);
});
