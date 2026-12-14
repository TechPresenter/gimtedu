<?php
/**
 * WhatsApp contacts and the zones (docs/WHATSAPP.md "Zones"). WHO SEES a contact is decided in app/zones.php; this file
 * keeps zone and counsellor of a contact right and says who may get a contact or a chat.
 *
 *   wa_sync_zones() / wa_sync_zone($id)   zone + counsellor of contacts follow the linked student / application / enquiry
 *   wa_zone_from_state($id)               the home state became known: contact (and its enquiry) go into the zone of the state
 *   wa_zone_owner($id)                    engine (bot, workflows): the person of a zone contact, the next counsellor when it has none
 *   wa_lead_give($id, $userId)            write the person on the contact, its enquiry / application and its chat (no rights check)
 *   wa_lead_error($contact, $userId)      null, or why the signed-in user cannot give this contact to the person
 *   wa_zone_staff($ids)                   only the people a zone login may see in lists of persons
 *
 * A contact that is linked to a record always has the zone of that record. The engine (worker, webhooks, events) works for
 * every zone. Loaded by app/services/whatsapp.php: only functions here. Prefix: wa_zone_ / wa_lead_.
 */

require_once __DIR__ . '/zones.php';

/** False until 59_zones.sql and 60_zones_whatsapp.sql have run. */
function wa_zones_ready(): bool
{
    return in_array('zone_id', db_table_columns('wa_contacts'), true) && zones_all() !== [];
}

/** Zone login (level zone or own) of any user id; false for Head Office and for nobody. */
function wa_zone_user($userId): bool
{
    return (int) $userId > 0 && zone_login((int) $userId)['level'] !== 'all';
}

/* ------------------------------------------------------------------ contact = its enquiry / application / student */

/**
 * Zone and counsellor of the contacts follow the record they are linked to (student before application before enquiry), so a
 * lead that was given to somebody else, taken back or moved to another zone is gone from the WhatsApp lists of the old
 * person too. The counsellor is copied only when a zone login is involved; between Head Office people contact and enquiry
 * may differ as before. $ids: only these contacts. Runs before every WhatsApp request of a zone login and in the worker
 * (20 ms for 3,000 contacts). Returns the number of changed contacts.
 */
