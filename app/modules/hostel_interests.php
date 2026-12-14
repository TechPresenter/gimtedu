<?php
/** Hostel interest register: students who asked to be told about the (proposed) hostel — public /hostel form or added by staff. */
require_once APP_ROOT . '/app/services/hostel_life.php';
require_once APP_ROOT . '/app/services/phone.php';

$residentSource = ['table' => 'students s', 'value' => 's.id', 'label' => "CONCAT(TRIM(CONCAT_WS(' ', s.first_name, s.last_name)), ' (', s.student_uid, ')')", 'sub' => 's.mobile',
    'order' => 's.first_name, s.last_name', 'search' => ['s.first_name', 's.last_name', 's.student_uid', 's.mobile', "CONCAT(s.first_name, ' ', s.last_name)"], 'async' => true];
// zones the signed-in person can choose between in the filter (one zone: no filter needed)
$zoneNames = array_map(fn ($z) => $z['name'], zones_all());
if (zone_restricted()) {
    $zoneNames = array_intersect_key($zoneNames, array_flip(zone_login((int) user_id())['zones']));
}
$zoneFilter = zone_restricted() ? [] : ['none' => 'Head Office list'];

return [
    'table' => 'hostel_interests',
    'title' => 'Hostel Interest Register',
    'singular' => 'Registration',
    'permission' => 'hostel',
    'icon' => 'clipboard-list',
    'description' => 'Students who want to be informed about the hostel. A registration is not a booking.',
    'select' => "t.*, p.short_name AS program_short, p.name AS program_name, TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS student_name, s.student_uid, COALESCE(z.name, 'Head Office') AS zone_name",
    'joins' => 'LEFT JOIN programs p ON p.id = t.program_id LEFT JOIN students s ON s.id = t.student_id LEFT JOIN zones z ON z.id = t.zone_id',
    'search' => ['t.name', 't.phone', 't.email', 't.reference_no', 't.city'],
    'search_placeholder' => 'Search name, phone, email or reference…',
    'order' => "FIELD(t.status, 'new') DESC, t.id DESC",
    'columns' => [
        ['key' => 'name', 'label' => 'Name', 'format' => 'person', 'sub' => 'reference_no', 'sortable' => true],
        ['key' => 'phone', 'label' => 'Phone', 'format' => 'phone', 'sub' => 'email'],
        ['key' => 'status', 'label' => 'Status', 'format' => 'badge', 'sortable' => true, 'colors' => ['new' => 'blue', 'contacted' => 'amber', 'interested' => 'green', 'not_needed' => 'slate', 'allotted' => 'purple']],
        ['key' => 'hostel_type_label', 'label' => 'Hostel', 'format' => 'title', 'sub' => 'room_food', 'sortable' => 't.hostel_type'],
        ['key' => 'program_short', 'label' => 'Program', 'format' => 'title', 'sub' => 'student_status_label', 'sortable' => 'p.short_name'],
        ['key' => 'place', 'label' => 'From', 'format' => 'title', 'sub' => 'zone_name', 'sortable' => 't.state'],
        ['key' => 'move_in_label', 'label' => 'Needed', 'format' => 'text', 'sortable' => 't.move_in'],
        ['key' => 'follow_up_on', 'label' => 'Follow-up', 'format' => 'date', 'sortable' => true],
        ['key' => 'created_at', 'label' => 'Registered', 'format' => 'datetime', 'sortable' => true],
        ['key' => 'message', 'label' => 'Message', 'format' => 'truncate', 'truncate' => 60, 'hidden' => true],
        ['key' => 'notes', 'label' => 'Office notes', 'format' => 'truncate', 'truncate' => 60, 'hidden' => true],
    ],
    'filters' => array_merge([
        ['key' => 'status', 'label' => 'Status', 'options' => hostel_interest_statuses()],
    ], count($zoneFilter + $zoneNames) > 1 ? [
        ['key' => 'zone_id', 'label' => 'Zone', 'options' => $zoneFilter + $zoneNames,
            'sql_map' => ($zoneFilter ? ['none' => 't.zone_id IS NULL'] : []) + array_map(fn ($id) => "t.zone_id = $id", array_combine(array_keys($zoneNames), array_keys($zoneNames)))],
    ] : [], [
        ['key' => 'hostel_type', 'label' => 'Hostel', 'options' => hostel_interest_types()],
        ['key' => 'room_type', 'label' => 'Room', 'options' => hostel_interest_room_types()],
        ['key' => 'move_in', 'label' => 'Needed', 'options' => hostel_interest_move_in()],
        ['key' => 'program_id', 'label' => 'Program', 'source' => 'programs'],
        ['key' => 'follow', 'label' => 'Follow-up', 'options' => ['due' => 'Due today or earlier', 'none' => 'No date set'],
            'sql_map' => ['due' => "t.follow_up_on <= CURDATE() AND t.status IN ('new', 'contacted', 'interested')", 'none' => 't.follow_up_on IS NULL']],
        ['key' => 'created_at', 'label' => 'Registered on', 'type' => 'daterange'],
    ]),
    'fields' => [
        ['type' => 'section', 'label' => 'Person'],
        ['name' => 'name', 'label' => 'Full name', 'type' => 'text', 'required' => true, 'maxlength' => 150, 'col' => 6],
        ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'required' => true, 'col' => 6],
        ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'maxlength' => 190, 'col' => 6],
        ['name' => 'student_status', 'label' => 'Relation with GIMT', 'type' => 'select', 'required' => true, 'options' => ['student' => 'GIMT student', 'applicant' => 'Applied to GIMT', 'planning' => 'Planning to apply'], 'default' => 'planning', 'col' => 6],
        ['name' => 'program_id', 'label' => 'Program', 'type' => 'select', 'source' => 'programs', 'col' => 6],
        ['name' => 'student_id', 'label' => 'Student record', 'type' => 'combobox', 'source' => $residentSource, 'col' => 6, 'help' => 'Link it when the person is already a GIMT student.'],
        ['name' => 'city', 'label' => 'Home city', 'type' => 'text', 'maxlength' => 80, 'col' => 6],
        ['name' => 'state', 'label' => 'Home state', 'type' => 'text', 'maxlength' => 80, 'col' => 6, 'help' => 'The zone of a registration comes from the home state.'],
        ['type' => 'section', 'label' => 'What they need'],
        ['name' => 'hostel_type', 'label' => 'Hostel', 'type' => 'select', 'required' => true, 'options' => hostel_interest_types(), 'default' => 'any', 'col' => 6],
        ['name' => 'room_type', 'label' => 'Room', 'type' => 'select', 'required' => true, 'options' => hostel_interest_room_types(), 'default' => 'any', 'col' => 6],
        ['name' => 'food_preference', 'label' => 'Food', 'type' => 'select', 'required' => true, 'options' => hostel_interest_food(), 'default' => 'any', 'col' => 6],
        ['name' => 'move_in', 'label' => 'Needed from', 'type' => 'select', 'required' => true, 'options' => hostel_interest_move_in(), 'default' => 'not_sure', 'col' => 6],
        ['name' => 'message', 'label' => 'Message', 'type' => 'textarea', 'rules' => 'max:1000', 'col' => 12],
        ['type' => 'section', 'label' => 'Follow-up'],
        ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'required' => true, 'options' => hostel_interest_statuses(), 'default' => 'new', 'col' => 6],
        ['name' => 'follow_up_on', 'label' => 'Next follow-up', 'type' => 'date', 'col' => 6],
        ['name' => 'notes', 'label' => 'Office notes', 'type' => 'textarea', 'rules' => 'max:6000', 'col' => 12, 'help' => 'Seen by staff only.'],
    ],
    'scopes' => ['status' => 't.status', 'hostel_type' => 't.hostel_type'],
    'bulk' => ['delete' => true, 'status' => array_keys(hostel_interest_statuses())],
    'export' => true,
    'import' => false,
    'form' => ['size' => 'lg'],
    'hooks' => [
        'validate' => function (array $data): array {
            $errors = [];
            if (isset($data['phone']) && strlen((string) preg_replace('/\D/', '', (string) $data['phone'])) < 10) {
                $errors['phone'] = 'Enter a valid phone number with at least 10 digits.';
            }
            return $errors;
        },
        'before_save' => function (array $data, ?int $id, ?array $old): array {
            if (!empty($data['state'])) {
                $data['state'] = address_state_normalize((string) $data['state']) ?? $data['state'];
                if ($old && empty($old['zone_id']) && empty($old['state'])) {
                    $data['zone_id'] = zone_by_state($data['state']); // the state was not known until now; later only the Head Office moves it
                }
            }
            if ($id === null) {
                $data['reference_no'] = hostel_next_interest_no();
                $data['source'] = 'office';
            }
            return $data;
        },
        'transform_row' => function (array $r): array {
            if (isset($r['hostel_type'])) {
                $r['hostel_type_label'] = hostel_interest_types()[$r['hostel_type']] ?? label_from_key((string) $r['hostel_type']);
                $food = ['veg' => 'Vegetarian', 'non_veg' => 'Non-vegetarian', 'jain' => 'Jain food', 'no_mess' => 'No mess'][$r['food_preference'] ?? ''] ?? null;
                $room = ($r['room_type'] ?? 'any') === 'any' ? null : (hostel_interest_room_types()[$r['room_type']] ?? null);
                $r['room_food'] = implode(' · ', array_filter([$room, $food]));
                $r['student_status_label'] = ['student' => 'GIMT student', 'applicant' => 'Applied', 'planning' => 'Planning to apply'][$r['student_status'] ?? ''] ?? null;
                $r['move_in_label'] = hostel_interest_move_in()[$r['move_in'] ?? ''] ?? null;
                $r['place'] = implode(', ', array_filter([$r['city'] ?? null, $r['state'] ?? null]));
            }
            return $r;
        },
        'describe' => fn (array $r): string => '"' . ($r['name'] ?? '') . '" (' . ($r['reference_no'] ?? '') . ')',
    ],
];
