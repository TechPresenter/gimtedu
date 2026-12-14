<?php
/**
 * Hostel — the parts around a stay: the public /hostel page and its interest register, gate passes, the weekly mess menu
 * and the night roll call. Rooms, beds, allocations, complaints and visitors live in app/services/hostel.php.
 *
 *   hostel_page()                       status (hidden|planned|open) + owner's texts of the public page (Settings › Website › Hostel page)
 *   hostel_interest_stats()             demand figures for the admin page
 *   hostel_leave_action()               approve | reject | out | return | cancel
 *   hostel_mess_week() / _save()        weekly menu of one hostel
 *   hostel_roll_sheet() / _save()       night roll call of one hostel and date
 */
require_once __DIR__ . '/hostel.php';

/* ------------------------------------------------------------------ public page */

/**
 * The hostel is PLANNED (owner, 2026-12-13): the website may only call it "Proposed" and collect interest. Location, fees,
 * facilities and opening date are shown only when the owner has typed them in Settings.
 */
function hostel_page(): array
{
    $status = (string) setting('hostel_page_status', 'planned');
    $lines = fn (string $key): array => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) setting($key, '')) ?: [])));
    return [
        'status' => in_array($status, ['hidden', 'planned', 'open'], true) ? $status : 'planned',
        'register' => (string) setting('hostel_page_register', '1') === '1',
        'update' => trim((string) setting('hostel_page_update', '')),
        'location' => trim((string) setting('hostel_page_location', '')),
        'opening' => trim((string) setting('hostel_page_opening', '')),
        'fees' => trim((string) setting('hostel_page_fees', '')),
        'facilities' => $lines('hostel_page_facilities'),
    ];
}

/** Hostels shown on the public page once it is open: only what the hostel module holds. */
function hostel_public_list(): array
{
    return array_map(function (array $h): array {
        $keys = json_decode((string) $h['amenities'], true);
        $keys = is_array($keys) ? $keys : (preg_split('/\s*[,;\n]\s*/', trim((string) $h['amenities'])) ?: []);
        $label = fn (string $k): ?string => $k === '' ? null : (hostel_amenities()[$k] ?? label_from_key($k));
        return ['name' => $h['name'], 'type' => $h['type'], 'type_label' => hostel_types()[$h['type']] ?? label_from_key((string) $h['type']), 'address' => $h['address'],
            'annual_fee' => (float) $h['annual_fee'], 'mess_fee' => (float) $h['mess_fee'], 'image' => $h['image'], 'description' => $h['description'], 'visiting_hours' => $h['visiting_hours'],
            'rooms' => array_map(fn ($r) => hostel_room_types()[$r] ?? label_from_key((string) $r), db_column("SELECT room_type FROM hostel_rooms WHERE hostel_id = ? AND status <> 'inactive' GROUP BY room_type ORDER BY MIN(capacity)", [(int) $h['id']])),
            'amenities' => array_values(array_filter(array_map(fn ($k) => $label(trim((string) $k)), $keys)))];
    }, db_all("SELECT * FROM hostels WHERE status = 'active' AND type <> 'staff' ORDER BY name"));
}

/* ------------------------------------------------------------------ interest register */

function hostel_interest_types(): array
{
    return ['girls' => 'Girls hostel', 'boys' => 'Boys hostel', 'any' => 'No preference'];
}

function hostel_interest_student_statuses(): array
{
    return ['student' => 'I study at GIMT', 'applicant' => 'I have applied to GIMT', 'planning' => 'I am planning to apply'];
}

function hostel_interest_room_types(): array
{
    return ['any' => 'No preference', 'single' => 'Single room', 'double' => 'Two sharing', 'triple' => 'Three sharing', 'dormitory' => 'Dormitory'];
}

function hostel_interest_food(): array
{
    return ['any' => 'No preference', 'veg' => 'Vegetarian', 'non_veg' => 'Non-vegetarian', 'jain' => 'Jain food', 'no_mess' => 'I do not need a mess'];
}

function hostel_interest_move_in(): array
{
    return ['this_session' => 'This session', 'next_session' => 'Next session', 'not_sure' => 'Not sure yet'];
}

function hostel_interest_statuses(): array
{
    return ['new' => 'New', 'contacted' => 'Contacted', 'interested' => 'Still interested', 'not_needed' => 'No longer needed', 'allotted' => 'Room allotted'];
}

function hostel_next_interest_no(): string
{
    do {
        $no = next_number('hostel_interest:' . date('Y'), 'HI-' . date('Y') . '-{n:4}');
    } while (db_value('SELECT COUNT(*) FROM hostel_interests WHERE reference_no = ?', [$no]));
    return $no;
}

/**
 * Public form on /hostel (POST /api/public/hostel-interest, called through pf_api()): store the registration, tell the hostel
 * team, send the acknowledgement email. The same person (phone + name) with an open registration updates it instead of adding a second one;
 * another name on the same phone (brother and sister using a parent's number) is a registration of its own.
 */
