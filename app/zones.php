<?php
/**
 * Zone-wise access: WHOSE records a staff login works with (roles say WHAT it may do).
 *
 * Levels of a login (users.zone_access, never wider than the roles.zone_level of any of its roles):
 *   all   Head Office: every record of every zone, plus records without a zone
 *   zone  every record of the zones in user_zones (Zonal Head)
 *   own   only records given to this person, inside the zones in user_zones (Counsellor)
 * A login with level zone / own and no zone in user_zones sees nothing.
 *
 * ONE place enforces it: db_query() (app/db.php) passes every statement of a signed-in staff request through
 * zone_scope_sql(), which limits each table of zone_table_rule() to the rows this login may see. Lists, single records,
 * searches, reports, exports, print views, files, updates and deletes are therefore covered without a filter in each of
 * them; a record of another zone behaves as if it did not exist (404). Website, portals, cron, webhooks, the WhatsApp
 * worker and CLI have no staff session and are not limited.
 *   - Code that must look at the whole institute (duplicate checks, next numbers, capacity) wraps the query in
 *     zone_unscoped(fn () => ...) and must not show what it found to the user.
 *   - A new table that holds personal data of leads, applicants or students needs a line in zone_table_rule().
 *   - Raw PDO (db()->query ...) bypasses the rule: do not use it for these tables.
 * Head Office can look at one zone at a time (session zone_view): the same filter, for GET requests only.
 *
 * zone_module_limits(): what a zone login may do at most, whatever its role says (fees: view only; no users, settings,
 * backup ...). Lead routing, transfers and the team figures are in app/services/zones.php.
 */

const ZONE_LEVELS = ['all' => 'Head Office (all zones)', 'zone' => 'Whole zone', 'own' => 'Only own leads'];

/** Tables that carry their own zone_id => column of the person the record is given to (null = none). */
const ZONE_ROOTS = ['enquiries' => 'assigned_to', 'admissions' => 'assigned_to', 'students' => 'counsellor_id', 'contact_messages' => null,
    'hostel_interests' => null, 'wa_contacts' => 'counsellor_id'];

/* ------------------------------------------------------------------ scope of a login */

/** Run $fn without the zone filter (see the file comment). */
function zone_unscoped(callable $fn)
{
    $GLOBALS['__zone_bypass'] = ($GLOBALS['__zone_bypass'] ?? 0) + 1;
    try {
        return $fn();
    } finally {
        $GLOBALS['__zone_bypass']--;
    }
}

/** Level and zones of a staff login: ['level' => all|zone|own, 'zones' => [ids], 'user' => id]. */
function zone_login(int $userId): array
{
    if (!isset($GLOBALS['__zone_logins'][$userId])) {
        $GLOBALS['__zone_logins'][$userId] = zone_unscoped(function () use ($userId): array {
            $all = ['level' => 'all', 'zones' => [], 'user' => $userId];
            try {
                $level = (string) db_value('SELECT zone_access FROM users WHERE id = ?', [$userId]) ?: 'all';
                $roles = db_all('SELECT r.is_super, r.zone_level FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ?', [$userId]);
            } catch (PDOException $e) {
                if (in_array((string) $e->getCode(), ['42S02', '42S22'], true)) {
                    return $all; // 59_zones.sql has not run on this database yet
                }
                throw $e;
            }
            if (in_array(1, array_map('intval', array_column($roles, 'is_super')), true)) {
                return $all;
            }
            $narrow = ['all' => 0, 'zone' => 1, 'own' => 2];
            foreach ($roles as $r) {
                if (($narrow[$r['zone_level'] ?? ''] ?? 0) > ($narrow[$level] ?? 2)) {
                    $level = (string) $r['zone_level'];
                }
            }
            if ($level === 'all') {
                return $all;
            }
            return ['level' => $level === 'zone' ? 'zone' : 'own', 'user' => $userId,
                'zones' => array_map('intval', db_column('SELECT zone_id FROM user_zones WHERE user_id = ? ORDER BY zone_id', [$userId]))];
        });
    }
    return $GLOBALS['__zone_logins'][$userId];
}