function wa_sync_zones(?array $ids = null): int
{
    $ids = $ids === null ? null : array_values(array_filter(array_map('intval', $ids)));
    if ($ids === [] || !wa_zones_ready()) {
        return 0;
    }
    return zone_unscoped(function () use ($ids): int {
        $in = $ids === null ? '' : ' AND c.id IN (' . implode(',', $ids) . ')';
        $zoneUsers = 'SELECT uz.user_id FROM user_zones uz';
        $changed = 0;
        foreach (['students' => ['student_id', 'counsellor_id', '1 = 1'], 'admissions' => ['admission_id', 'assigned_to', 'c.student_id IS NULL'],
            'enquiries' => ['enquiry_id', 'assigned_to', 'c.student_id IS NULL AND c.admission_id IS NULL']] as $table => [$col, $person, $only]) {
            $rows = db_all("SELECT c.id, c.zone_id, c.counsellor_id, r.zone_id AS r_zone, r.$person AS r_person, r.state AS r_state FROM $table r JOIN wa_contacts c ON c.$col = r.id
                WHERE $only$in AND (NOT (c.zone_id <=> r.zone_id) OR (NOT (c.counsellor_id <=> r.$person) AND (c.counsellor_id IN ($zoneUsers) OR r.$person IN ($zoneUsers))))");
            foreach ($rows as $r) {
                $old = $r['counsellor_id'] ? (int) $r['counsellor_id'] : null;
                // a record without zone and without state says nothing about the zone: the contact keeps its own
                $zone = $r['r_zone'] ? (int) $r['r_zone'] : (trim((string) $r['r_state']) === '' && $r['zone_id'] ? (int) $r['zone_id'] : null);
                $new = $old;
                if ($r['r_person']) {
                    $new = wa_zone_user($r['r_person']) || wa_zone_user($old) ? (int) $r['r_person'] : $old;
                } elseif (wa_zone_user($old) && ($table !== 'students' || !zone_covers($old, $zone))) {
                    $new = null; // taken back (a student has no counsellor of its own: the contact keeps one who works in the zone)
                }
                $set = ($zone !== ($r['zone_id'] ? (int) $r['zone_id'] : null) ? ['zone_id' => $zone] : []) + ($new !== $old ? ['counsellor_id' => $new] : []);
                if (!$set) {
                    continue;
                }
                db_update('wa_contacts', $set, 'id = ?', [(int) $r['id']]);
                if ($r['zone_id'] && array_key_exists('zone_id', $set)) {
                    zone_log_move('wa_contacts', (int) $r['id'], (int) $r['zone_id'], $zone, $old, $new, 'Follows the ' . zone_record_label($table));
                }
                if ($new !== $old) {
                    wa_zone_chat_follow((int) $r['id'], $old, $new);
                }
                $changed++;
            }
        }
        // chats of zone people: gone when the contact is in another zone now, or was given away in a move by Head Office
        foreach (db_all("SELECT v.id, v.assigned_to, c.zone_id, c.counsellor_id, (SELECT h.created_at FROM zone_transfers h WHERE h.record_type = 'wa_contacts' AND h.record_id = c.id AND h.from_user_id = v.assigned_to
                AND NOT (h.to_user_id <=> h.from_user_id) ORDER BY h.id DESC LIMIT 1) AS moved_at, (SELECT MAX(x.created_at) FROM wa_agent_activity x WHERE x.contact_id = c.id AND x.action = 'assign') AS given_at
            FROM wa_conversations v JOIN wa_contacts c ON c.id = v.contact_id WHERE v.assigned_to IN ($zoneUsers) AND NOT (v.assigned_to <=> c.counsellor_id)$in") as $v) {
            if (wa_zone_user($v['assigned_to']) && (!zone_covers((int) $v['assigned_to'], $v['zone_id'] ? (int) $v['zone_id'] : null) || ($v['moved_at'] && $v['moved_at'] >= (string) $v['given_at']))) {
                db_update('wa_conversations', ['assigned_to' => $v['counsellor_id'] ?: null], 'id = ?', [(int) $v['id']]);
            }
        }
        return $changed;
    });
}

function wa_sync_zone(int $contactId): void
{
    if ($contactId > 0) {
        wa_sync_zones([$contactId]);
    }
}

/** The chat goes with the lead when it was with the old person. */
function wa_zone_chat_follow(int $contactId, ?int $old, ?int $new): void
{
    if ($old) {
        db_exec('UPDATE wa_conversations SET assigned_to = ? WHERE contact_id = ? AND assigned_to = ?', [$new, $contactId, $old]);
    }
}

/** The enquiry / application / student a contact is linked to: ['table', 'id', 'zone_id', 'person', 'state'] or null. */
function wa_zone_record(array $c): ?array
{
    foreach (['students' => ['student_id', 'counsellor_id'], 'admissions' => ['admission_id', 'assigned_to'], 'enquiries' => ['enquiry_id', 'assigned_to']] as $table => [$col, $person]) {
        if (!empty($c[$col])) {
            $r = zone_unscoped(fn () => db_row("SELECT id, zone_id, $person AS person, state FROM $table WHERE id = ?", [(int) $c[$col]]));
            if ($r) {
                return ['table' => $table, 'id' => (int) $r['id'], 'zone_id' => $r['zone_id'] ? (int) $r['zone_id'] : null, 'person' => $r['person'] ? (int) $r['person'] : null, 'state' => trim((string) $r['state'])];
            }
        }
    }
    return null;
}

/**
 * A contact was linked to an enquiry that existed already: what the contact knows (home state or zone, counsellor of the
 * zone) fills what the enquiry does not have, then the contact follows the enquiry.
 */
function wa_zone_enquiry_linked(int $contactId, int $enquiryId): void
{
    if (!wa_zones_ready()) {
        return;
    }
    zone_unscoped(function () use ($contactId, $enquiryId): void {
        $c = wa_contact($contactId);
        $e = db_row('SELECT id, state, zone_id, assigned_to FROM enquiries WHERE id = ?', [$enquiryId]);
        $set = [];
        if ($e && !$e['zone_id'] && trim((string) $e['state']) === '') {
            $set = array_filter(['state' => address_state_normalize($c['state']), 'zone_id' => zone_by_state($c['state']) ?? $c['zone_id']]);
        }
        $zone = (int) ($set['zone_id'] ?? $e['zone_id'] ?? 0);
        if ($e && !$e['assigned_to'] && $zone && wa_zone_user($c['counsellor_id']) && zone_covers((int) $c['counsellor_id'], $zone)) {
            $set += ['assigned_to' => (int) $c['counsellor_id'], 'assigned_at' => date('Y-m-d H:i:s')];
        }
        if ($set) {
            db_update('enquiries', $set, 'id = ?', [$enquiryId]);
            zone_route('enquiries', $enquiryId);
        }
        wa_sync_zone($contactId);
    });
}

/**
 * The home state of a contact became known (bot, form, inbox): a contact without a zone goes into the zone of the state,
 * with its enquiry when that had no state either. Never moves a contact out of a zone (only Head Office does that).
 * $fromBot: a Head Office person who was put on the contact automatically, with nobody of the staff working on it yet, makes
 * room for the counsellor of the zone.
 */
function wa_zone_from_state(int $contactId, bool $fromBot = false): void
{
    if (!wa_zones_ready()) {
        return;
    }
    zone_unscoped(function () use ($contactId, $fromBot): void {
        $c = wa_contact($contactId);
        $zone = $c && !$c['zone_id'] ? zone_by_state($c['state']) : null;
        if ($zone === null) {
            return;
        }
        $rec = wa_zone_record($c);
        if ($rec && $rec['table'] === 'enquiries' && !$rec['zone_id'] && $rec['state'] === '') {
            db_update('enquiries', ['state' => mb_substr((string) address_state_normalize($c['state']), 0, 80)], 'id = ?', [$rec['id']]);
            zone_route('enquiries', $rec['id']);
        } elseif (!$rec) {
            $free = $fromBot && $c['counsellor_id'] && !db_value('SELECT id FROM wa_agent_activity WHERE contact_id = ? AND user_id IS NOT NULL LIMIT 1', [$contactId]);
            db_update('wa_contacts', ['zone_id' => $zone] + ($free ? ['counsellor_id' => null] : []), 'id = ?', [$contactId]);
            if ($free) {
                wa_zone_chat_follow($contactId, (int) $c['counsellor_id'], null);
            }
            return;
        }
        wa_sync_zone($contactId);
    });
}

/* ------------------------------------------------------------------ giving a contact to a person */

/**
 * Write the person ($userId null = nobody) on the contact. When a zone login is involved the linked application and enquiry
 * get the same person, and a contact of the Head Office list goes into the zone of a person with one zone. The chat follows
 * when it was with the old person. Checks no rights (wa_lead_error() does).
 */
function wa_lead_give(int $contactId, ?int $userId): void
{
    zone_unscoped(fn () => db_transaction(function () use ($contactId, $userId): void {
        $c = db_row('SELECT * FROM wa_contacts WHERE id = ? FOR UPDATE', [$contactId]);
        $old = $c && $c['counsellor_id'] ? (int) $c['counsellor_id'] : null;
        if (!$c) {
            return;
        }
        $zone = wa_zones_ready() && $c['zone_id'] ? (int) $c['zone_id'] : null;
        $linked = wa_zone_user($userId) || wa_zone_user($old);
        if ($zone === null && wa_zone_user($userId) && wa_zones_ready()) {
            $zone = count(zone_login($userId)['zones']) === 1 ? zone_login($userId)['zones'][0] : null;
        }
        if ($zone !== null && !$c['zone_id']) {
            zone_move_person('wa_contacts', $contactId, $zone, $userId, 'Given to a person of the zone', true);
        }
        if ($old !== $userId) {
            db_update('wa_contacts', ['counsellor_id' => $userId], 'id = ?', [$contactId]);
            if ($linked) {
                wa_zone_chat_follow($contactId, $old, $userId);
            }
        }
        foreach ($linked ? ['students' => 'student_id', 'admissions' => 'admission_id', 'enquiries' => 'enquiry_id'] : [] as $table => $col) {
            $person = ZONE_ROOTS[$table];
            $r = $c[$col] ? db_row("SELECT id, zone_id, $person AS person FROM $table WHERE id = ?", [(int) $c[$col]]) : null;
            if (!$r || (int) $r['person'] === (int) $userId || ($userId && !zone_covers($userId, $r['zone_id'] ? (int) $r['zone_id'] : null)) || ($table === 'students' && !$r['person'])) {
                continue; // a student without a counsellor stays so: only the WhatsApp contact is given
            }
            db_update($table, [$person => $userId] + ($table !== 'students' ? ['assigned_at' => $userId ? date('Y-m-d H:i:s') : null] : []) + ($table === 'enquiries' ? ['escalated_at' => null] : []), 'id = ?', [(int) $r['id']]);
            log_activity('update', $table, (int) $r['id'], $userId ? 'Given to ' . db_value('SELECT name FROM users WHERE id = ?', [$userId]) . ' in WhatsApp' : 'Taken back in WhatsApp');
        }
    }));
}

/** Why the signed-in user cannot give this contact to $userId (null = take it back), or null when it is fine. */
function wa_lead_error(array $contact, ?int $userId): ?string
{
    if ((int) ($contact['counsellor_id'] ?? 0) === (int) $userId) {
        return null;
    }
    $zone = !empty($contact['zone_id']) ? (int) $contact['zone_id'] : null;
    if (zone_restricted() && zone_login((int) user_id())['level'] === 'own' && ($userId !== (int) user_id() || !empty($contact['counsellor_id']))) {
        return 'Only the zonal head or the Head Office can give a contact to another person.';
    }
    if (zone_restricted() && ($rec = wa_zone_record($contact)) && $rec['table'] === 'students' && $rec['person'] && $rec['person'] !== $userId) {
        return 'This contact is a student. Only the Head Office can change the counsellor of a student.';
    }
    return $userId ? wa_zone_person_error($userId, $zone) : null;
}

/** Why the signed-in user cannot give the chat of $contact (now with $current) to $userId (null = nobody), or null when it is fine. */
function wa_chat_error(array $contact, ?int $current, ?int $userId): ?string
{
    $me = (int) user_id();
    if ($current === $userId) {
        return null;
    }
    if (zone_restricted() && zone_login($me)['level'] === 'own' && ($userId !== $me || ($current && (int) ($contact['counsellor_id'] ?? 0) !== $me))) {
        return 'Only the zonal head or the Head Office can give a chat to another person.';
    }
    return $userId && $userId !== $me ? wa_zone_person_error($userId, !empty($contact['zone_id']) ? (int) $contact['zone_id'] : null) : null;
}

/** Why $userId cannot work on contacts of the zone. Head Office can always choose active Head Office staff. */
function wa_zone_person_error(int $userId, ?int $zoneId): ?string
{
    static $memo = []; // one answer per person and zone in a request: a bulk action asks for every contact
    $key = $userId . '|' . $zoneId;
    if (!array_key_exists($key, $memo)) {
        $memo[$key] = !db_value("SELECT id FROM users WHERE id = ? AND status = 'active'", [$userId]) ? 'Select an active staff member.'
            : (!wa_zones_ready() || (!zone_restricted() && !wa_zone_user($userId)) ? null : zone_assignee_error($userId, $zoneId));
    }
    return $memo[$key];
}

/** Of these user ids the ones a zone login may see in lists of people: counsellor = only himself, zonal head = zone people of his zones. */
function wa_zone_staff(array $ids): array
{
    if (!zone_restricted()) {
        return $ids;
    }
    $mine = zone_login((int) user_id());
    return array_values(array_filter($ids, fn ($id) => (int) $id === $mine['user'] || ($mine['level'] === 'zone' && wa_zone_user($id) && array_intersect(zone_login((int) $id)['zones'], $mine['zones']))));
}

/** Level, zones and zone names of a person for the lists in the panel. */
function wa_zone_person_info(int $userId): array
{
    $l = zone_login($userId);
    return ['level' => $l['level'], 'zones' => $l['zones'], 'zone_names' => $l['level'] === 'all' ? 'Head Office' : implode(', ', array_map('zone_name', $l['zones']))];
}

/**
 * Engine (bot, workflows): the person of a contact that belongs to a zone. Keeps an active person who works in the zone;
 * otherwise the linked enquiry / application is routed, or the contact goes to the next counsellor of the zone. Null = the
 * zone has no counsellor: the zonal head sees the contact without a person. Contacts without a zone also give null.
 */
function wa_zone_owner(int $contactId): ?int
{
    if (!wa_zones_ready()) {
        return null;
    }
    return zone_unscoped(function () use ($contactId): ?int {
        wa_sync_zone($contactId);
        $c = wa_contact($contactId);
        $zone = $c && $c['zone_id'] ? (int) $c['zone_id'] : null;
        $fits = fn ($id) => $id && zone_covers((int) $id, $zone) && db_value("SELECT id FROM users WHERE id = ? AND status = 'active'", [(int) $id]);
        if ($zone === null || $fits($c['counsellor_id'])) {
            return $zone === null ? null : (int) $c['counsellor_id'];
        }
        $rec = wa_zone_record($c);
        $person = $rec['person'] ?? null;
        if (!$person && $rec && $rec['table'] !== 'students') {
            $person = zone_route($rec['table'], $rec['id'])['assigned_to'];
        }
        $person = $fits($person) ? $person : zone_next_counsellor($zone);
        if ($person) {
            wa_lead_give($contactId, $person);
        }
        return $person;
    });
}

/** 403 for zone logins: settings of the whole institute. */
function wa_zone_head_office_only(string $what = 'do this'): void
{
    if (zone_restricted()) {
        api_error('Only the Head Office can ' . $what . '.', 403);
    }
}

/* ------------------------------------------------------------------ lists */

/** Zone of a row for the panel: ['id', 'name', 'color'] or null (Head Office list). */
function wa_zone_ref($zoneId): ?array
{
    $z = zones_all()[(int) $zoneId] ?? null;
    return $z ? ['id' => $z['id'], 'name' => $z['name'], 'color' => $z['color']] : null;
}

/** Choices of a zone filter: [['value','label']]; Head Office also gets "none" (Head Office list). Empty for a login with one zone. */
function wa_zone_options(): array
{
    if (!wa_zones_ready()) {
        return [];
    }
    $mine = zone_restricted() ? zone_login((int) user_id())['zones'] : null;
    $out = [];
    foreach (zones_all() as $id => $z) {
        if ($mine === null ? $z['status'] === 'active' : in_array($id, $mine, true)) {
            $out[] = ['value' => (string) $id, 'label' => $z['name']];
        }
    }
    if ($mine === null) {
        $out[] = ['value' => 'none', 'label' => 'Head Office list'];
    }
    return count($out) > 1 ? $out : [];
}

/**
 * Head Office looks at one zone (switch in the top bar): the filter of app/zones.php works for GET requests only, so "all
 * matching contacts" of a POST request gets the zone as a filter. Never acts on more contacts than the list shows.
 */
function wa_zone_view_filters(array $f): array
{
    $view = zone_restricted() ? 0 : (int) ($_SESSION['zone_view'] ?? 0);
    if ($view && wa_zones_ready()) {
        $f['zone_id'] = empty($f['zone_id']) || in_array((string) $view, array_map('strval', (array) $f['zone_id']), true) ? [(string) $view] : ['0'];
    }
    return $f;
}

/** Condition of a zone filter (ids and / or "none") on $col; null = no filter. */
function wa_zone_filter_sql($value, string $col): ?string
{
    $list = array_values(array_filter(array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', is_array($value) ? $value : explode(',', (string) $value)), fn ($v) => $v !== ''));
    if (!$list || !wa_zones_ready()) {
        return null;
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', $list))));
    $or = array_merge($ids ? ["$col IN (" . implode(',', $ids) . ')'] : [], in_array('none', $list, true) ? ["$col IS NULL"] : []);
    return $or ? '(' . implode(' OR ', $or) . ')' : '0 = 1';
}