function pf_submit_hostel_interest(array $in): array
{
    $page = hostel_page();
    if ($page['status'] === 'hidden' || !$page['register']) {
        throw new PublicFormException('Hostel registration is closed at the moment. Please contact GIMT if you have a question.', [], 409);
    }
    $data = [
        'name' => pf_text($in['name'] ?? null), 'phone' => pf_text($in['phone'] ?? null), 'email' => pf_email($in['email'] ?? null),
        'student_status' => pf_text($in['student_status'] ?? null), 'hostel_type' => pf_text($in['hostel_type'] ?? null), 'move_in' => pf_text($in['move_in'] ?? null),
        'room_type' => pf_text($in['room_type'] ?? null) ?? 'any', 'food_preference' => pf_text($in['food_preference'] ?? null) ?? 'any',
        'program_id' => pf_text($in['program_id'] ?? null), 'city' => pf_text($in['city'] ?? null), 'state' => pf_text($in['state'] ?? null), 'message' => pf_text($in['message'] ?? null, true),
    ];
    $errors = validate($data, ['name' => 'required|min:2|max:150', 'email' => 'email|max:190', 'city' => 'max:80', 'state' => 'max:80', 'message' => 'max:1000'],
        ['name' => 'Full Name', 'email' => 'Email Address', 'city' => 'Home City', 'state' => 'Home State', 'message' => 'Message']);
    pf_check_name($errors, 'name', $data['name'], 'Full Name');
    pf_check_phone($errors, 'phone', $data['phone'], true, 'Phone Number');
    foreach (['student_status' => hostel_interest_student_statuses(), 'hostel_type' => hostel_interest_types(), 'move_in' => hostel_interest_move_in(), 'room_type' => hostel_interest_room_types(), 'food_preference' => hostel_interest_food()] as $field => $allowed) {
        if (!isset($allowed[(string) $data[$field]])) {
            $errors[$field] = 'Please select one.';
        }
    }
    // a number from another country: the state is not checked against the Indian states
    $address = ['state' => $data['state']];
    $country = $data['phone'] !== null ? (phone_parse($data['phone'])['country'] ?? null) : null;
    if ($country && $country !== '001' && $country !== 'IN') {
        $address += ['country' => phone_country_name($country), 'country_code' => $country];
    }
    pf_check_address($errors, $address);
    unset($errors['country']);
    $data['state'] = $address['state'] ?? null;
    $program = $data['program_id'] !== null ? pf_find_program($data['program_id']) : null;
    if ($data['program_id'] !== null && !$program) {
        $errors['program_id'] = 'Select a valid program.';
    }
    if (!pf_truthy($in['consent'] ?? '')) {
        $errors['consent'] = 'Please tick the box to agree to be contacted.';
    }
    if ($errors) {
        throw new PublicFormException(PF_FIX_FIELDS, $errors);
    }
    $data['program_id'] = $program ? (int) $program['id'] : null;
    $data['phone'] = mb_substr($data['phone'], 0, 20);
    $first = pf_first_name($data['name']);
    $phoneKey = admission_phone_key($data['phone']);
    $wish = hostel_interest_types()[$data['hostel_type']];
    $prefs = array_intersect_key($data, array_flip(['student_status', 'hostel_type', 'move_in', 'room_type', 'food_preference']));

    $old = db_row("SELECT * FROM hostel_interests WHERE " . admission_phone_sql('phone') . " = ? AND name = ? AND status IN ('new', 'contacted', 'interested') ORDER BY id DESC LIMIT 1", [$phoneKey, $data['name']]);
    if ($old) {
        $before = [];
        foreach (['hostel_type' => hostel_interest_types(), 'room_type' => hostel_interest_room_types(), 'food_preference' => hostel_interest_food(), 'move_in' => hostel_interest_move_in()] as $f => $labels) {
            if ($old[$f] !== $data[$f]) {
                $before[] = $labels[$old[$f]] ?? $old[$f];
            }
        }
        // the home state is told only now: the registration gets its zone (a zone that is set is changed by the Head Office only)
        $zone = !$old['state'] && empty($old['zone_id']) && array_key_exists('zone_id', $old) ? ['zone_id' => zone_by_state($data['state'])] : [];
        $note = '[' . date('d M Y H:i') . '] Registered again on the website' . ($before ? '. Before: ' . implode(', ', $before) : '') . ($data['message'] && $data['message'] !== $old['message'] ? '. Message: ' . $data['message'] : '');
        db_update('hostel_interests', $prefs + $zone + ['email' => $old['email'] ?: $data['email'], 'city' => $old['city'] ?: $data['city'], 'state' => $old['state'] ?: $data['state'], 'program_id' => $old['program_id'] ?: $data['program_id'],
            'message' => $old['message'] ?: $data['message'], 'notes' => mb_substr(trim(($old['notes'] ? $old['notes'] . "\n" : '') . $note), 0, 6000)], 'id = ?', [(int) $old['id']]);
        log_activity('update', 'hostel', (int) $old['id'], 'Hostel registration ' . $old['reference_no'] . ' updated on the website');
        return ['id' => (int) $old['id'], 'message' => 'Thank you, ' . $first . '! You are already registered, and we have saved your latest choices. This is not a booking. We will contact you when there is confirmed news.'];
    }

    $open = $page['status'] === 'open' && hostel_public_list(); // same rule as hostel.php: without a hostel the page still says "Proposed"
    $no = hostel_next_interest_no();
    $id = db_insert('hostel_interests', $prefs + ['reference_no' => $no, 'name' => $data['name'], 'phone' => $data['phone'], 'email' => $data['email'], 'program_id' => $data['program_id'], 'city' => $data['city'],
        'state' => $data['state'], 'message' => $data['message'], 'status' => 'new', 'source' => pf_source_label($in['source'] ?? null) ?? 'website', 'consent_at' => date('Y-m-d H:i:s'), 'ip_address' => client_ip()]);
    notify('perm:hostel', 'hostel', 'New hostel registration', $data['name'] . ' · ' . $wish . ($data['city'] ? ' · ' . $data['city'] : ''), 'admin/hostel/interests?view=' . $id, 'bed-double', ['hostel_interests', $id]);
    log_activity('create', 'hostel', $id, 'Hostel registration ' . $no . ' from ' . $data['name'] . ' (' . $wish . ') via the website');
    pf_send_ack('hostel_interest_received', $data['email'], ['name' => $data['name'], 'reference' => $no, 'link' => absolute_url('hostel'),
        'status_text' => $open ? 'The hostel office will call you about the rooms that are free.' : 'The hostel is proposed and not open yet. Confirmed details are published on the hostel page.'], ['related_type' => 'hostel_interest', 'related_id' => $id]);
    return ['id' => $id, 'reference' => $no, 'message' => 'Thank you, ' . $first . '! Your reference is ' . $no . '. This is not a booking. '
        . ($open ? 'The hostel office will call you.' : 'We will contact you when there is confirmed news about the hostel.')];
}