/** Forget cached logins after their zones, level or roles were changed in this request. */
function zone_login_reset(): void
{
    $GLOBALS['__zone_logins'] = [];
}

/** True when the signed-in user is limited to zones (level zone or own). */
function zone_restricted(): bool
{
    $id = function_exists('user_id') ? user_id() : null;
    return $id !== null && zone_login($id)['level'] !== 'all';
}

/** Switched on by the sign-in check of the admin panel (session_is_valid()); never on for website, portals, cron or CLI. */
function zone_guard_on(): void
{
    $GLOBALS['__zone_on'] = true;
}

/** Portal requests have their own "only own records" rules. */
function zone_guard_off(): void
{
    $GLOBALS['__zone_on'] = false;
}

/** The filter that applies to the running statement, or null for none. 'view' = Head Office looking at one zone. */
function zone_active_scope(): ?array
{
    if (empty($GLOBALS['__zone_on']) || ($GLOBALS['__zone_bypass'] ?? 0) > 0 || (function_exists('wa_in_worker') && wa_in_worker())) {
        return null;
    }
    $id = function_exists('user_id') ? user_id() : null;
    if (!$id) {
        return null;
    }
    $login = zone_login($id);
    $view = (int) ($_SESSION['zone_view'] ?? 0);
    $reading = in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true);
    if ($login['level'] === 'all') {
        return $view && $reading ? ['level' => 'zone', 'zones' => [$view], 'user' => $id, 'view' => true] : null;
    }
    if ($view && $reading && in_array($view, $login['zones'], true)) {
        $login['zones'] = [$view];
    }
    return $login + ['view' => false];
}

/* ------------------------------------------------------------------ rules per table */

/** Tables without an own zone: table => list of [column, parent table]; a row is visible when one of its parents is. */
function zone_child_tables(): array
{
    static $via = null;
    return $via ??= array_fill_keys(['student_parents', 'student_documents', 'student_academic', 'student_accounts', 'student_login_logs', 'student_fees', 'fee_concessions',
            'refunds', 'gateway_orders', 'attendance_summaries', 'exam_attendance', 'exam_marks', 'exam_students', 'results', 'marksheets', 'certificates',
            'hostel_allocations', 'hostel_complaints', 'hostel_leaves', 'hostel_roll_calls', 'hostel_visitors', 'library_members', 'placement_applications',
            'placement_offers', 'placement_training_participants', 'transport_allocations', 'transport_complaints', 'feedback', 'alumni'], [['student_id', 'students']])
        + array_fill_keys(['wa_conversations', 'wa_messages', 'wa_notes', 'wa_followups', 'wa_bot_sessions', 'wa_bot_turns', 'wa_campaign_recipients',
            'wa_contact_stage_history', 'wa_contact_tags', 'wa_event_logs', 'wa_workflow_runs', 'wa_agent_activity'], [['contact_id', 'wa_contacts']])
        + array_fill_keys(['admission_documents', 'admission_stage_history'], [['admission_id', 'admissions']])
        + array_fill_keys(['fee_installments', 'student_fee_items'], [['student_fee_id', 'student_fees']])
        + array_fill_keys(['payment_allocations', 'payment_receipts'], [['payment_id', 'payments']])
        + array_fill_keys(['library_fines', 'library_transactions'], [['member_id', 'library_members']])
        + array_fill_keys(['alumni_donations', 'alumni_event_registrations', 'alumni_success_stories'], [['alumni_id', 'alumni']])
        + ['payments' => [['student_id', 'students'], ['admission_id', 'admissions']], 'admission_followups' => [['admission_id', 'admissions'], ['enquiry_id', 'enquiries']],
            'alumni_mentorships' => [['student_id', 'students'], ['alumni_id', 'alumni']], 'placement_interviews' => [['application_id', 'placement_applications']],
            'certificate_verifications' => [['certificate_id', 'certificates']], 'chatbot_conversations' => [['enquiry_id', 'enquiries']],
            'chatbot_messages' => [['conversation_id', 'chatbot_conversations']]];
}

/**
 * SQL condition for the rows of $table (called $a in the statement) that $scope may see; null = table is not limited.
 * Only integers from the database are placed in the SQL.
 */
