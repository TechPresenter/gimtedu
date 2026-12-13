<?php
/** Hostel gate passes (outing, night out, home visit): asked for in the student portal or written by the hostel office. */
require_once APP_ROOT . '/app/services/hostel_life.php';

$residentSource = ['table' => 'hostel_allocations ra', 'joins' => 'JOIN students s ON s.id = ra.student_id JOIN hostel_rooms rr ON rr.id = ra.room_id JOIN hostels rh ON rh.id = ra.hostel_id', 'value' => 's.id',
    'label' => "CONCAT(TRIM(CONCAT_WS(' ', s.first_name, s.last_name)), ' (', s.student_uid, ')')", 'sub' => "CONCAT(rh.code, ' · Room ', rr.room_no)",
    'where' => "ra.status = 'active'", 'order' => 's.first_name, s.last_name',
    'search' => ['s.first_name', 's.last_name', 's.student_uid', 'rr.room_no', "CONCAT(s.first_name, ' ', s.last_name)"], 'async' => true];

return [
    'table' => 'hostel_leaves',
    'title' => 'Gate Passes',
    'singular' => 'Gate pass',
    'permission' => 'hostel',
    'icon' => 'door-open',
    'description' => 'Outing, night out and home visit passes of hostel residents.',
    'select' => "t.*, h.name AS hostel_name, h.code AS hostel_code, TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS student_name, s.student_uid, s.photo AS student_photo, r.room_no, u.name AS decided_by_name",
    'joins' => 'JOIN hostels h ON h.id = t.hostel_id JOIN students s ON s.id = t.student_id LEFT JOIN hostel_allocations ha ON ha.id = t.allocation_id LEFT JOIN hostel_rooms r ON r.id = ha.room_id LEFT JOIN users u ON u.id = t.decided_by',
    'search' => ['t.pass_no', 't.destination', 's.first_name', 's.last_name', 's.student_uid', "CONCAT(s.first_name, ' ', s.last_name)"],
    'search_placeholder' => 'Search pass no, resident or place…',
    'order' => "FIELD(t.status, 'pending', 'out', 'approved') = 0, FIELD(t.status, 'pending', 'out', 'approved'), t.leave_at DESC",
    'columns' => [
        ['key' => 'student_name', 'label' => 'Resident', 'format' => 'person', 'image' => 'student_photo', 'sub' => 'resident_sub', 'sortable' => 's.first_name'],
        ['key' => 'state', 'label' => 'Status', 'format' => 'badge', 'sortable' => 't.status', 'colors' => ['pending' => 'amber', 'approved' => 'blue', 'rejected' => 'red', 'cancelled' => 'slate', 'out' => 'purple', 'late' => 'red', 'returned' => 'green']],
        ['key' => 'type_label', 'label' => 'Type', 'format' => 'title', 'sub' => 'destination', 'sortable' => 't.type'],
        ['key' => 'leave_at', 'label' => 'Leaving', 'format' => 'datetime', 'sortable' => true],
        ['key' => 'return_by', 'label' => 'Return by', 'format' => 'datetime', 'sortable' => true],
        ['key' => 'pass_no', 'label' => 'Pass No', 'format' => 'code', 'sortable' => true],
        ['key' => 'reason', 'label' => 'Reason', 'format' => 'truncate', 'truncate' => 60, 'hidden' => true],
        ['key' => 'contact_phone', 'label' => 'Phone', 'format' => 'phone', 'hidden' => true],
        ['key' => 'out_at', 'label' => 'Went out', 'format' => 'datetime', 'sortable' => true, 'hidden' => true],
        ['key' => 'in_at', 'label' => 'Came back', 'format' => 'datetime', 'sortable' => true, 'hidden' => true],
        ['key' => 'decided_by_name', 'label' => 'Decided by', 'format' => 'text', 'hidden' => true],
    ],
    'filters' => [
        ['key' => 'hostel_id', 'label' => 'Hostel', 'source' => 'hostels'],
        ['key' => 'status', 'label' => 'Status', 'options' => hostel_leave_statuses()],
        ['key' => 'type', 'label' => 'Type', 'options' => hostel_leave_types()],
        ['key' => 'late', 'label' => 'Late', 'options' => ['now' => 'Late right now', 'past' => 'Came back late'],
            'sql_map' => ['now' => "t.status = 'out' AND t.return_by < NOW()", 'past' => "t.status = 'returned' AND t.in_at > t.return_by"]],
        ['key' => 'leave_at', 'label' => 'Leaving on', 'type' => 'daterange'],
    ],
    'fields' => [
        ['name' => 'student_id', 'label' => 'Resident', 'type' => 'combobox', 'required' => true, 'source' => $residentSource, 'readonly_on_edit' => true, 'col' => 8],
        ['name' => 'type', 'label' => 'Type of pass', 'type' => 'select', 'required' => true, 'options' => hostel_leave_types(), 'default' => 'outing', 'col' => 4],
        ['name' => 'leave_at', 'label' => 'Leaving at', 'type' => 'datetime', 'required' => true, 'default' => date('Y-m-d\TH:i'), 'col' => 6],
        ['name' => 'return_by', 'label' => 'Return by', 'type' => 'datetime', 'required' => true, 'col' => 6],
        ['name' => 'destination', 'label' => 'Place of visit', 'type' => 'text', 'required' => true, 'maxlength' => 190, 'col' => 12, 'placeholder' => 'e.g. Home, Patna'],
        ['name' => 'reason', 'label' => 'Reason', 'type' => 'textarea', 'required' => true, 'rules' => 'max:500', 'col' => 12],
        ['name' => 'contact_phone', 'label' => 'Phone during the leave', 'type' => 'tel', 'required' => true, 'col' => 6],
        ['name' => 'guardian_informed', 'label' => 'Parent / guardian informed', 'type' => 'toggle', 'default' => 0, 'col' => 6, 'help' => 'A pass written by the hostel office counts as approved.'],
    ],
    'scopes' => ['hostel_id' => 't.hostel_id', 'student_id' => 't.student_id', 'status' => 't.status'],
    'bulk' => ['delete' => true],
    'export' => true,
    'import' => false,
    'form' => ['size' => 'lg'],
    'hooks' => [
        'validate' => function (array $data, ?int $id, ?array $old): array {
            if ($old && !in_array($old['status'], ['pending', 'approved'], true)) {
                throw new CrudException('This gate pass can no longer be changed: ' . strtolower(hostel_leave_statuses()[$old['status']] ?? $old['status']) . '.');
            }
            $studentId = (int) ($old['student_id'] ?? ($data['student_id'] ?? 0));
            if (!$id && $studentId && !hostel_active_allocation($studentId)) {
                return ['student_id' => 'This student does not stay in a hostel at present.'];
            }
            return $studentId ? hostel_leave_errors($data + ($old ?? []), $studentId, $id) : [];
        },
        'before_save' => function (array $data, ?int $id): array {
            if ($id === null) {
                $stay = hostel_active_allocation((int) $data['student_id']);
                $data += ['pass_no' => hostel_next_leave_no(), 'hostel_id' => (int) $stay['hostel_id'], 'allocation_id' => (int) $stay['id'], 'requested_via' => 'office'];
                if (can('hostel', 'edit')) {
                    $data += ['status' => 'approved', 'decided_by' => user_id(), 'decided_at' => date('Y-m-d H:i:s')];
                }
            }
            return $data;
        },
        'before_delete' => function (int $id, array $row): void {
            if ($row['status'] === 'out') {
                throw new CrudException('The resident is still out on pass ' . $row['pass_no'] . '. Mark the return first.');
            }
        },
        'bulk_action' => function (string $action, array $ids): array {
            if (!in_array($action, ['approve', 'return'], true)) {
                throw new InvalidArgumentException('Unknown bulk action.');
            }
            $done = 0;
            $skipped = [];
            foreach ($ids as $id) {
                try {
                    hostel_leave_action((int) $id, $action);
                    $done++;
                } catch (CrudException $e) {
                    $skipped[] = $e->getMessage();
                }
            }
            $text = $done . ' gate pass' . ($done === 1 ? '' : 'es') . ($action === 'approve' ? ' approved' : ' marked returned') . '.';
            return ['done' => $done, 'message' => $text . ($skipped ? ' ' . count($skipped) . ' not changed: ' . $skipped[0] : '')];
        },
        'transform_row' => function (array $r): array {
            if (isset($r['status'], $r['return_by'])) {
                $r['type_label'] = hostel_leave_types()[$r['type']] ?? label_from_key((string) $r['type']);
                $r['resident_sub'] = trim(($r['hostel_code'] ?? '') . (!empty($r['room_no']) ? ' · Room ' . $r['room_no'] : ''), ' ·');
                $r['state'] = $r['status'] === 'out' && strtotime($r['return_by']) < time() ? 'late' : $r['status'];
                $r['late_by'] = $r['state'] === 'late' ? hostel_duration(intdiv(time() - strtotime($r['return_by']), 60))
                    : ($r['status'] === 'returned' && $r['in_at'] > $r['return_by'] ? hostel_duration(intdiv(strtotime($r['in_at']) - strtotime($r['return_by']), 60)) : null);
            }
            return $r;
        },
        'describe' => fn (array $r): string => ($r['pass_no'] ?? '') . (!empty($r['student_name']) ? ' of ' . $r['student_name'] : ''),
    ],
];