/** Demand figures: who wants a room, which kind, from where and when. Registrations marked "no longer needed" are left out. */
function hostel_interest_stats(): array
{
    $k = db_row("SELECT COUNT(*) AS total, COALESCE(SUM(status = 'new'), 0) AS new_count, COALESCE(SUM(status <> 'not_needed'), 0) AS active,
                        COALESCE(SUM(status IN ('new', 'contacted', 'interested') AND follow_up_on IS NOT NULL AND follow_up_on <= CURDATE()), 0) AS due,
                        COALESCE(SUM(created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)), 0) AS week_count, COALESCE(SUM(status = 'allotted'), 0) AS allotted FROM hostel_interests") ?? [];
    $group = function (string $col, array $labels): array {
        $n = db_pairs("SELECT $col, COUNT(*) FROM hostel_interests WHERE status <> 'not_needed' GROUP BY $col"); // $col: fixed names below, never input
        $out = [];
        foreach ($labels as $key => $label) {
            $out[] = ['key' => $key, 'label' => $label, 'total' => (int) ($n[$key] ?? 0)];
        }
        return $out;
    };
    $days = db_pairs('SELECT DATE(created_at), COUNT(*) FROM hostel_interests WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY) GROUP BY DATE(created_at)');
    $trend = [];
    for ($i = 13; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-$i days"));
        $trend[] = ['label' => date('d M', strtotime($d)), 'total' => (int) ($days[$d] ?? 0)];
    }
    $int = fn (array $rows): array => array_map(fn ($r) => ['label' => $r['label'], 'total' => (int) $r['total']], $rows);
    $page = hostel_page();
    return ['total' => (int) ($k['total'] ?? 0), 'new' => (int) ($k['new_count'] ?? 0), 'active' => (int) ($k['active'] ?? 0), 'due' => (int) ($k['due'] ?? 0), 'week' => (int) ($k['week_count'] ?? 0),
        'allotted' => (int) ($k['allotted'] ?? 0), 'by_type' => $group('hostel_type', hostel_interest_types()), 'by_room' => $group('room_type', hostel_interest_room_types()),
        'by_food' => $group('food_preference', hostel_interest_food()), 'by_move_in' => $group('move_in', hostel_interest_move_in()),
        'states' => $int(db_all("SELECT COALESCE(NULLIF(state, ''), 'Not given') AS label, COUNT(*) AS total FROM hostel_interests WHERE status <> 'not_needed' GROUP BY COALESCE(NULLIF(state, ''), 'Not given') ORDER BY total DESC, label LIMIT 8")),
        'programs' => $int(db_all("SELECT COALESCE(p.short_name, 'Not decided') AS label, COUNT(*) AS total FROM hostel_interests i LEFT JOIN programs p ON p.id = i.program_id WHERE i.status <> 'not_needed' GROUP BY COALESCE(p.short_name, 'Not decided') ORDER BY total DESC, label LIMIT 8")),
        'trend' => $trend, 'page' => ['status' => $page['status'], 'register' => $page['register'], 'url' => base_url('hostel')]];
}

/* ------------------------------------------------------------------ gate passes */

function hostel_leave_types(): array
{
    return ['outing' => 'Day outing', 'night_out' => 'Night out', 'home' => 'Home visit', 'medical' => 'Medical', 'emergency' => 'Emergency'];
}

function hostel_leave_statuses(): array
{
    return ['pending' => 'Waiting for approval', 'approved' => 'Approved', 'rejected' => 'Not approved', 'cancelled' => 'Cancelled', 'out' => 'Out', 'returned' => 'Returned'];
}

/** Longest gate pass in days. */
const HOSTEL_LEAVE_MAX_DAYS = 45;

function hostel_next_leave_no(): string
{
    $s = hostel_session_name(null);
    do {
        $no = next_number('hostel_leave:' . $s, 'GP/' . $s . '/{n:5}');
    } while (db_value('SELECT COUNT(*) FROM hostel_leaves WHERE pass_no = ?', [$no]));
    return $no;
}

/** "2026-12-13T18:30" / "2026-12-13 18:30" → "2026-12-13 18:30:00", null when it is not a real date and time. */
function hostel_datetime($value): ?string
{
    $v = str_replace('T', ' ', trim(is_string($value) ? $value : ''));
    foreach (['Y-m-d H:i:s', 'Y-m-d H:i'] as $f) {
        $d = DateTime::createFromFormat('!' . $f, $v);
        if ($d && $d->format($f) === $v) {
            return $d->format('Y-m-d H:i:s');
        }
    }
    return null;
}