function zone_table_rule(string $table, string $a, array $scope): ?string
{
    $zones = $scope['zones'] ? implode(',', array_map('intval', $scope['zones'])) : '';
    $user = (int) $scope['user'];
    if (array_key_exists($table, ZONE_ROOTS)) {
        if ($zones === '') {
            return '0 = 1';
        }
        $in = "$a.zone_id IN ($zones)";
        if ($scope['level'] === 'zone') {
            return $in;
        }
        $person = ZONE_ROOTS[$table];
        if ($table === 'wa_contacts') {
            return "($in AND ($a.counsellor_id = $user OR $a.id IN (SELECT zwq.contact_id FROM (SELECT DISTINCT zwc.contact_id FROM wa_conversations zwc WHERE zwc.assigned_to = $user) zwq)))"; // derived: MySQL does not let an UPDATE read its own table
        }
        if ($table === 'contact_messages') {
            return "$a.enquiry_id IN (SELECT ze.id FROM enquiries ze WHERE " . zone_table_rule('enquiries', 'ze', $scope) . ')';
        }
        return $person === null ? '0 = 1' : "($a.$person = $user AND $in)";
    }
    $parents = zone_child_tables()[$table] ?? null;
    if ($parents !== null) {
        $or = [];
        foreach ($parents as $i => [$col, $parent]) {
            $p = 'z' . $i . '_' . $parent;
            $or[] = "$a.$col IN (SELECT $p.id FROM $parent $p WHERE " . zone_table_rule($parent, $p, $scope) . ')';
        }
        return count($or) > 1 ? '(' . implode(' OR ', $or) . ')' : $or[0];
    }
    if ($table === 'attendance_records' || $table === 'attendance_punches') {
        return "($a.person_type = 'student' AND $a.person_id IN (SELECT zst.id FROM students zst WHERE " . zone_table_rule('students', 'zst', $scope) . '))';
    }
    if ($table === 'staff') {
        return $scope['level'] === 'own' ? "$a.user_id = $user" : ($zones === '' ? '0 = 1' : "$a.zone_id IN ($zones)");
    }
    // institute-wide registers: Head Office only (a Head Office login that looks at one zone still sees them)
    if (in_array($table, ['expenses', 'event_registrations', 'newsletter_subscribers'], true)) {
        return !empty($scope['view']) ? null : '0 = 1';
    }
    return null;
}

/* ------------------------------------------------------------------ SQL rewriting */

/**
 * Limits a statement to the rows of $scope (default: the active one):
 *   FROM / JOIN students s           ->  (SELECT * FROM students WHERE <rule>) s
 *   UPDATE / DELETE / ... FOR UPDATE ->  ... WHERE <rule> AND (<old condition>)
 * String literals, comments and other tables are left alone; placeholders keep their order.
 */
function zone_scope_sql(string $sql, ?array $scope = null): string
{
    $scope ??= zone_active_scope();
    if ($scope === null) {
        return $sql;
    }
    static $cache = [];
    $key = $sql . "\0" . $scope['level'] . implode(',', $scope['zones']) . '|' . $scope['user'] . (!empty($scope['view']) ? 'v' : '');
    return $cache[$key] ??= zone_rewrite($sql, $scope);
}

