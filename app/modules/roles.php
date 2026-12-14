<?php
/** Roles (System > Roles & Permissions). Permissions themselves are edited through /api/roles/{id}/permissions. */
require_once APP_ROOT . '/app/services/system.php';

return [
    'table' => 'roles',
    'title' => 'Roles',
    'singular' => 'Role',
    'permission' => 'roles',
    'icon' => 'shield',
    'description' => 'Groups of permissions assigned to users.',
    'select' => "t.*, (SELECT COUNT(*) FROM user_roles ur WHERE ur.role_id = t.id) AS users_count,
                 (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = t.id) AS permissions_count",
    'search' => ['t.name', 't.slug', 't.description'],
    'filters' => [
        ['key' => 'zone_level', 'label' => 'Zone limit', 'options' => ['none' => 'None', 'zone' => 'Whole zone', 'own' => 'Only own leads'],
            'sql_map' => ['none' => 't.zone_level IS NULL', 'zone' => "t.zone_level = 'zone'", 'own' => "t.zone_level = 'own'"]],
    ],
    'order' => 't.is_super DESC, t.id ASC',
    'columns' => [
        ['key' => 'name', 'label' => 'Role', 'format' => 'title', 'sub' => 'description', 'sortable' => true],
        ['key' => 'slug', 'label' => 'Key', 'format' => 'code', 'sortable' => true],
        ['key' => 'users_count', 'label' => 'Users', 'format' => 'number', 'align' => 'center', 'sortable' => true],
        ['key' => 'permissions_count', 'label' => 'Permissions', 'format' => 'number', 'align' => 'center', 'sortable' => true],
        ['key' => 'zone_level_label', 'label' => 'Zone limit', 'sortable' => 't.zone_level'],
        ['key' => 'is_system', 'label' => 'Built-in', 'format' => 'boolean', 'align' => 'center'],
        ['key' => 'created_at', 'label' => 'Created', 'format' => 'date', 'hidden' => true, 'sortable' => true],
    ],
    'fields' => [
        ['name' => 'name', 'label' => 'Role name', 'type' => 'text', 'required' => true, 'unique' => true, 'maxlength' => 80, 'col' => 8, 'placeholder' => 'e.g. Front Office Executive'],
        ['name' => 'color', 'label' => 'Badge colour', 'type' => 'select', 'default' => 'blue', 'col' => 4,
            'options' => ['blue' => 'Blue', 'navy' => 'Navy', 'green' => 'Green', 'cyan' => 'Cyan', 'purple' => 'Purple', 'amber' => 'Amber', 'orange' => 'Orange', 'pink' => 'Pink', 'red' => 'Red', 'slate' => 'Slate']],
        ['name' => 'slug', 'label' => 'Role key', 'type' => 'slug', 'slug_from' => 'name', 'unique' => true, 'maxlength' => 80, 'col' => 12, 'help' => 'Lower-case identifier, generated from the name.'],
        ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'maxlength' => 255, 'rows' => 2, 'col' => 12],
        ['name' => 'zone_level', 'label' => 'Zone limit', 'type' => 'select', 'options' => ['zone' => 'Whole zone (Zonal Head)', 'own' => 'Only own leads (Counsellor)'], 'col' => 12, 'placeholder' => 'None',
            'help' => 'People with a limited role work only in their own zones. Fees are view only for them; users, settings and backup stay closed.'],
        ['name' => 'copy_from', 'label' => 'Start with the permissions of', 'type' => 'select', 'create_only' => true, 'col' => 12,
            'source' => ['table' => 'roles r', 'value' => 'r.id', 'label' => 'r.name', 'where' => 'r.is_super = 0', 'order' => 'r.id', 'search' => ['r.name']],
            'help' => 'Optional. You can fine-tune every permission in the matrix afterwards. The zone limit of that role is copied too when none is chosen.'],
    ],
    'bulk' => ['delete' => false],
    'import' => false,
    'export' => true,
    'form' => ['size' => 'md'],
    'hooks' => [
        'validate' => function (array $data, ?int $id, ?array $old, array $input): array {
            if ($old && !empty($old['is_super'])) {
                throw new CrudException('The Super Admin role is locked and cannot be changed.');
            }
            $errors = [];
            if (!empty($input['copy_from'])) {
                $src = db_row('SELECT * FROM roles WHERE id = ?', [(int) $input['copy_from']]);
                if (!$src) {
                    $errors['copy_from'] = 'The role to copy permissions from no longer exists.';
                } elseif ($src['is_super']) {
                    $errors['copy_from'] = 'Super Admin permissions cannot be copied — it bypasses all checks.';
                } elseif (!is_super_admin()) {
                    foreach (role_permission_keys((int) $src['id']) as $k) {
                        [$mod, $act] = explode('.', $k, 2);
                        if (!can($mod, $act)) {
                            $errors['copy_from'] = "You cannot copy {$src['name']} because it includes permissions you do not have ($k).";
                            break;
                        }
                    }
                }
            }
            // a zone limit on people who have no zone yet would leave them with an empty panel
            if ($id !== null && !empty($data['zone_level']) && $data['zone_level'] !== $old['zone_level']) {
                $names = [];
                foreach (db_all("SELECT u.id, u.name FROM users u JOIN user_roles ur ON ur.user_id = u.id WHERE ur.role_id = ? AND u.status = 'active' ORDER BY u.name", [$id]) as $u) {
                    $login = zone_login((int) $u['id']);
                    if (!$login['zones'] && !system_user_is_super((int) $u['id'])) {
                        $names[] = $u['name'];
                    }
                }
                if ($names) {
                    $errors['zone_level'] = sprintf('%s %s no zone yet and would see nothing. Give %s a zone in Users first.',
                        implode(', ', array_slice($names, 0, 3)) . (count($names) > 3 ? ' and ' . (count($names) - 3) . ' more' : ''), count($names) === 1 ? 'has' : 'have', count($names) === 1 ? 'this person' : 'them');
                }
            }
            return $errors;
        },
        'before_save' => function (array $data, ?int $id, ?array $old, array $input): array {
            if (empty($data['slug']) && !empty($data['name'])) {
                $data['slug'] = slugify((string) $data['name']);
            }
            if ($id === null && empty($data['zone_level']) && !empty($input['copy_from'])) {
                $data['zone_level'] = db_value('SELECT zone_level FROM roles WHERE id = ?', [(int) $input['copy_from']]) ?: null;
            }
            if ($id === null) {
                $data['is_system'] = 0;
                $data['is_super'] = 0;
                $slug = $data['slug'];
                for ($i = 2; db_value('SELECT COUNT(*) FROM roles WHERE slug = ?', [$data['slug']]); $i++) {
                    $data['slug'] = $slug . '-' . $i;
                }
            }
            return $data;
        },
        'after_save' => function (int $id, array $data, ?array $old, array $input): void {
            if ($old === null && !empty($input['copy_from'])) {
                db_exec('INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT ?, permission_id FROM role_permissions WHERE role_id = ?', [$id, (int) $input['copy_from']]);
                $src = db_value('SELECT name FROM roles WHERE id = ?', [(int) $input['copy_from']]);
                log_activity('update', 'roles', $id, 'Copied permissions from ' . $src . ' to new role ' . ($data['name'] ?? ''));
            }
            $level = fn ($v): string => $v ? ZONE_LEVELS[$v] : 'None';
            if ($old && array_key_exists('zone_level', $data) && (string) $data['zone_level'] !== (string) $old['zone_level']) {
                zone_login_reset();
                log_activity('update', 'roles', $id, 'Changed the zone limit of role ' . ($data['name'] ?? $old['name']) . ': ' . $level($old['zone_level']) . ' → ' . $level($data['zone_level']));
            }
        },
        'before_delete' => function (int $id, array $row) {
            if (!empty($row['is_super'])) {
                return 'The Super Admin role cannot be deleted.';
            }
            if (!empty($row['is_system'])) {
                return 'Built-in roles cannot be deleted. Edit their permissions instead.';
            }
            $users = (int) db_value('SELECT COUNT(*) FROM user_roles WHERE role_id = ?', [$id]);
            if ($users) {
                return "$users user(s) still have the {$row['name']} role. Assign them another role first.";
            }
            return null;
        },
        'transform_row' => function (array $row): array {
            foreach (['users_count', 'permissions_count'] as $k) {
                $row[$k] = (int) ($row[$k] ?? 0);
            }
            $row['zone_level_label'] = !empty($row['zone_level']) ? ZONE_LEVELS[$row['zone_level']] : 'None';
            $row['is_system'] = (bool) $row['is_system'];
            $row['is_super'] = (bool) $row['is_super'];
            return $row;
        },
    ],
];