/**
 * Validate a gate pass request. $d: type, leave_at, return_by, destination, reason, contact_phone.
 * @return array<string, string> errors by field
 */
function hostel_leave_errors(array $d, int $studentId, ?int $ignoreId = null): array
{
    $errors = [];
    $out = hostel_datetime($d['leave_at'] ?? null);
    $back = hostel_datetime($d['return_by'] ?? null);
    if (!isset(hostel_leave_types()[(string) ($d['type'] ?? '')])) {
        $errors['type'] = 'Choose the type of pass.';
    }
    if (!$out) {
        $errors['leave_at'] = 'Enter the date and time of leaving.';
    } elseif ($ignoreId === null && strtotime($out) < time() - 3600) {
        $errors['leave_at'] = 'The time of leaving cannot be in the past.';
    } elseif (strtotime($out) > strtotime('+90 days')) {
        $errors['leave_at'] = 'A pass can be requested up to 90 days ahead.';
    }
    if (!$back) {
        $errors['return_by'] = 'Enter the date and time of return.';
    } elseif ($out && $back <= $out) {
        $errors['return_by'] = 'The return must be after the time of leaving.';
    } elseif ($out && strtotime($back) - strtotime($out) > HOSTEL_LEAVE_MAX_DAYS * 86400) {
        $errors['return_by'] = 'A pass can cover at most ' . HOSTEL_LEAVE_MAX_DAYS . ' days.';
    } elseif ($out && ($d['type'] ?? '') === 'outing' && substr($out, 0, 10) !== substr($back, 0, 10)) {
        $errors['return_by'] = 'A day outing ends on the same day. Choose Night out or Home visit to return later.';
    }
    $destination = trim((string) ($d['destination'] ?? ''));
    if (mb_strlen($destination) < 3) {
        $errors['destination'] = 'Enter the place of visit.';
    } elseif (mb_strlen($destination) > 190) {
        $errors['destination'] = 'Keep the place under 190 characters.';
    }
    $reason = trim((string) ($d['reason'] ?? ''));
    if (mb_strlen($reason) < 5) {
        $errors['reason'] = 'Give the reason in a few words.';
    } elseif (mb_strlen($reason) > 500) {
        $errors['reason'] = 'Keep the reason under 500 characters.';
    }
    $phone = trim((string) ($d['contact_phone'] ?? ''));
    $digits = strlen((string) preg_replace('/\D/', '', $phone));
    if ($digits < 10 || $digits > 15 || strlen($phone) > 20 || preg_match('/[^\d\s+()\-]/', $phone)) {
        $errors['contact_phone'] = 'Enter a phone number that can be reached during the leave.';
    }
    if (!$errors && ($clash = db_row("SELECT pass_no, leave_at, return_by FROM hostel_leaves WHERE student_id = ? AND id <> ? AND status IN ('pending', 'approved', 'out') AND leave_at < ? AND return_by > ? LIMIT 1",
        [$studentId, (int) $ignoreId, $back, $out]))) {
        $errors['leave_at'] = 'Gate pass ' . $clash['pass_no'] . ' already covers ' . format_datetime($clash['leave_at']) . ' to ' . format_datetime($clash['return_by']) . '.';
    }
    return $errors;
}