/** @internal see zone_scope_sql(); tests: tools/zone-tests.php */
function zone_rewrite(string $sql, array $scope): string
{
    preg_match_all('~\'(?:[^\'\\\\]|\\\\.|\'\')*\'|"(?:[^"\\\\]|\\\\.|"")*"|`[^`]+`|--[ \t][^\n]*|\#[^\n]*|/\*.*?\*/|[:@]+[A-Za-z_][A-Za-z0-9_$]*|[A-Za-z_][A-Za-z0-9_$]*|\d+(?:\.\d+)?|\S~s', $sql, $m, PREG_OFFSET_CAPTURE);
    $t = [];
    foreach ($m[0] as [$text, $pos]) {
        if (!preg_match('~^(?:--|\#|/\*)~', $text)) { // comments are not tokens
            $t[] = ['s' => $text, 'u' => strtoupper($text), 'p' => $pos, 'e' => $pos + strlen($text)];
        }
    }
    $n = count($t);
    $start = 0;
    while ($start < $n && $t[$start]['s'] === '(') {
        $start++;
    }
    $verb = $t[$start]['u'] ?? '';
    if (!in_array($verb, ['SELECT', 'WITH', 'INSERT', 'REPLACE', 'UPDATE', 'DELETE'], true)) {
        return $sql;
    }
    $d = 0;
    foreach ($t as $i => $tok) { // depth of every token; a name after a dot is a column, never a keyword
        if ($tok['s'] === ')') {
            $d--;
        }
        $t[$i]['d'] = $d;
        if ($tok['s'] === '(') {
            $d++;
        }
        if ($i > 0 && $t[$i - 1]['s'] === '.') {
            $t[$i]['u'] = '.' . $tok['u'];
        }
    }
    $isName = fn (int $i): bool => isset($t[$i]) && preg_match('/^(?:`[^`]+`|[A-Za-z_][A-Za-z0-9_$]*)$/', $t[$i]['s']) === 1;
    $notAlias = ['WHERE', 'JOIN', 'LEFT', 'RIGHT', 'INNER', 'OUTER', 'CROSS', 'NATURAL', 'STRAIGHT_JOIN', 'ON', 'USING', 'GROUP', 'ORDER', 'HAVING', 'LIMIT', 'UNION', 'SET', 'FOR',
        'FORCE', 'USE', 'IGNORE', 'LOCK', 'PROCEDURE', 'INTO', 'WINDOW', 'PARTITION', 'VALUES', 'VALUE', 'SELECT', 'EXCEPT', 'INTERSECT', 'RETURNING', 'OFFSET'];
    // table reference that starts at token $i: [name, alias or null, end offset, SQL of the index hints]
    $ref = function (int $i) use ($t, $isName, $notAlias, $n, $sql): array {
        $end = $t[$i]['e'];
        $alias = null;
        $j = $i + 1;
        if (($t[$j]['u'] ?? '') === 'AS') {
            $j++;
        }
        if ($isName($j) && !in_array($t[$j]['u'], $notAlias, true)) {
            $alias = $t[$j]['s'];
            $end = $t[$j]['e'];
            $j++;
        } else {
            $j = $i + 1;
        }
        $hints = '';
        while (isset($t[$j], $t[$j + 1]) && in_array($t[$j]['u'], ['FORCE', 'USE', 'IGNORE'], true) && in_array($t[$j + 1]['u'], ['INDEX', 'KEY'], true)) {
            $k = $j + 2;
            while ($k < $n - 1 && $t[$k]['s'] !== ')') {
                $k++;
            }
            $hints .= ' ' . substr($sql, $t[$j]['p'], $t[$k]['e'] - $t[$j]['p']);
            $end = $t[$k]['e'];
            $j = $k + 1;
        }
        return [trim($t[$i]['s'], '`'), $alias, $end, $hints];
    };
    $edits = []; // [from, to, text]
    $skip = [];  // token indexes of tables that a WHERE condition handles
    $depth0 = $t[$start]['d'];
    $lockAt = fn (int $i): bool => ($t[$i]['u'] === 'FOR' && ($t[$i + 1]['u'] ?? '') === 'UPDATE') || ($t[$i]['u'] === 'LOCK' && ($t[$i + 1]['u'] ?? '') === 'IN');

    // statements that change or lock rows: a condition on the first table, because a derived table cannot be changed
    $locks = false;
    for ($i = $start; $verb === 'SELECT' && $i < $n; $i++) {
        $locks = $locks || ($t[$i]['d'] === $depth0 && $lockAt($i));
    }
    if ($verb === 'UPDATE' || $verb === 'DELETE' || $locks) {
        $target = null;
        for ($i = $start + 1; $i < $n && $target === null; $i++) {
            if ($verb === 'UPDATE' && !in_array($t[$i]['u'], ['LOW_PRIORITY', 'IGNORE'], true)) {
                $target = $i;
            } elseif ($verb !== 'UPDATE' && $t[$i]['d'] === $depth0 && $t[$i]['u'] === 'FROM') {
                $target = $i + 1;
            }
        }
        if ($target !== null && $isName($target) && ($t[$target + 1]['s'] ?? '') !== '.') {
            [$name, $alias] = $ref($target);
            $rule = zone_table_rule(strtolower($name), $alias ?? '`' . $name . '`', $scope);
            $where = $stop = null;
            for ($i = $target; $i < $n; $i++) {
                if ($t[$i]['d'] !== $depth0) {
                    continue;
                }
                if ($rule !== null || $i === $target) {
                    $skip[$i] = true; // tables joined to a limited target stay as they are
                }
                if ($where === null && $t[$i]['u'] === 'WHERE') {
                    $where = $i;
                } elseif ($stop === null && (in_array($t[$i]['u'], ['ORDER', 'GROUP', 'HAVING', 'LIMIT', 'RETURNING', ';'], true) || $lockAt($i))) {
                    $stop = $i;
                }
            }
            if ($rule !== null) {
                $end = $stop !== null ? $t[$stop]['p'] : strlen($sql);
                if ($where !== null) {
                    $edits[] = [$t[$where]['e'], $t[$where]['e'], ' ' . $rule . ' AND ('];
                    $edits[] = [$end, $end, ') '];
                } else {
                    $edits[] = [$end, $end, ' WHERE ' . $rule . ' '];
                }
            }
        }
    }

    // every other table reference
    $derive = function (int $i) use (&$edits, $t, $isName, $ref, $scope, $skip): void {
        while (($t[$i]['s'] ?? '') === '(' && ($t[$i + 1]['u'] ?? '') !== 'SELECT') {
            $i++; // FROM (a JOIN b ...)
        }
        if (!$isName($i) || isset($skip[$i])) {
            return;
        }
        if (($t[$i + 1]['s'] ?? '') === '.') { // database.table: not rewritten, so it must not be a limited table
            if (strtolower(trim($t[$i]['s'], '`')) !== 'information_schema' && zone_table_rule(strtolower(trim($t[$i + 2]['s'] ?? '', '`')), 't', $scope) !== null) {
                throw new RuntimeException('Zone rules: write the table without the name of the database.');
            }
            return;
        }
        [$name, $alias, $end, $hints] = $ref($i);
        $rule = zone_table_rule(strtolower($name), '`' . $name . '`', $scope);
        if ($rule !== null) {
            $edits[] = [$t[$i]['p'], $end, '(SELECT * FROM `' . $name . '`' . $hints . ' WHERE ' . $rule . ') ' . ($alias ?? '`' . $name . '`')];
        }
    };
    $opener = []; // depth => word in front of its "(" (EXTRACT(YEAR FROM x) is not a table reference)
    $inFrom = []; // depth => a comma starts the next table reference
    for ($i = $start; $i < $n; $i++) {
        $d = $t[$i]['d'];
        $u = $t[$i]['u'];
        if ($u === '(') {
            $before = $t[$i - 1]['u'] ?? '';
            $opener[$d + 1] = $before;
            // FROM (a, b): a bracket that starts a table reference holds a list of tables too
            $inFrom[$d + 1] = ($t[$i + 1]['u'] ?? '') !== 'SELECT'
                && (in_array($before, ['FROM', 'JOIN', 'STRAIGHT_JOIN'], true) || (in_array($before, [',', '('], true) && !empty($inFrom[$d])));
        } elseif ($u === 'FROM') {
            if (!in_array($opener[$d] ?? '', ['EXTRACT', 'TRIM', 'SUBSTRING', 'SUBSTR', 'MID', 'OVERLAY'], true)) {
                $inFrom[$d] = true;
                $derive($i + 1);
            }
        } elseif ($u === 'JOIN' || $u === 'STRAIGHT_JOIN' || ($u === ',' && !empty($inFrom[$d]))) {
            $derive($i + 1);
        } elseif (in_array($u, ['WHERE', 'GROUP', 'HAVING', 'ORDER', 'LIMIT', 'UNION', 'SELECT', 'SET', 'FOR', 'WINDOW', 'VALUES'], true)) {
            $inFrom[$d] = false;
            if ($u === 'SELECT') {
                $opener[$d] = '';
            }
        }
    }
    usort($edits, fn ($a, $b) => [$b[0], $b[1]] <=> [$a[0], $a[1]]);
    foreach ($edits as [$from, $to, $text]) {
        $sql = substr($sql, 0, $from) . $text . substr($sql, $to);
    }
    return $sql;
}

