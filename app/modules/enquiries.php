<?php
/** Admission enquiries / leads (Admissions unit). Follow-ups + conversion via api/routes/enquiries.php. */
require_once APP_ROOT . '/app/services/admissions.php';

$counsellors = admission_counsellor_source('enquiries');
$state = ['name' => 'state', 'label' => 'Home state', 'type' => 'select', 'col' => 6, 'options' => enquiry_state_options(), 'validate_options' => false, 'placeholder' => 'Select the state'];
$done = (object) ['plan' => null, 'other' => [], 'given' => []]; // what the hooks of one save / import tell each other
$created = $updated = null; // toast texts, set in after_save
$open = "t.status NOT IN ('converted','closed','not_interested')";

return [
    'table' => 'enquiries',
    'title' => 'Enquiries',
    'singular' => 'Enquiry',
    'permission' => 'enquiries',
    'icon' => 'message-circle',
    'description' => 'Admission leads from the website, walk-ins, calls, campaigns and fairs.',
    'select' => "t.*, p.short_name AS program_name, COALESCE(p.short_name, t.program_interest) AS interest, u.name AS assignee_name, u.avatar AS assignee_avatar,
                 a.application_no, " . zone_crud_select() . ",
                 (SELECT COUNT(*) FROM admission_followups f WHERE f.enquiry_id = t.id) AS followups_count,
                 (SELECT MAX(f.created_at) FROM admission_followups f WHERE f.enquiry_id = t.id) AS last_contacted_at",
    'joins' => 'LEFT JOIN programs p ON p.id = t.program_id LEFT JOIN users u ON u.id = t.assigned_to LEFT JOIN admissions a ON a.id = t.admission_id ' . zone_crud_join(),
    'search' => ['t.name', 't.phone', 't.email', 't.city', 't.state', 't.program_interest', 'p.short_name'],
    'search_placeholder' => 'Search name, phone, email, city…',
    'order' => 't.created_at DESC, t.id DESC',
    'columns' => [
        ['key' => 'name', 'label' => 'Lead', 'format' => 'person', 'sub' => 'phone', 'sortable' => true],
        ['key' => 'interest', 'label' => 'Program Interest', 'format' => 'title', 'sub' => 'city', 'sortable' => 'COALESCE(p.short_name, t.program_interest)'],
        ['key' => 'source', 'label' => 'Source', 'format' => 'badge', 'sortable' => true, 'colors' => array_fill_keys(array_keys(admission_sources()), 'slate')],
        ['key' => 'status', 'label' => 'Status', 'format' => 'badge', 'sortable' => true],
        ['key' => 'priority', 'label' => 'Priority', 'format' => 'badge', 'sortable' => "FIELD(t.priority, 'low', 'medium', 'high')"],
        zone_crud_column(),
        ['key' => 'assignee_name', 'label' => 'Assigned To', 'format' => 'person', 'image' => 'assignee_avatar', 'sortable' => 'u.name'],
        ['key' => 'follow_up_date', 'label' => 'Next Follow-up', 'format' => 'date', 'sortable' => true],
        ['key' => 'created_at', 'label' => 'Received', 'format' => 'date', 'sortable' => true],
        ['key' => 'state', 'label' => 'Home State', 'hidden' => true, 'sortable' => true],
        ['key' => 'email', 'label' => 'Email', 'format' => 'email', 'hidden' => true],
        ['key' => 'last_contacted_at', 'label' => 'Last Contacted', 'format' => 'datetime', 'hidden' => true, 'sortable' => true],
        ['key' => 'followups_count', 'label' => 'Follow-ups', 'format' => 'number', 'hidden' => true, 'align' => 'center'],
    ],
    'export_columns' => [
        ['key' => 'id', 'label' => 'Enquiry #'], ['key' => 'name', 'label' => 'Name'], ['key' => 'phone', 'label' => 'Phone'], ['key' => 'email', 'label' => 'Email'],
        ['key' => 'city', 'label' => 'City'], ['key' => 'state', 'label' => 'Home state'], ['key' => 'zone_name', 'label' => 'Zone'], ['key' => 'interest', 'label' => 'Program Interest'], ['key' => 'source', 'label' => 'Source', 'format' => 'badge'],
        ['key' => 'status', 'label' => 'Status', 'format' => 'badge'], ['key' => 'priority', 'label' => 'Priority', 'format' => 'badge'], ['key' => 'assignee_name', 'label' => 'Assigned To'],
        ['key' => 'follow_up_date', 'label' => 'Next Follow-up', 'format' => 'date'], ['key' => 'followups_count', 'label' => 'Follow-ups'], ['key' => 'application_no', 'label' => 'Application No'],
        ['key' => 'message', 'label' => 'Message'], ['key' => 'created_at', 'label' => 'Received', 'format' => 'datetime'],
    ],
    'filters' => [
        ['key' => 'status', 'label' => 'Status', 'options' => enquiry_statuses()],
        ['key' => 'source', 'label' => 'Source', 'options' => admission_sources()],
        ['key' => 'program_id', 'label' => 'Program', 'source' => 'programs'],
        ...zone_crud_filters(),
        admission_counsellor_filter('enquiries', 'Assigned to'),
        ['key' => 'priority', 'label' => 'Priority', 'options' => ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low']],
        ['key' => 'followup', 'label' => 'Follow-up', 'options' => ['overdue' => 'Overdue', 'today' => 'Due today', 'upcoming' => 'Upcoming', 'none' => 'Not scheduled'],
            'sql_map' => [
                'overdue' => "t.follow_up_date < CURDATE() AND $open",
                'today' => "t.follow_up_date = CURDATE() AND $open",
                'upcoming' => "t.follow_up_date > CURDATE() AND $open",
                'none' => "t.follow_up_date IS NULL AND $open",
            ]],
        ['key' => 'created_at', 'label' => 'Received', 'type' => 'daterange'],
    ],
    'fields' => [
        ['name' => 'name', 'label' => 'Full name', 'type' => 'text', 'required' => true, 'col' => 6, 'maxlength' => 150, 'placeholder' => 'e.g. Rohan Verma'],
        ['name' => 'phone', 'label' => 'Mobile number', 'type' => 'tel', 'required' => true, 'col' => 6, 'placeholder' => '+91 98765 43210'],
        ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'col' => 6],
        // a new enquiry needs the home state (it gives the zone); enquiries from before the zones can stay without it
        $state + ['required' => true, 'create_only' => true, 'import_optional' => true, 'help' => 'The home state decides which zone gets the lead.'],
        $state + ['edit_only' => true, 'import' => false],
        ['name' => 'city', 'label' => 'City', 'type' => 'text', 'col' => 4, 'maxlength' => 80],
        ['name' => 'program_id', 'label' => 'Program of interest', 'type' => 'select', 'col' => 4,
            'source' => ['table' => 'programs p', 'value' => 'p.id', 'label' => 'p.short_name', 'sub' => 'p.name', 'where' => "p.status = 'active'", 'order' => 'p.sort_order, p.name', 'search' => ['p.short_name', 'p.name', 'p.code']]],
        ['name' => 'program_interest', 'label' => 'Other interest', 'type' => 'text', 'col' => 4, 'maxlength' => 190, 'placeholder' => 'If it is not in the list'],
        ['name' => 'source', 'label' => 'Source', 'type' => 'select', 'required' => true, 'col' => 4, 'default' => 'walk_in', 'options' => admission_sources()],
        ['name' => 'priority', 'label' => 'Priority', 'type' => 'select', 'required' => true, 'col' => 4, 'default' => 'medium', 'options' => ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low']],
        ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'required' => true, 'col' => 4, 'default' => 'new', 'options' => enquiry_statuses(), 'help' => 'Use "Convert to application" to mark an enquiry as converted.'],
        ['name' => 'assigned_to', 'label' => 'Assigned counsellor', 'type' => 'select', 'col' => 6, 'source' => $counsellors],
        ['name' => 'follow_up_date', 'label' => 'Next follow-up', 'type' => 'date', 'col' => 6],
        ['name' => 'message', 'label' => 'Enquiry / message', 'type' => 'textarea', 'col' => 12, 'rows' => 3, 'maxlength' => 5000],
        ['name' => 'notes', 'label' => 'Internal notes', 'type' => 'textarea', 'col' => 12, 'rows' => 2, 'maxlength' => 5000],
    ],
    'bulk' => ['delete' => true, 'status' => ['new', 'contacted', 'interested', 'not_interested', 'closed']],
    'import' => true,
    'export' => true,
    'import_example' => ['state' => 'Uttar Pradesh', 'assigned_to' => ''],
    'messages' => ['created' => &$created, 'updated' => &$updated],
    'per_page' => 25,
    'form' => ['size' => 'lg'],
    'default_sort' => ['key' => 'created_at', 'dir' => 'desc'],
    'hooks' => [
        'validate' => function (array $data, ?int $id, ?array $old, array $input) use ($done): array {
            $e = [];
            if (is_array($data['state'] ?? null)) {
                return ['state' => 'Select the home state from the list.'];
            }
            $state = trim((string) ($data['state'] ?? ''));
            if ($old && $state === '' && array_key_exists('state', $data) && enquiry_state($old['state']) !== null) {
                $e['state'] = 'Select the home state.';
            } elseif ($state !== '' && $state !== (string) ($old['state'] ?? '') && enquiry_state($state) === null && !adm_is_importing()) {
                $e['state'] = 'Select the home state from the list.';
            }
            $done->plan = admission_zone_plan('enquiries', $data, $old);
            if ($done->plan['error']) {
                $e['assigned_to'] = $done->plan['error'];
            }
            if (!empty($data['phone']) && strlen(admission_phone_key($data['phone'])) < 10) {
                $e['phone'] = 'Enter a valid 10-digit mobile number.';
            }
            if ($id === null && !empty($data['follow_up_date']) && $data['follow_up_date'] < date('Y-m-d')) {
                $e['follow_up_date'] = 'Follow-up date cannot be in the past.';
            }
            if (($data['status'] ?? null) === 'converted' && empty($old['admission_id'])) {
                $e['status'] = 'Use "Convert to application" to mark an enquiry as converted.';
            }
            if (empty($e['phone']) && !empty($data['phone'])) {
                $dup = enquiry_open_duplicate($data['phone'], $id);
                if ($dup && $dup['hidden']) {
                    $e['phone'] = zone_hidden_text('lead');
                } elseif ($dup) {
                    $e['phone'] = sprintf('An open enquiry with this number already exists (#%d, %s — %s).', $dup['id'], $dup['name'], label_from_key($dup['status']));
                }
            }
            return $e;
        },
        'before_save' => function (array $data, ?int $id, ?array $old, array $input) use ($done): array {
            if (!empty($data['state'])) {
                $data['state'] = enquiry_state($data['state']) ?? mb_substr((string) $data['state'], 0, 80);
            }
            $data = admission_zone_columns('enquiries', $data, $old, $done->plan);
            if ($id === null) {
                $data['ip_address'] = PHP_SAPI === 'cli' ? null : client_ip();
            }
            if ($old && $old['status'] === 'converted') {
                unset($data['status']); // converted enquiries stay converted
            }
            if (!empty($data['program_id'])) {
                $data['program_interest'] = $data['program_interest'] ?? null;
            }
            return $data;
        },
        'after_save' => function (int $id, array $data, ?array $old, array $input) use ($done, &$created, &$updated): void {
            $chosen = $done->plan['person'];
            if ($old === null) {
                $by = zone_route('enquiries', $id); // zone and counsellor first: the messages below go to the right people
                $row = zone_unscoped(fn () => db_row('SELECT * FROM enquiries WHERE id = ?', [$id]));
                if (adm_is_importing()) {
                    if (zone_restricted() && zone_state_mismatch($row)) {
                        $done->other[] = $row['name'];
                    }
                    if (!$chosen && $by['assigned_to']) {
                        $done->given[$by['assigned_to']] = ($done->given[$by['assigned_to']] ?? 0) + 1;
                    }
                    return;
                }
                $created = admission_created_text('enquiries', $row, admission_tell_other_zone('enquiries', $row));
                $prog = !empty($data['program_id']) ? db_value('SELECT short_name FROM programs WHERE id = ?', [(int) $data['program_id']]) : ($data['program_interest'] ?? null);
                notify('perm:enquiries', 'enquiry', 'New enquiry', $data['name'] . ' (' . $data['phone'] . ')' . ($prog ? ' — interested in ' . $prog : ''), 'admin/enquiries?q=' . rawurlencode((string) $data['phone']), 'message-circle', ['enquiries', $id]);
            } elseif ($text = admission_zone_moved('enquiries', $id, $old, $done->plan)) {
                $updated = $text;
                return;
            } elseif (!empty($data['state']) && $data['state'] !== $old['state']) {
                $row = $data + $old;
                if ($other = admission_tell_other_zone('enquiries', $row)) {
                    $updated = 'Enquiry updated. The home state belongs to the ' . $other . ', so the Head Office has been told. The lead stays here until they move it.';
                } elseif (!zone_restricted() && $row['zone_id'] && zone_state_mismatch($row)) {
                    $updated = 'Enquiry updated. The lead stays in the ' . zone_name((int) $row['zone_id']) . ' until you move it to another zone.';
                }
            }
            if ($chosen && $chosen !== (int) user_id()) {
                notify($chosen, 'enquiry', 'Enquiry assigned to you', ($data['name'] ?? $old['name']) . ' (' . ($data['phone'] ?? $old['phone']) . ')', 'admin/enquiries?q=' . rawurlencode((string) ($data['phone'] ?? $old['phone'])), 'message-circle');
            }
        },
        'after_import' => function (array $summary) use ($done): void {
            foreach ($done->given as $uid => $n) {
                if ($uid !== (int) user_id()) {
                    notify((int) $uid, 'enquiry', $n === 1 ? 'A new enquiry was given to you' : $n . ' new enquiries were given to you', 'They were imported from a file. Please call them.', 'admin/enquiries?f.status=new', 'message-circle');
                }
            }
            if ($done->other) {
                $n = count($done->other);
                notify('perm:zones', 'enquiry', 'Imported enquiries from another zone', (current_user()['name'] ?? 'A colleague') . ' imported ' . $n . ' ' . zone_record_label('enquiries', $n) . ' whose home state belongs to another zone: '
                    . implode(', ', array_slice($done->other, 0, 5)) . ($n > 5 ? ' and more' : '') . '. Move them if needed.', 'admin/enquiries', 'map');
            }
            $done->given = $done->other = [];
        },
        'before_delete' => function (int $id, array $row) {
            if (!empty($row['admission_id'])) {
                return 'Enquiry from ' . $row['name'] . ' was converted to an application and is kept for conversion reporting.';
            }
            return null;
        },
        'bulk_action' => function (string $action, array $ids, array $in) {
            if ($action !== 'assign') {
                throw new CrudException('Unknown bulk action.');
            }
            return admission_give('enquiries', $ids, (int) ($in['value'] ?? 0) ?: null);
        },
        'describe' => fn (array $row) => '"' . ($row['name'] ?? '') . '" (' . ($row['phone'] ?? '') . ')',
    ],
];
