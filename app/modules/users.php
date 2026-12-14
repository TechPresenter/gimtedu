<?php
/** Admin user accounts (System > Users). Roles are synced into user_roles by the hooks below. */
require_once APP_ROOT . '/app/services/system.php';

/** Role ids requested in the input, validated. Returns [ids, error|null]. */
$usersRoleCheck = function (array $input, ?int $id): array {
    if (!array_key_exists('roles', $input)) {
        return [null, null];
    }
    $ids = system_role_ids_from_input($input['roles']);
    if (!$ids) {
        return [[], 'Assign at least one role.'];
    }
    $roles = db_all('SELECT id, name, is_super FROM roles WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
    if (count($roles) !== count($ids)) {
        return [$ids, 'One of the selected roles no longer exists.'];
    }
    $current = $id ? array_map('intval', db_column('SELECT role_id FROM user_roles WHERE user_id = ?', [$id])) : [];
    $added = array_diff($ids, $current);
    foreach ($roles as $r) {
        // Prevent privilege escalation: you can only grant roles whose permissions you hold yourself.
        if (in_array((int) $r['id'], $added, true) && ($e = system_role_grant_error($r))) {
            return [$ids, $e];
        }
    }
    return [$ids, null];
};

/**
 * Zone access after this save: [level, zone ids, errors], or null when the input does not touch it. The level is stored as
 * it works (never wider than the roles allow), so that taking a zone role away later does not open every zone by accident.
 */
$usersZone = function (array $input, ?int $id, ?array $old): ?array {
    if ($id !== null && !array_intersect(['roles', 'zone_access', 'zones'], array_keys($input))) {
        return null;
    }
    $roles = array_key_exists('roles', $input) ? system_role_ids_from_input($input['roles']) : array_map('intval', db_column('SELECT role_id FROM user_roles WHERE user_id = ?', [$id]));
    $chosen = api_str($input['zone_access'] ?? null) ?: (string) ($old['zone_access'] ?? 'all');
    $level = system_zone_level($chosen, $roles);
    $held = $id ? array_map('intval', db_column('SELECT zone_id FROM user_zones WHERE user_id = ? ORDER BY zone_id', [$id])) : [];
    $zones = array_key_exists('zones', $input) ? system_role_ids_from_input($input['zones']) : $held;
    sort($zones);
    $errors = [];
    if ($level === 'all') {
        $zones = [];
    } elseif (!$zones) {
        $errors['zones'] = $chosen === 'all' ? 'The chosen role works in a zone only. Select at least one zone.' : 'Select at least one zone.';
    }
    foreach ($zones as $z) {
        if (!isset(zones_all()[$z]) || (zones_all()[$z]['status'] !== 'active' && !in_array($z, $held, true))) {
            $errors['zones'] = 'Select zones from the list.';
        }
    }
    if ($id !== null && $id === user_id()) {
        $now = zone_login($id);
        if ($level !== $now['level'] || $zones !== $now['zones']) {
            $errors['zone_access'] = 'You cannot change your own zone access. Ask another administrator.';
        }
    }
    return [$level, $zones, $errors];
};
$zoneOptions = array_map(fn ($z) => ['value' => $z['id'], 'label' => $z['name']], array_values(zones_all()));
$zoneLevelSql = system_zone_level_sql('t');

return [
    'table' => 'users',
    'title' => 'Users',
    'singular' => 'User',
    'permission' => 'users',
    'icon' => 'user-cog',
    'description' => 'Admin panel accounts, their roles and sign-in status.',
    'select' => "t.id, t.name, t.username, t.email, t.phone, t.avatar, t.designation, t.department_id, t.status, t.zone_access, t.theme, t.two_factor_enabled,
                 t.failed_attempts, t.locked_until, t.last_failed_login_at, t.last_login_at, t.last_login_ip, t.password_changed_at,
                 t.must_change_password, t.created_by, t.created_at, t.updated_at, d.name AS department_name, uc.name AS created_by_name,
                 (SELECT GROUP_CONCAT(r.name ORDER BY r.is_super DESC, r.id SEPARATOR ', ') FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = t.id) AS role_names,
                 (SELECT GROUP_CONCAT(ur.role_id ORDER BY ur.role_id) FROM user_roles ur WHERE ur.user_id = t.id) AS roles,
                 (SELECT CONCAT('[', GROUP_CONCAT(JSON_OBJECT('id', r.id, 'name', r.name, 'color', r.color, 'is_super', r.is_super) ORDER BY r.is_super DESC, r.id), ']')
                    FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = t.id) AS role_list,
                 (SELECT COUNT(*) FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = t.id AND r.is_super = 1) AS is_super,
                 (SELECT GROUP_CONCAT(uz.zone_id ORDER BY z.sort_order, z.id) FROM user_zones uz JOIN zones z ON z.id = uz.zone_id WHERE uz.user_id = t.id) AS zones,
                 $zoneLevelSql AS zone_level,
                 IF(t.locked_until IS NOT NULL AND t.locked_until > NOW(), 1, 0) AS is_locked",
    'joins' => 'LEFT JOIN departments d ON d.id = t.department_id LEFT JOIN users uc ON uc.id = t.created_by',
    'search' => ['t.name', 't.username', 't.email', 't.phone', 't.designation', 't.last_login_ip'],
    'search_placeholder' => 'Search name, username, email, phone…',
    'order' => 't.name ASC',
    'columns' => [
        ['key' => 'name', 'label' => 'User', 'format' => 'person', 'image' => 'avatar', 'sub' => 'email', 'sortable' => true],
        ['key' => 'username', 'label' => 'Username', 'format' => 'code', 'sortable' => true],
        ['key' => 'phone', 'label' => 'Phone', 'format' => 'phone', 'hidden' => true],
        ['key' => 'role_names', 'label' => 'Roles', 'format' => 'tags'],
        ['key' => 'zone_names', 'label' => 'Zone', 'sortable' => '(SELECT COALESCE(MIN(z.sort_order), 0) FROM user_zones uz JOIN zones z ON z.id = uz.zone_id WHERE uz.user_id = t.id)'],
        ['key' => 'designation', 'label' => 'Designation', 'hidden' => true, 'sortable' => true],
        ['key' => 'department_name', 'label' => 'Department', 'hidden' => true, 'sortable' => 'd.name'],
        ['key' => 'status', 'label' => 'Status', 'format' => 'badge', 'sortable' => true],
        ['key' => 'last_login_at', 'label' => 'Last login', 'format' => 'datetime', 'sub' => 'last_login_ip', 'sortable' => true],
        ['key' => 'created_at', 'label' => 'Created', 'format' => 'date', 'hidden' => true, 'sortable' => true],
    ],
    'export_columns' => [
        ['key' => 'name', 'label' => 'Name'], ['key' => 'username', 'label' => 'Username'], ['key' => 'email', 'label' => 'Email'], ['key' => 'phone', 'label' => 'Phone'],
        ['key' => 'designation', 'label' => 'Designation'], ['key' => 'department_name', 'label' => 'Department'], ['key' => 'role_names', 'label' => 'Roles'],
        ['key' => 'zone_names', 'label' => 'Zone'], ['key' => 'zone_level_label', 'label' => 'Works for'],
        ['key' => 'status', 'label' => 'Status', 'format' => 'badge'], ['key' => 'is_locked', 'label' => 'Locked', 'format' => 'boolean'],
        ['key' => 'last_login_at', 'label' => 'Last login', 'format' => 'datetime'], ['key' => 'last_login_ip', 'label' => 'Last login IP'],
        ['key' => 'created_at', 'label' => 'Created', 'format' => 'date'],
    ],
    'filters' => [
        ['key' => 'role', 'label' => 'Role', 'source' => 'roles', 'sql' => 'EXISTS (SELECT 1 FROM user_roles urf WHERE urf.user_id = t.id AND urf.role_id = ?)'],
        ['key' => 'zone_id', 'label' => 'Zone', 'options' => array_merge([['value' => 'none', 'label' => 'Head Office']], $zoneOptions),
            'sql_map' => ['none' => "$zoneLevelSql = 'all'"] + array_map(fn ($z) => 'EXISTS (SELECT 1 FROM user_zones uzf WHERE uzf.user_id = t.id AND uzf.zone_id = ' . (int) $z['id'] . ')', zones_all())],
        ['key' => 'works_for', 'label' => 'Works for', 'options' => SYSTEM_ZONE_ACCESS, 'sql' => "$zoneLevelSql = ?"],
        ['key' => 'status', 'label' => 'Status', 'options' => ['active' => 'Active', 'inactive' => 'Inactive', 'locked' => 'Locked', 'today' => 'Signed in today', 'never' => 'Never signed in', 'must_change' => 'Must change password'],
            'sql_map' => ['active' => "t.status = 'active'", 'inactive' => "t.status = 'inactive'", 'locked' => 't.locked_until > NOW()', 'today' => 't.last_login_at >= CURDATE()', 'never' => 't.last_login_at IS NULL',
                'must_change' => 't.must_change_password = 1']],
    ],
    'fields' => [
        ['type' => 'section', 'label' => 'Account details'],
        ['name' => 'name', 'label' => 'Full name', 'type' => 'text', 'required' => true, 'maxlength' => 150, 'col' => 6],
        ['name' => 'username', 'label' => 'Username', 'type' => 'text', 'required' => true, 'unique' => true, 'maxlength' => 60, 'col' => 6, 'rules' => 'min:3|regex:/^[A-Za-z0-9._-]+$/'],
        ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'unique' => true, 'maxlength' => 190, 'col' => 6],
        ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'maxlength' => 30, 'col' => 6],
        ['name' => 'designation', 'label' => 'Designation', 'type' => 'text', 'maxlength' => 120, 'col' => 6],
        ['name' => 'department_id', 'label' => 'Department', 'type' => 'select', 'source' => 'departments', 'col' => 6],
        ['name' => 'avatar', 'label' => 'Profile photo', 'type' => 'image', 'folder' => 'avatars', 'col' => 12],
        ['type' => 'section', 'label' => 'Access'],
        ['name' => 'roles', 'label' => 'Roles', 'type' => 'multiselect', 'source' => 'roles', 'required' => true, 'col' => 12],
        ['name' => 'zone_access', 'label' => 'Works for', 'type' => 'select', 'required' => true, 'default' => 'all', 'options' => SYSTEM_ZONE_ACCESS, 'col' => 6],
        ['name' => 'zones', 'label' => 'Zones', 'type' => 'multiselect', 'options' => $zoneOptions, 'col' => 6, 'help' => 'Needed unless the person works for the Head Office.'],
        ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'required' => true, 'default' => 'active', 'options' => ['active' => 'Active', 'inactive' => 'Inactive'], 'col' => 6],
        ['name' => 'must_change_password', 'label' => 'Require password change at next sign-in', 'type' => 'toggle', 'default' => true, 'col' => 6],
        ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'required' => true, 'col' => 12, 'help' => 'Leave blank when editing to keep the current password.'],
    ],
    'bulk' => ['delete' => true],
    'import' => false,
    'form' => ['size' => 'lg'],
    'hooks' => [
        'validate' => function (array $data, ?int $id, ?array $old, array $input) use ($usersRoleCheck, $usersZone): array {
            $errors = [];
            if (zone_restricted()) {
                throw new CrudException('Only the Head Office can manage users.');
            }
            if ($id !== null && !is_super_admin() && system_user_is_super($id)) {
                throw new CrudException('Only a Super Admin can change another Super Admin account.');
            }
            [$roleIds, $roleError] = $usersRoleCheck($input, $id);
            if ($roleError) {
                $errors['roles'] = $roleError;
            }
            $errors += $usersZone($input, $id, $old)[2] ?? [];
            $superRoles = system_super_role_ids();
            $losingSuper = $id !== null && $roleIds !== null && system_user_is_super($id) && !array_intersect($roleIds, $superRoles);
            $deactivating = $id !== null && ($data['status'] ?? $old['status'] ?? 'active') === 'inactive' && ($old['status'] ?? '') === 'active';
            if ($id !== null && $id === user_id() && $deactivating) {
                $errors['status'] = 'You cannot deactivate your own account.';
            }
            if (($losingSuper || $deactivating) && $id !== null && system_user_is_super($id) && system_super_admin_count($id) === 0) {
                $errors[$losingSuper ? 'roles' : 'status'] = 'This is the last active Super Admin. Give another user the Super Admin role first.';
            }
            if (isset($data['username']) && $data['username'] !== null && in_array(strtolower((string) $data['username']), ['system', 'root', 'cron'], true)) {
                $errors['username'] = 'This username is reserved.';
            }
            return $errors;
        },
        'before_save' => function (array $data, ?int $id, ?array $old, array $input): array {
            if (!empty($data['password'])) {
                $data['password_hash'] = $data['password'];
                $data['password_changed_at'] = date('Y-m-d H:i:s');
            }
            unset($data['password'], $data['roles'], $data['zones'], $data['zone_access']); // roles and zone access: after_save
            if (isset($data['username'])) {
                $data['username'] = strtolower((string) $data['username']);
            }
            return $data;
        },
        'after_save' => function (int $id, array $data, ?array $old, array $input) use ($usersZone): void {
            $zone = $usersZone($input, $old ? $id : null, $old);
            $was = zone_login($id);
            if (array_key_exists('roles', $input)) {
                $ids = system_role_ids_from_input($input['roles']);
                $before = db_column('SELECT r.name FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ? ORDER BY r.id', [$id]);
                db_exec('DELETE FROM user_roles WHERE user_id = ?', [$id]);
                foreach ($ids as $rid) {
                    db_exec('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)', [$id, $rid]);
                }
                $after = $ids ? db_column('SELECT name FROM roles WHERE id IN (' . implode(',', $ids) . ') ORDER BY id') : [];
                if ($old && $before !== $after) {
                    log_activity('update', 'users', $id, 'Changed roles of ' . ($data['name'] ?? $old['name']) . ': ' . (implode(', ', $before) ?: 'none') . ' → ' . (implode(', ', $after) ?: 'none'),
                        'success', ['before' => $before, 'after' => $after]);
                }
            }
            if ($zone) {
                system_zone_access_save($id, $zone[0], $zone[1]);
                $now = zone_login($id);
                if (($old && [$was['level'], $was['zones']] !== [$now['level'], $now['zones']]) || (!$old && $now['level'] !== 'all')) {
                    $text = system_zone_text($now['level'], $now['zones']);
                    log_activity('update', 'users', $id, ($old ? 'Changed' : 'Set') . ' zone access of ' . ($data['name'] ?? $old['name']) . ': ' . ($old ? system_zone_text($was['level'], $was['zones']) . ' → ' : '') . $text,
                        'success', ['before' => $old ? ['level' => $was['level'], 'zones' => $was['zones']] : null, 'after' => ['level' => $now['level'], 'zones' => $now['zones']]]);
                }
            }
            if ($old) {
                // leads that this person can no longer work on: the screen offers to give them to somebody else
                $GLOBALS['users_stranded'][$id] = system_stranded_leads($id)[0] ?? null;
            }
            // Signing other devices out when the password changes or the account is deactivated.
            if ($old && ((!empty($data['password_hash']) && $id !== user_id()) || (($data['status'] ?? null) === 'inactive' && $old['status'] === 'active'))) {
                db_exec("DELETE FROM user_tokens WHERE user_id = ? AND type = 'remember'", [$id]);
            }
            if ($old && !empty($data['password_hash'])) {
                log_activity('password_reset', 'users', $id, 'Password changed for ' . ($data['name'] ?? $old['name']) . ' by an administrator');
            }
        },
        'before_delete' => function (int $id, array $row) {
            if ($id === user_id()) {
                return 'You cannot delete your own account.';
            }
            if (system_user_is_super($id)) {
                if (!is_super_admin()) {
                    return 'Only a Super Admin can delete another Super Admin account.';
                }
                if (system_super_admin_count($id) === 0) {
                    return 'This is the last active Super Admin and cannot be deleted.';
                }
            }
            return null;
        },
        'transform_row' => function (array $row): array {
            $row['role_list'] = json_decode((string) ($row['role_list'] ?? ''), true) ?: [];
            foreach ($row['role_list'] as &$r) {
                $r['id'] = (int) $r['id'];
                $r['is_super'] = (bool) $r['is_super'];
            }
            unset($r);
            $row['is_locked'] = (bool) ($row['is_locked'] ?? false);
            $row['is_super'] = (bool) ($row['is_super'] ?? false);
            $row['must_change_password'] = (bool) ($row['must_change_password'] ?? false);
            $zones = $row['zone_level'] === 'all' ? [] : array_map('intval', array_filter(explode(',', (string) ($row['zones'] ?? ''))));
            $row['zone_list'] = system_zone_refs($zones);
            $row['zone_names'] = $row['zone_level'] === 'all' ? 'Head Office' : (implode(', ', array_column($row['zone_list'], 'name')) ?: 'No zone yet');
            $row['zone_level_label'] = ZONE_LEVELS[$row['zone_level']] ?? $row['zone_level'];
            if (array_key_exists((int) $row['id'], $GLOBALS['users_stranded'] ?? [])) {
                $row['stranded'] = $GLOBALS['users_stranded'][(int) $row['id']];
            }
            $row['is_self'] = function_exists('user_id') && (int) $row['id'] === user_id();
            return $row;
        },
        'describe' => fn (array $row) => '"' . ($row['name'] ?? '') . '" (' . ($row['username'] ?? $row['email'] ?? '') . ')',
    ],
];