/* ------------------------------------------------------------------ single records */

/** May this login (default: the signed-in one) see the record? Head Office: always. */
function zone_can_see(string $table, int $id, ?int $userId = null): bool
{
    $userId ??= function_exists('user_id') ? user_id() : null;
    if (!$userId) {
        return true;
    }
    $login = zone_login($userId);
    if ($login['level'] === 'all') {
        return true;
    }
    $rule = zone_table_rule($table, 't', $login + ['view' => false]);
    return $rule === null || (bool) zone_unscoped(fn () => db_value('SELECT COUNT(*) FROM ' . db_quote_ident($table) . ' t WHERE t.id = ? AND ' . $rule, [$id]));
}

/** May this login still read an old log entry (activity_logs.module + record_id)? Not when the record is with another zone or person now. */
function zone_log_visible(?string $module, $recordId): bool
{
    $table = ['enquiries' => 'enquiries', 'admissions' => 'admissions', 'students' => 'students', 'contact_messages' => 'contact_messages', 'whatsapp_contacts' => 'wa_contacts'][(string) $module] ?? null;
    if ($table === null || (int) $recordId <= 0 || !zone_restricted()) {
        return true;
    }
    return zone_can_see($table, (int) $recordId) || !zone_unscoped(fn () => db_value('SELECT 1 FROM ' . $table . ' WHERE id = ?', [(int) $recordId]));
}