function hostel_leave_row(int $id): ?array
{
    return db_row("SELECT l.*, h.name AS hostel_name, h.code AS hostel_code, h.warden_name, h.warden_phone, TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS student_name, s.student_uid, s.photo, s.mobile AS student_phone,
                          p.short_name AS program_short, r.room_no, hb.bed_no, u.name AS decided_by_name
                   FROM hostel_leaves l JOIN hostels h ON h.id = l.hostel_id JOIN students s ON s.id = l.student_id LEFT JOIN programs p ON p.id = s.program_id
                   LEFT JOIN hostel_allocations ha ON ha.id = l.allocation_id LEFT JOIN hostel_rooms r ON r.id = ha.room_id LEFT JOIN hostel_beds hb ON hb.id = ha.bed_id
                   LEFT JOIN users u ON u.id = l.decided_by WHERE l.id = ?", [$id]);
}

/** Move a gate pass on: approve | reject (note required) | out | return | cancel. Guarded by the status it starts from. */
function hostel_leave_action(int $id, string $action, array $input = []): array
{
    $l = hostel_leave_row($id);
    if (!$l) {
        throw new CrudException('Gate pass not found. It may have been deleted.');
    }
    $from = ['approve' => ['pending', 'rejected'], 'reject' => ['pending', 'approved'], 'out' => ['approved'], 'return' => ['out'], 'cancel' => ['pending', 'approved']][$action] ?? null;
    if ($from === null) {
        throw new CrudException('Unknown action.');
    }
    if (!in_array($l['status'], $from, true)) {
        throw new CrudException('Gate pass ' . $l['pass_no'] . ' is "' . (hostel_leave_statuses()[$l['status']] ?? $l['status']) . '", so this step is not possible.');
    }
    $note = mb_substr(trim(is_scalar($input['note'] ?? null) ? (string) $input['note'] : ''), 0, 255);
    $now = date('Y-m-d H:i:s');
    if ($action === 'reject' && mb_strlen($note) < 3) {
        throw new CrudValidationException(['note' => 'Tell the student why the pass is not approved.']);
    }
    if (in_array($action, ['approve', 'out'], true) && $l['return_by'] <= $now) {
        throw new CrudException('The return time of this pass (' . format_datetime($l['return_by']) . ') is already over.');
    }
    if ($action === 'out' && strtotime($l['leave_at']) > time() + 12 * 3600) {
        throw new CrudException('This pass starts on ' . format_datetime($l['leave_at']) . '. Change the leaving time first if the resident goes earlier.');
    }
    if ($action === 'approve' && $l['status'] === 'rejected' && ($clash = hostel_leave_errors($l, (int) $l['student_id'], $id))) {
        throw new CrudException(reset($clash));
    }
    if ($action === 'out' && !db_value("SELECT COUNT(*) FROM hostel_allocations WHERE student_id = ? AND hostel_id = ? AND status = 'active'", [(int) $l['student_id'], (int) $l['hostel_id']])) {
        throw new CrudException($l['student_name'] . ' no longer stays in ' . $l['hostel_name'] . '.');
    }
    $set = match ($action) {
        'approve' => ['status' => 'approved', 'decided_by' => user_id(), 'decided_at' => $now, 'decision_note' => $note ?: null],
        'reject' => ['status' => 'rejected', 'decided_by' => user_id(), 'decided_at' => $now, 'decision_note' => $note],
        'out' => ['status' => 'out', 'out_at' => $now],
        'return' => ['status' => 'returned', 'in_at' => $now],
        'cancel' => ['status' => 'cancelled'] + ($note !== '' ? ['decision_note' => $note] : []),
    };
    // the old status is part of the WHERE: two wardens pressing at the same moment cannot both win
    if (!db_update('hostel_leaves', $set, 'id = ? AND status = ?', [$id, $l['status']])) {
        throw new CrudException('This gate pass was just changed by someone else. Reload the list and try again.');
    }
    $done = ['approve' => 'approved', 'reject' => 'not approved', 'out' => 'marked out', 'return' => 'marked returned', 'cancel' => 'cancelled'][$action];
    log_activity('update', 'hostel', $id, sprintf('Gate pass %s of %s %s%s', $l['pass_no'], $l['student_name'], $done, $note !== '' ? ': ' . $note : ''));
    $late = $action === 'return' && $now > $l['return_by'] ? ' Late by ' . hostel_duration(intdiv(strtotime($now) - strtotime($l['return_by']), 60)) . '.' : '';
    return ['message' => 'Gate pass ' . $l['pass_no'] . ' ' . $done . '.' . $late] + (hostel_leave_row($id) ?? []);
}

/** 95 → "1 h 35 min", 1500 → "1 day 1 h". */
function hostel_duration(int $minutes): string
{
    $minutes = max(0, $minutes);
    [$d, $h, $m] = [intdiv($minutes, 1440), intdiv($minutes % 1440, 60), $minutes % 60];
    return $d ? $d . ' day' . ($d === 1 ? '' : 's') . ($h ? ' ' . $h . ' h' : '') : ($h ? $h . ' h' . ($m ? ' ' . $m . ' min' : '') : $m . ' min');
}

/** KPIs + the two working lists of the gate pass page: waiting for approval, and residents who are out (late ones first). */
function hostel_leave_stats(): array
{
    $k = db_row("SELECT COALESCE(SUM(status = 'pending'), 0) AS pending, COALESCE(SUM(status = 'out'), 0) AS out_now, COALESCE(SUM(status = 'out' AND return_by < NOW()), 0) AS late,
                        COALESCE(SUM(status = 'approved' AND DATE(leave_at) = CURDATE()), 0) AS leaving_today, COALESCE(SUM(status = 'out' AND DATE(return_by) = CURDATE()), 0) AS due_today FROM hostel_leaves") ?? [];
    $list = fn (string $where, string $order): array => array_map(function (array $r): array {
        $late = $r['status'] === 'out' && strtotime($r['return_by']) < time();
        return ['id' => (int) $r['id'], 'guardian_informed' => (bool) $r['guardian_informed'], 'type_label' => hostel_leave_types()[$r['type']] ?? label_from_key((string) $r['type']),
            'late_by' => $late ? hostel_duration(intdiv(time() - strtotime($r['return_by']), 60)) : null] + $r;
    }, db_all("SELECT l.id, l.pass_no, l.type, l.leave_at, l.return_by, l.destination, l.reason, l.contact_phone, l.guardian_informed, l.status, l.out_at, l.created_at, h.code AS hostel_code, r.room_no,
                      TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS student_name, s.student_uid, s.photo
               FROM hostel_leaves l JOIN hostels h ON h.id = l.hostel_id JOIN students s ON s.id = l.student_id LEFT JOIN hostel_allocations ha ON ha.id = l.allocation_id
               LEFT JOIN hostel_rooms r ON r.id = ha.room_id WHERE $where ORDER BY $order LIMIT 50")); // $where / $order: fixed strings below
    return array_map('intval', $k) + ['pending_list' => $list("l.status = 'pending'", 'l.leave_at, l.id'), 'out_list' => $list("l.status = 'out'", 'l.return_by, l.id')];
}

/* ------------------------------------------------------------------ mess menu */

function hostel_meals(): array
{
    return ['breakfast' => 'Breakfast', 'lunch' => 'Lunch', 'snacks' => 'Evening snacks', 'dinner' => 'Dinner'];
}

function hostel_week_days(): array
{
    return [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
}

/** Weekly menu of one hostel: days[{day_no, day, meals{breakfast: items…}}] + meal timings. */
function hostel_mess_week(int $hostelId): array
{
    $h = db_row('SELECT id, name, code, mess_timings FROM hostels WHERE id = ?', [$hostelId]);
    if (!$h) {
        throw new CrudException('Hostel not found. It may have been deleted.');
    }
    $rows = db_all('SELECT day_no, meal, items, updated_at FROM hostel_mess_menu WHERE hostel_id = ?', [$hostelId]);
    $map = [];
    foreach ($rows as $r) {
        $map[(int) $r['day_no']][$r['meal']] = $r['items'];
    }
    $saved = json_decode((string) $h['mess_timings'], true) ?: [];
    $timings = [];
    foreach (array_keys(hostel_meals()) as $meal) {
        $timings[$meal] = (string) ($saved[$meal] ?? '');
    }
    $days = [];
    foreach (hostel_week_days() as $no => $day) {
        $meals = [];
        foreach (array_keys(hostel_meals()) as $meal) {
            $meals[$meal] = (string) ($map[$no][$meal] ?? '');
        }
        $days[] = ['day_no' => $no, 'day' => $day, 'meals' => $meals];
    }
    return ['hostel' => ['id' => (int) $h['id'], 'name' => $h['name'], 'code' => $h['code']], 'meals' => hostel_meals(), 'timings' => $timings, 'days' => $days, 'today' => (int) date('N'),
        'filled' => count($rows), 'updated_at' => $rows ? max(array_column($rows, 'updated_at')) : null];
}

/** Save the weekly menu. $in: days {1: {breakfast: 'Poha, tea', …}, …}, timings {breakfast: '7:30 - 9:00 AM', …}. Empty = removed. */
function hostel_mess_save(int $hostelId, array $in): array
{
    $h = db_row('SELECT id, name FROM hostels WHERE id = ?', [$hostelId]);
    if (!$h) {
        throw new CrudException('Hostel not found. It may have been deleted.');
    }
    if (!is_array($in['days'] ?? null)) {
        throw new CrudException('The menu did not arrive completely. Reload the page and try again.'); // never wipe a menu because of a broken request
    }
    $days = $in['days'];
    $clean = fn ($v): string => trim((string) preg_replace('/\s+/u', ' ', is_string($v) ? $v : ''));
    $errors = [];
    $menu = [];
    foreach (hostel_week_days() as $no => $day) {
        foreach (hostel_meals() as $meal => $label) {
            $items = $clean($days[$no][$meal] ?? '');
            if (mb_strlen($items) > 500) {
                $errors["days.$no.$meal"] = "$day, $label: keep it under 500 characters.";
            }
            $menu[$no][$meal] = $items;
        }
    }
    $timings = [];
    foreach (hostel_meals() as $meal => $label) {
        $t = $clean($in['timings'][$meal] ?? '');
        if (mb_strlen($t) > 60) {
            $errors["timings.$meal"] = "$label timing: keep it under 60 characters.";
        }
        if ($t !== '') {
            $timings[$meal] = $t;
        }
    }
    if ($errors) {
        throw new CrudValidationException($errors);
    }
    db_transaction(function () use ($hostelId, $menu, $timings) {
        db_update('hostels', ['mess_timings' => $timings ? json_encode($timings, JSON_UNESCAPED_UNICODE) : null], 'id = ?', [$hostelId]);
        db_exec('DELETE FROM hostel_mess_menu WHERE hostel_id = ?', [$hostelId]);
        foreach ($menu as $no => $meals) {
            foreach ($meals as $meal => $items) {
                if ($items !== '') {
                    db_insert('hostel_mess_menu', ['hostel_id' => $hostelId, 'day_no' => $no, 'meal' => $meal, 'items' => $items, 'updated_by' => user_id()]);
                }
            }
        }
    });
    log_activity('update', 'hostel', $hostelId, 'Updated the mess menu of ' . $h['name']);
    return hostel_mess_week($hostelId);
}

/* ------------------------------------------------------------------ night roll call */

function hostel_roll_statuses(): array
{
    return ['present' => 'Present', 'absent' => 'Absent', 'leave' => 'On leave'];
}

/** Roll call date: today or earlier (default today). */
function hostel_roll_date(?string $date): string
{
    $d = trim((string) $date) === '' ? date('Y-m-d') : hostel_date($date, 'date', 'Date');
    if ($d > date('Y-m-d')) {
        throw new CrudValidationException(['date' => 'The roll call date cannot be in the future.']);
    }
    return $d;
}

/**
 * Residents of a hostel on one night, by room, with the saved mark. Without a mark, residents who were out on a gate pass at
 * 10 pm are suggested as "On leave", everyone else as "Present".
 */
function hostel_roll_sheet(int $hostelId, ?string $date = null): array
{
    $date = hostel_roll_date($date);
    $h = db_row('SELECT id, name, code FROM hostels WHERE id = ?', [$hostelId]);
    if (!$h) {
        throw new CrudException('Hostel not found. It may have been deleted.');
    }
    $night = min($date . ' 22:00:00', date('Y-m-d H:i:s'));
    $rows = db_all("SELECT ha.id AS allocation_id, s.id AS student_id, TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS name, s.student_uid, s.photo, s.mobile AS phone, r.room_no, r.floor_no, b.name AS block_name, hb.bed_no,
                           rc.status, rc.remarks,
                           (SELECT l.pass_no FROM hostel_leaves l WHERE l.student_id = s.id AND l.out_at IS NOT NULL AND l.out_at <= ? AND (l.in_at IS NULL OR l.in_at > ?) ORDER BY l.id DESC LIMIT 1) AS pass_no
                    FROM hostel_allocations ha JOIN students s ON s.id = ha.student_id JOIN hostel_rooms r ON r.id = ha.room_id LEFT JOIN hostel_blocks b ON b.id = r.block_id LEFT JOIN hostel_beds hb ON hb.id = ha.bed_id
                    LEFT JOIN hostel_roll_calls rc ON rc.student_id = s.id AND rc.roll_date = ?
                    WHERE ha.hostel_id = ? AND ha.allocated_on <= ? AND (ha.status = 'active' OR (ha.status IN ('vacated', 'transferred') AND ha.vacated_on > ?))
                    ORDER BY b.name, r.floor_no, r.room_no, hb.bed_no, s.first_name", [$night, $night, $date, $hostelId, $date, $date]);
    $taken = false;
    $out = [];
    foreach ($rows as $r) {
        $taken = $taken || $r['status'] !== null;
        $out[(int) $r['student_id']] = ['student_id' => (int) $r['student_id'], 'allocation_id' => (int) $r['allocation_id'], 'name' => $r['name'], 'student_uid' => $r['student_uid'], 'photo' => $r['photo'], 'phone' => $r['phone'],
            'room_no' => $r['room_no'], 'block' => $r['block_name'], 'floor' => hostel_floor_label($r['floor_no']), 'bed_no' => $r['bed_no'], 'pass_no' => $r['pass_no'],
            'saved' => $r['status'] !== null, 'status' => $r['status'] ?? ($r['pass_no'] ? 'leave' : 'present'), 'remarks' => (string) $r['remarks']];
    }
    $by = db_row('SELECT u.name, COALESCE(rc.updated_at, rc.created_at) AS marked_at FROM hostel_roll_calls rc LEFT JOIN users u ON u.id = rc.marked_by
                  WHERE rc.hostel_id = ? AND rc.roll_date = ? ORDER BY COALESCE(rc.updated_at, rc.created_at) DESC LIMIT 1', [$hostelId, $date]);
    $history = db_all("SELECT roll_date, COUNT(*) AS total, SUM(status = 'present') AS present, SUM(status = 'absent') AS absent, SUM(status = 'leave') AS on_leave FROM hostel_roll_calls
                       WHERE hostel_id = ? AND roll_date >= DATE_SUB(CURDATE(), INTERVAL 13 DAY) GROUP BY roll_date ORDER BY roll_date DESC", [$hostelId]);
    return ['hostel' => ['id' => (int) $h['id'], 'name' => $h['name'], 'code' => $h['code']], 'date' => $date, 'taken' => $taken, 'editable' => $date >= date('Y-m-d', strtotime('-7 days')),
        'marked_by' => $by['name'] ?? null, 'marked_at' => $by['marked_at'] ?? null, 'rows' => array_values($out),
        'history' => array_map(fn ($r) => ['date' => $r['roll_date'], 'total' => (int) $r['total'], 'present' => (int) $r['present'], 'absent' => (int) $r['absent'], 'on_leave' => (int) $r['on_leave']], $history)];
}

/** Save a roll call (today or the last 7 days). $marks: [{student_id, status, remarks}] — every resident of that night must be marked. */
function hostel_roll_save(int $hostelId, ?string $date, $marks): array
{
    $sheet = hostel_roll_sheet($hostelId, $date);
    if (!$sheet['editable']) {
        throw new CrudException('This roll call is older than 7 days and can no longer be changed.');
    }
    if (!$sheet['rows']) {
        throw new CrudException('Nobody stays in ' . $sheet['hostel']['name'] . ' on this date.');
    }
    $by = [];
    foreach (is_array($marks) ? $marks : [] as $m) {
        $status = is_array($m) && is_string($m['status'] ?? null) ? $m['status'] : '';
        if (isset(hostel_roll_statuses()[$status])) {
            $by[(int) ($m['student_id'] ?? 0)] = ['status' => $status, 'remarks' => mb_substr(trim(is_string($m['remarks'] ?? null) ? $m['remarks'] : ''), 0, 190) ?: null];
        }
    }
    $missing = array_filter($sheet['rows'], fn ($r) => !isset($by[$r['student_id']]));
    if ($missing) {
        throw new CrudException(count($missing) . ' resident' . (count($missing) === 1 ? ' is' : 's are') . ' not marked: ' . implode(', ', array_slice(array_column($missing, 'name'), 0, 5)) . '. Reload the list if someone just moved in.');
    }
    $count = ['present' => 0, 'absent' => 0, 'leave' => 0];
    db_transaction(function () use ($sheet, $by, $hostelId, &$count) {
        foreach ($sheet['rows'] as $r) {
            $m = $by[$r['student_id']];
            $count[$m['status']]++;
            db_exec('INSERT INTO hostel_roll_calls (hostel_id, roll_date, student_id, allocation_id, status, remarks, marked_by) VALUES (?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE hostel_id = VALUES(hostel_id), allocation_id = VALUES(allocation_id), status = VALUES(status), remarks = VALUES(remarks), marked_by = VALUES(marked_by)',
                [$hostelId, $sheet['date'], $r['student_id'], $r['allocation_id'], $m['status'], $m['remarks'], user_id()]);
        }
    });
    $text = sprintf('%d present, %d absent, %d on leave', $count['present'], $count['absent'], $count['leave']);
    log_activity('update', 'hostel', $hostelId, sprintf('Night roll call of %s for %s: %s', $sheet['hostel']['name'], format_date($sheet['date']), $text));
    return ['message' => "Roll call saved: $text."] + hostel_roll_sheet($hostelId, $sheet['date']);
}

/* ------------------------------------------------------------------ print */

function hostel_print_gate_pass(int $id): void
{
    hostel_print_guard();
    $l = hostel_leave_row($id);
    if (!$l) {
        hostel_print_fail('Gate pass not found', 'The gate pass does not exist or has been deleted.');
    }
    if (!in_array($l['status'], ['approved', 'out', 'returned'], true)) {
        hostel_print_fail('Gate pass not approved', 'Only approved gate passes can be printed. Status of ' . $l['pass_no'] . ': ' . (hostel_leave_statuses()[$l['status']] ?? $l['status']) . '.', 409);
    }
    print_layout_start('Gate Pass - ' . $l['pass_no']);
    ?>
<div class="mx-auto mt-6 max-w-xl rounded-2xl border-2 border-brand-900 p-5">
  <div class="flex items-start justify-between gap-4">
    <div>
      <p class="text-[11px] font-semibold uppercase tracking-wider text-accent-700">Resident gate pass · <?= e(hostel_leave_types()[$l['type']] ?? label_from_key($l['type'])) ?></p>
      <h1 class="font-display text-xl font-extrabold text-brand-900"><?= e($l['hostel_name']) ?></h1>
      <p class="mt-0.5 text-[12px] text-slate-600">Pass No. <strong class="font-mono"><?= e($l['pass_no']) ?></strong></p>
    </div>
    <div data-qr="<?= e(absolute_url('admin/hostel/gate-passes?view=' . $id)) ?>" class="h-20 w-20 shrink-0"></div>
  </div>
  <table class="mt-4 w-full border-collapse"><tbody>
    <?= hostel_print_cell('Resident', '<strong>' . e($l['student_name']) . '</strong> (' . e($l['student_uid']) . ')') ?>
    <?= hostel_print_cell('Program / Room', e(implode(' · ', array_filter([$l['program_short'], $l['room_no'] ? 'Room ' . $l['room_no'] . ($l['bed_no'] ? ', Bed ' . $l['bed_no'] : '') : null])) ?: '—')) ?>
    <?= hostel_print_cell('Leaving', e(format_datetime($l['leave_at']))) ?>
    <?= hostel_print_cell('Return by', '<strong>' . e(format_datetime($l['return_by'])) . '</strong>') ?>
    <?= hostel_print_cell('Destination', e($l['destination'])) ?>
    <?= hostel_print_cell('Reason', e($l['reason'])) ?>
    <?= hostel_print_cell('Phone during leave', e($l['contact_phone'] ?: '—')) ?>
    <?= hostel_print_cell('Parent / guardian informed', $l['guardian_informed'] ? 'Yes' : 'No') ?>
    <?= hostel_print_cell('Approved by', e(($l['decided_by_name'] ?: '—') . ($l['decided_at'] ? ' · ' . format_datetime($l['decided_at']) : ''))) ?>
    <?= hostel_print_cell('Out / In', e(($l['out_at'] ? format_datetime($l['out_at']) : '________') . '  /  ' . ($l['in_at'] ? format_datetime($l['in_at']) : '________'))) ?>
  </tbody></table>
  <div class="mt-12 grid grid-cols-3 gap-6 text-center text-[11px] text-slate-600">
    <div><div class="border-t border-slate-400 pt-1">Resident</div></div>
    <div><div class="border-t border-slate-400 pt-1">Warden<?= $l['warden_name'] ? ' (' . e($l['warden_name']) . ')' : '' ?></div></div>
    <div><div class="border-t border-slate-400 pt-1">Gate security</div></div>
  </div>
</div>
    <?php
    print_layout_end();
    exit;
}

/** Weekly mess menu as a one-page notice. */
function hostel_print_mess(int $hostelId): void
{
    hostel_print_guard();
    try {
        $w = hostel_mess_week($hostelId);
    } catch (CrudException $e) {
        hostel_print_fail('Hostel not found', $e->getMessage());
    }
    print_layout_start('Mess Menu - ' . $w['hostel']['name'], true, 'landscape');
    ?>
<div class="mt-5 text-center">
  <p class="text-[11px] font-semibold uppercase tracking-wider text-accent-700">Weekly mess menu</p>
  <h1 class="font-display text-xl font-extrabold text-brand-900"><?= e($w['hostel']['name']) ?></h1>
</div>
<table class="mt-4 w-full border-collapse text-[11px]">
  <thead><tr class="bg-brand-900 text-white"><th class="border border-brand-900 px-2 py-2 text-left">Day</th>
    <?php foreach ($w['meals'] as $meal => $label): ?><th class="border border-brand-900 px-2 py-2 text-left"><?= e($label) ?><?= $w['timings'][$meal] !== '' ? '<br><span class="font-normal">' . e($w['timings'][$meal]) . '</span>' : '' ?></th><?php endforeach; ?>
  </tr></thead>
  <tbody><?php foreach ($w['days'] as $d): ?>
    <tr><th class="border border-slate-200 bg-slate-50 px-2 py-2 text-left font-semibold text-slate-800"><?= e($d['day']) ?></th>
      <?php foreach ($d['meals'] as $items): ?><td class="border border-slate-200 px-2 py-2 align-top text-slate-700"><?= $items !== '' ? e($items) : '—' ?></td><?php endforeach; ?></tr>
  <?php endforeach; ?></tbody>
</table>
    <?php
    print_layout_end();
    exit;
}