/**
 * Zone chosen by Head Office in the top bar, 0 = all zones. The choice limits reading (GET) by itself; a POST that picks its
 * own rows ("all overdue", "whole program") must add it, or it does more than the preview on the screen said.
 */
function zone_viewed(): int
{
    return !empty($GLOBALS['__zone_on']) && !zone_restricted() ? (int) ($_SESSION['zone_view'] ?? 0) : 0;
}

/** Is this zone one of the login's zones (Head Office: always)? */
function zone_covers(int $userId, ?int $zoneId): bool
{
    $login = zone_login($userId);
    return $login['level'] === 'all' || ($zoneId !== null && in_array($zoneId, $login['zones'], true));
}

/** " AND ..." for lists of staff names: a zone login sees only the colleagues of the own zones; Head Office everybody (''). */
function zone_colleagues_sql(string $column): string
{
    if (!zone_restricted()) {
        return '';
    }
    $login = zone_login((int) user_id());
    return " AND ($column = " . (int) user_id() . ($login['zones'] ? " OR $column IN (SELECT zc.user_id FROM user_zones zc WHERE zc.zone_id IN (" . implode(',', array_map('intval', $login['zones'])) . '))' : '') . ')';
}

/** Text for a person of another zone instead of the name and number of the record that was found. */
function zone_hidden_text(string $what = 'record'): string
{
    return "This person already has a $what with another zone or counsellor. Please contact the Head Office.";
}

/* ------------------------------------------------------------------ zones and states */

/** All zones: id => [id, key, name, color, hq_city, status, auto_assign]. Empty before 59_zones.sql has run. */
function zones_all(): array
{
    if (!isset($GLOBALS['__zones_all'])) {
        $GLOBALS['__zones_all'] = [];
        try {
            foreach (db_all('SELECT * FROM zones ORDER BY sort_order, id') as $z) {
                $GLOBALS['__zones_all'][(int) $z['id']] = ['id' => (int) $z['id'], 'key' => $z['zone_key'], 'name' => $z['name'], 'color' => $z['color'], 'hq_city' => $z['hq_city'],
                    'status' => $z['status'], 'auto_assign' => (int) $z['auto_assign']];
            }
        } catch (PDOException $e) {
            error_log('[GIMT] zones: ' . $e->getMessage());
        }
    }
    return $GLOBALS['__zones_all'];
}

function zone_name(?int $id): string
{
    return $id ? (zones_all()[$id]['name'] ?? 'Unknown zone') : 'Head Office';
}

/** Zone of an Indian state (any usual spelling); null = Head Office (unknown state, abroad). */
function zone_by_state(?string $state, ?string $country = null): ?int
{
    $country = trim((string) $country);
    if ($country !== '' && !in_array(strtolower($country), ['in', 'ind', 'india', 'bharat'], true)) {
        return null;
    }
    require_once APP_ROOT . '/app/services/phone.php';
    $name = address_state_normalize($state);
    if ($name === null) {
        return null;
    }
    if (!isset($GLOBALS['__zone_states'])) {
        try {
            $GLOBALS['__zone_states'] = db_pairs("SELECT zs.state, zs.zone_id FROM zone_states zs JOIN zones z ON z.id = zs.zone_id WHERE z.status = 'active'");
        } catch (PDOException $e) {
            return null;
        }
    }
    return isset($GLOBALS['__zone_states'][$name]) ? (int) $GLOBALS['__zone_states'][$name] : null;
}

/** Forget cached zones / states after they were changed in this request. */
function zones_cache_clear(): void
{
    unset($GLOBALS['__zones_all'], $GLOBALS['__zone_states']);
}

/* ------------------------------------------------------------------ new records */

/**
 * Called by db_insert() for the tables of ZONE_ROOTS: gives a new record its zone (from the state) and, when a zone login
 * adds it, keeps it in that login's zones (a lead whose home state belongs to another zone stays with the person who
 * entered it until Head Office moves it: zone_state_mismatch()) and gives it to the counsellor who added it.
 */
function zone_stamp(string $table, array $data): array
{
    $cols = db_table_columns($table);
    if (!in_array('zone_id', $cols, true)) {
        return $data;
    }
    if (empty($data['zone_id'])) {
        $data['zone_id'] = zone_by_state($data['state'] ?? null, $data['country'] ?? null);
        if ($data['zone_id'] === null && $table === 'admissions' && !empty($data['enquiry_id'])) {
            $data['zone_id'] = zone_unscoped(fn () => db_value('SELECT zone_id FROM enquiries WHERE id = ?', [(int) $data['enquiry_id']]));
        }
        if ($data['zone_id'] === null && $table === 'students' && !empty($data['admission_id'])) {
            $data['zone_id'] = zone_unscoped(fn () => db_value('SELECT zone_id FROM admissions WHERE id = ?', [(int) $data['admission_id']]));
        }
    }
    $person = ZONE_ROOTS[$table];
    $scope = zone_active_scope();
    if ($scope !== null && empty($scope['view'])) {
        if (!in_array((int) $data['zone_id'], $scope['zones'], true)) {
            $data['zone_id'] = $scope['zones'][0] ?? null;
        }
        if ($scope['level'] === 'own' && $person !== null) {
            $data[$person] = $scope['user'];
        }
    }
    if ($person === 'assigned_to' && !empty($data['assigned_to']) && empty($data['assigned_at']) && in_array('assigned_at', $cols, true)) {
        $data['assigned_at'] = date('Y-m-d H:i:s');
    }
    return $data;
}

/** The zone that the state of the record points to, when it differs from the zone the record is in; else null. */
function zone_state_mismatch(array $row): ?int
{
    $by = zone_by_state($row['state'] ?? null, $row['country'] ?? null);
    return $by !== null && $by !== (int) ($row['zone_id'] ?? 0) ? $by : null;
}

/** Give a zone to every record that has none yet but whose state is known. Returns the number of changed records. */
function zone_backfill(): int
{
    require_once APP_ROOT . '/app/services/phone.php';
    return zone_unscoped(function (): int {
        $n = 0;
        foreach (array_keys(ZONE_ROOTS) as $table) {
            $cols = db_table_columns($table);
            if (!in_array('zone_id', $cols, true)) {
                continue;
            }
            if ($table === 'enquiries') {
                // until December 2026 the website kept the state only inside the notes ("Location: Patna, Bihar, India")
                foreach (db_all("SELECT id, notes FROM enquiries WHERE state IS NULL AND notes LIKE '%Location:%'") as $r) {
                    if (preg_match('/Location:\s*([^\n]+)/', (string) $r['notes'], $m)) {
                        foreach (array_reverse(array_map('trim', explode(',', $m[1]))) as $part) {
                            if (zone_by_state($part)) {
                                db_update('enquiries', ['state' => address_state_normalize($part)], 'id = ?', [(int) $r['id']]);
                                break;
                            }
                        }
                    }
                }
                db_exec("UPDATE enquiries e JOIN admissions a ON a.id = e.admission_id SET e.state = a.state WHERE e.state IS NULL AND a.state IS NOT NULL AND a.state <> ''");
            }
            $hasCountry = in_array('country', $cols, true);
            foreach (db_all('SELECT DISTINCT state, ' . ($hasCountry ? 'country' : 'NULL') . ' AS country FROM ' . db_quote_ident($table) . " WHERE zone_id IS NULL AND state IS NOT NULL AND state <> ''") as $r) {
                if ($zone = zone_by_state($r['state'], $r['country'])) {
                    $n += db_exec('UPDATE ' . db_quote_ident($table) . ' SET zone_id = ? WHERE zone_id IS NULL AND state = ?' . ($hasCountry ? ' AND country <=> ?' : ''),
                        $hasCountry ? [$zone, $r['state'], $r['country']] : [$zone, $r['state']]);
                }
            }
        }
        if (in_array('counsellor_id', db_table_columns('students'), true)) {
            db_exec('UPDATE students s JOIN admissions a ON a.id = s.admission_id SET s.counsellor_id = a.assigned_to WHERE s.counsellor_id IS NULL AND a.assigned_to IS NOT NULL');
        }
        return $n;
    });
}

/* ------------------------------------------------------------------ what a zone login may do at most */

/** Permission module => actions that a login with level zone / own can have; every other module is closed for it. */
function zone_module_limits(): array
{
    $leads = ['view', 'create', 'edit', 'delete', 'export', 'import'];
    return [
        'dashboard' => ['view'],
        'enquiries' => $leads,
        'admissions' => array_merge($leads, ['approve']),
        'contact_messages' => ['view', 'edit', 'export'],
        'students' => ['view', 'export'],                // the student record is kept by Head Office
        'fees' => ['view', 'export'],                    // money is taken by Head Office only
        'attendance' => ['view'], 'results' => ['view'], 'certificates' => ['view'], 'placement' => ['view'], 'hostel' => ['view'],
        'academics' => ['view'], 'timetable' => ['view'], 'notices' => ['view'], 'events' => ['view'], 'feedback' => ['view'],
        'reports' => ['view', 'export'],
        'zones' => ['view'],
        'faculty_portal' => ['view', 'create', 'edit'],  // a teacher who is also a counsellor keeps the own classes
        'whatsapp' => ['view', 'create', 'edit'], 'whatsapp_contacts' => ['view', 'create', 'edit', 'export'], 'whatsapp_templates' => ['view'], 'whatsapp_reports' => ['view', 'export'],
    ];
}

/** Permissions of a login cut down to zone_module_limits() ("manage" becomes the allowed actions). */
function zone_limit_permissions(array $perms): array
{
    $out = [];
    foreach (zone_module_limits() as $module => $allowed) {
        foreach ($allowed as $a) {
            if (!empty($perms[$module][$a]) || !empty($perms[$module]['manage'])) {
                $out[$module][$a] = true;
            }
        }
    }
    return $out;
}

/** Zone part of the admin app's session payload. */
function zone_session_payload(): array
{
    $login = zone_login((int) user_id());
    $ids = $login['level'] === 'all' ? array_keys(array_filter(zones_all(), fn ($z) => $z['status'] === 'active')) : $login['zones'];
    $view = (int) ($_SESSION['zone_view'] ?? 0);
    $zones = [];
    foreach ($ids as $id) {
        if ($z = zones_all()[$id] ?? null) {
            $zones[] = ['id' => $z['id'], 'key' => $z['key'], 'name' => $z['name'], 'color' => $z['color']];
        }
    }
    return ['level' => $login['level'], 'label' => ZONE_LEVELS[$login['level']], 'zones' => $zones, 'view' => $view && in_array($view, $ids, true) ? $view : null];
}
